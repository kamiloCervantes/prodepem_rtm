<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\Entity\RevisionableStorageInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Entity\ServiceRequestTypeInterface;
use Drupal\rtm_core\Entity\SoatRateInterface;
use Drupal\rtm_core\Service\PaymentBuilder;
use Drupal\rtm_core\Service\RequestStateManager;
use Drupal\taxonomy\TermInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Controller for service_request detail view and create route access.
 */
final class ServiceRequestController extends ControllerBase {

  public function __construct(
    private readonly RequestStateManager $requestStateManager,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly PaymentBuilder $paymentBuilder,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.request_state_manager'),
      $container->get('date.formatter'),
      $container->get('rtm_core.payment_builder'),
    );
  }

  /**
   * Access check for /solicitudes/nueva/{tipo}.
   */
  public function accessCreateForm(AccountInterface $account, string $tipo): AccessResultInterface {
    $type = $this->entityTypeManager()->getStorage('service_request_type')->load($tipo);
    if (!$type instanceof ServiceRequestTypeInterface) {
      throw new NotFoundHttpException();
    }

    return $this->entityTypeManager()
      ->getAccessControlHandler('service_request')
      ->createAccess($tipo, $account, [], TRUE);
  }

  /**
   * Access check for /solicitudes/{service_request}/estado/{target_status}.
   */
  public function accessTransition(AccountInterface $account, ServiceRequestInterface $service_request, string $target_status): AccessResultInterface {
    $requiredPermission = match ($target_status) {
      ServiceRequestInterface::STATUS_ANULADA => 'cancel service_request',
      ServiceRequestInterface::STATUS_EN_PROCESO => $service_request->getStatus() === ServiceRequestInterface::STATUS_FINALIZADA
        ? 'administer rtm settings'
        : 'update service_request progress',
      ServiceRequestInterface::STATUS_FINALIZADA => 'update service_request progress',
      default => 'administer rtm settings',
    };

    if (!$account->hasPermission($requiredPermission)) {
      return AccessResult::forbidden()->cachePerPermissions();
    }

    if (!$this->requestStateManager->canTransition($service_request, $target_status, $account)) {
      return AccessResult::forbidden()->addCacheableDependency($service_request);
    }

    return AccessResult::allowed()
      ->cachePerPermissions()
      ->addCacheableDependency($service_request);
  }

  /**
   * Title callback for /solicitudes/{service_request}.
   */
  public function detailTitle(ServiceRequestInterface $service_request): string {
    return $service_request->getRequestNumber() ?: (string) $this->t('Solicitud #@id', ['@id' => $service_request->id()]);
  }

  /**
   * Renders the detail page of a service_request entity.
   *
   * @return array<string, mixed>
   *   Render array for the service request detail page.
   */
  public function detail(ServiceRequestInterface $service_request): array {
    $currentUser = $this->currentUser();
    $cda = $service_request->get('cda_id')->entity;
    $mode = $service_request->get('payment_mode')->entity;
    $statusKey = $service_request->getStatus();

    $summaryRows = [
      [$this->t('N° Solicitud'), $service_request->getRequestNumber()],
      [$this->t('Servicio'), strtoupper($service_request->bundle())],
      [$this->t('Estado'), ServiceRequestInterface::STATUS_LABELS[$statusKey] ?? $statusKey],
      [$this->t('Organización CDA'), $cda !== NULL ? $cda->label() : '-'],
      [$this->t('Modo de pago'), $mode !== NULL ? $mode->label() : $service_request->getPaymentModeId()],
      [$this->t('Placa'), $service_request->getVehiclePlate()],
      [
        $this->t('Titular'),
        sprintf(
          '%s (%s %s)',
          $service_request->getHolderName(),
          $service_request->get('holder_doc_type')->value,
          $service_request->get('holder_doc_number')->value,
        ),
      ],
      [$this->t('Contacto'), sprintf('%s / %s', $service_request->getHolderEmail(), $service_request->getHolderPhone())],
      [$this->t('Valor congelado'), '$' . number_format((float) $service_request->getAmount(), 0, ',', '.') . ' COP'],
      [$this->t('Valor pagado'), '$' . number_format((float) $service_request->getPaidAmount(), 0, ',', '.') . ' COP'],
      [$this->t('Saldo pendiente'), '$' . number_format((float) $service_request->getBalance(), 0, ',', '.') . ' COP'],
    ];

    if ($service_request->getDueDate() !== NULL) {
      $summaryRows[] = [$this->t('Fecha límite de pago'), $service_request->getDueDate()];
    }

    if ($service_request->bundle() === 'rtm') {
      $vehicleTerm = $service_request->get('vehicle_class')->entity;
      $summaryRows[] = [
        $this->t('Tipo de vehículo'),
        $vehicleTerm instanceof TermInterface ? $vehicleTerm->label() : '-',
      ];
      $summaryRows[] = [
        $this->t('Fecha programada RTM'),
        (string) ($service_request->get('scheduled_date')->value ?? '-'),
      ];
    }
    elseif ($service_request->bundle() === 'soat') {
      $cat = (string) ($service_request->get('soat_category')->value ?? '');
      $use = (string) ($service_request->get('vehicle_use')->value ?? '');
      $summaryRows[] = [
        $this->t('Inicio vigencia póliza'),
        (string) ($service_request->get('policy_start_date')->value ?? '-'),
      ];
      $summaryRows[] = [$this->t('Categoría SOAT'), SoatRateInterface::CATEGORIES[$cat] ?? $cat];
      $summaryRows[] = [$this->t('Servicio'), SoatRateInterface::SERVICE_TYPES[$use] ?? $use];
      $summaryRows[] = [$this->t('Año modelo'), (string) ($service_request->get('vehicle_model_year')->value ?? '-')];
    }

    $build = [];
    $build['summary'] = [
      '#type' => 'table',
      '#caption' => $this->t('Resumen de la solicitud'),
      '#rows' => $summaryRows,
    ];

    // Action links according to current state and permissions.
    $actions = [];
    $candidates = [
      ServiceRequestInterface::STATUS_EN_PROCESO => $statusKey === ServiceRequestInterface::STATUS_FINALIZADA
        ? $this->t('Revertir a en proceso')
        : $this->t('Marcar en proceso'),
      ServiceRequestInterface::STATUS_FINALIZADA => $this->t('Marcar finalizada'),
      ServiceRequestInterface::STATUS_ANULADA => $this->t('Anular solicitud'),
    ];
    foreach ($candidates as $targetStatus => $label) {
      if ($this->accessTransition($currentUser, $service_request, $targetStatus)->isAllowed()) {
        $actions[$targetStatus] = [
          'title' => $label,
          'url' => Url::fromRoute('rtm_core.service_request_transition', [
            'service_request' => $service_request->id(),
            'target_status' => $targetStatus,
          ]),
          'attributes' => ['class' => ['button']],
        ];
      }
    }
    $actions['order_pdf'] = [
      'title' => $this->t('Descargar orden de pago (PDF)'),
      'url' => Url::fromRoute('rtm_core.service_request_order_pdf', [
        'service_request' => $service_request->id(),
      ]),
      'attributes' => ['class' => ['button']],
    ];

    $build['actions'] = [
      '#type' => 'operations',
      '#links' => $actions,
    ];

    // Rate breakdown section.
    $rateRows = [
      [$this->t('Calculador'), $service_request->getRateSource()],
      [$this->t('Referencia'), $service_request->getRateReference() ?: '-'],
    ];
    foreach ($service_request->getRateDetails() as $key => $val) {
      $rateRows[] = [$key, is_bool($val) ? ($val ? 'Sí' : 'No') : (is_scalar($val) ? (string) $val : json_encode($val))];
    }
    $build['rate_details'] = [
      '#type' => 'details',
      '#title' => $this->t('Desglose y trazabilidad de tarifa'),
      '#open' => TRUE,
      'table' => [
        '#type' => 'table',
        '#rows' => $rateRows,
      ],
    ];

    // Revision history section.
    $revisionRows = [];
    $storage = $this->entityTypeManager()->getStorage('service_request');
    if ($storage instanceof RevisionableStorageInterface) {
      $vids = $storage->getQuery()
        ->accessCheck(FALSE)
        ->allRevisions()
        ->condition('id', $service_request->id())
        ->sort('vid', 'DESC')
        ->execute();

      foreach (array_keys($vids) as $vid) {
        $revision = $storage->loadRevision($vid);
        if (!$revision instanceof ServiceRequestInterface) {
          continue;
        }
        $revUser = $revision->getRevisionUser();
        $revisionRows[] = [
          '#' . $vid,
          $this->dateFormatter->format($revision->getRevisionCreationTime(), 'short'),
          $revUser instanceof UserInterface ? $revUser->getAccountName() : '-',
          ServiceRequestInterface::STATUS_LABELS[$revision->getStatus()] ?? $revision->getStatus(),
          $revision->getRevisionLogMessage() ?: '-',
        ];
      }
    }
    $build['revisions'] = [
      '#type' => 'details',
      '#title' => $this->t('Historial de estados y revisiones'),
      '#open' => FALSE,
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Rev.'), $this->t('Fecha'), $this->t('Usuario'), $this->t('Estado'), $this->t('Nota')],
        '#rows' => $revisionRows,
      ],
    ];

    // Associated payments block queried via payment_item M:N bridge.
    $associatedPayments = $this->paymentBuilder->loadRequestPayments((int) $service_request->id());
    $paymentRows = [];
    foreach ($associatedPayments as $payment) {
      if (!$payment->access('view', $currentUser)) {
        continue;
      }
      $paymentRows[] = [
        $payment->toLink($payment->getPaymentNumber()),
        PaymentInterface::CHANNELS[$payment->getChannel()] ?? $payment->getChannel(),
        '$' . number_format((float) $payment->getTotalAmount(), 0, ',', '.') . ' COP',
        PaymentInterface::STATUS_LABELS[$payment->getStatus()] ?? $payment->getStatus(),
        $payment->getPaidAt() ?? '-',
      ];
    }

    $build['payments'] = [
      '#type' => 'details',
      '#title' => $this->t('Pagos asociados'),
      '#open' => TRUE,
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('N° Pago'),
          $this->t('Canal'),
          $this->t('Valor total'),
          $this->t('Estado'),
          $this->t('Fecha aprobación'),
        ],
        '#rows' => $paymentRows,
        '#empty' => $this->t('No hay pagos registrados asociados a esta solicitud.'),
      ],
    ];

    $build['#cache'] = [
      'contexts' => ['user', 'user.permissions'],
      'tags' => array_merge($service_request->getCacheTags(), ['payment_list']),
    ];

    return $build;
  }

}
