<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Dompdf\Dompdf;
use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Datetime\DateFormatterInterface;
use Drupal\Core\File\FileUrlGeneratorInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\entity_print\Plugin\EntityPrintPluginManagerInterface;
use Drupal\entity_print\PrintEngineException;
use Drupal\file\FileInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\PaymentTransactionInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\PaymentBuilder;
use Drupal\rtm_core\Service\PaymentCheckoutService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Controller for payment details, gateway simulation/return, and PDF exports.
 */
final class PaymentController extends ControllerBase {

  public function __construct(
    private readonly PaymentBuilder $paymentBuilder,
    private readonly PaymentCheckoutService $paymentCheckout,
    private readonly DateFormatterInterface $dateFormatter,
    private readonly FileUrlGeneratorInterface $fileUrlGenerator,
    private readonly ?EntityPrintPluginManagerInterface $printEngineManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    $printEngineManager = $container->has('plugin.manager.entity_print.print_engine')
      ? $container->get('plugin.manager.entity_print.print_engine')
      : NULL;

    return new static(
      $container->get('rtm_core.payment_builder'),
      $container->get('rtm_core.payment_checkout'),
      $container->get('date.formatter'),
      $container->get('file_url_generator'),
      $printEngineManager instanceof EntityPrintPluginManagerInterface ? $printEngineManager : NULL,
    );
  }

  /**
   * Title callback for /pagos/{payment}.
   */
  public function detailTitle(PaymentInterface $payment): string {
    return $payment->getPaymentNumber() ?: (string) $this->t('Pago #@id', ['@id' => $payment->id()]);
  }

  /**
   * Access check for /pagos/{payment}/anular.
   */
  public function accessVoid(AccountInterface $account, PaymentInterface $payment): AccessResultInterface {
    if (!$account->hasPermission('void payment')) {
      return AccessResult::forbidden()->cachePerPermissions();
    }
    $allowed = in_array($payment->getStatus(), [
      PaymentInterface::STATUS_APROBADO,
      PaymentInterface::STATUS_EN_REVISION,
    ], TRUE);
    return AccessResult::allowedIf($allowed)
      ->cachePerPermissions()
      ->addCacheableDependency($payment);
  }

  /**
   * Access check for /pagos/{payment}/resolver.
   */
  public function accessResolveRevision(AccountInterface $account, PaymentInterface $payment): AccessResultInterface {
    $hasPerm = $account->hasPermission('register manual payment') || $account->hasPermission('void payment');
    if (!$hasPerm) {
      return AccessResult::forbidden()->cachePerPermissions();
    }
    return AccessResult::allowedIf($payment->getStatus() === PaymentInterface::STATUS_EN_REVISION)
      ->cachePerPermissions()
      ->addCacheableDependency($payment);
  }

  /**
   * Renders the detail page of a payment entity.
   *
   * @return array<string, mixed>
   *   Render array for payment details.
   */
  public function detail(PaymentInterface $payment): array {
    $currentUser = $this->currentUser();
    $cda = $payment->get('cda_id')->entity;
    $status = $payment->getStatus();

    $rows = [
      [$this->t('N° Pago'), $payment->getPaymentNumber()],
      [$this->t('Organización CDA'), $cda !== NULL ? $cda->label() : '-'],
      [$this->t('Canal'), PaymentInterface::CHANNELS[$payment->getChannel()] ?? $payment->getChannel()],
      [$this->t('Estado'), PaymentInterface::STATUS_LABELS[$status] ?? $status],
      [
        $this->t('Valor total'),
        '$' . number_format((float) $payment->getTotalAmount(), 0, ',', '.') . ' ' . $payment->getCurrency(),
      ],
      [$this->t('Referencia pasarela'), $payment->getGatewayReference() ?: '-'],
      [$this->t('ID transacción'), $payment->getGatewayTransactionId() ?: '-'],
      [$this->t('Fecha aprobación'), $payment->getPaidAt() ?? '-'],
    ];

    if ($currentUser->hasPermission('view any payment')) {
      $rows[] = [
        $this->t('Costo pasarela (Distribuidor)'),
        '$' . number_format((float) $payment->getGatewayCost(), 0, ',', '.') . ' COP',
      ];
      $rows[] = [
        $this->t('Neto recibido (Distribuidor)'),
        '$' . number_format((float) $payment->getNetAmount(), 0, ',', '.') . ' COP',
      ];
    }

    if ($payment->getVoidReason() !== '') {
      $rows[] = [$this->t('Motivo de anulación'), $payment->getVoidReason()];
    }

    $supportFile = $payment->get('support_file')->entity;
    if ($supportFile instanceof FileInterface) {
      $rows[] = [
        $this->t('Soporte adjunto'),
        [
          'data' => [
            '#type' => 'link',
            '#title' => $supportFile->getFilename(),
            '#url' => Url::fromUri($this->fileUrlGenerator->generateAbsoluteString($supportFile->getFileUri())),
          ],
        ],
      ];
    }

    $build = [];
    $build['summary'] = [
      '#type' => 'table',
      '#caption' => $this->t('Resumen del pago'),
      '#rows' => $rows,
    ];

    $actions = [
      'receipt' => [
        'title' => $this->t('Descargar comprobante PDF'),
        'url' => Url::fromRoute('rtm_core.payment_receipt_pdf', ['payment' => $payment->id()]),
        'attributes' => ['class' => ['button']],
      ],
    ];
    if ($status === PaymentInterface::STATUS_EN_PROCESO && $payment->getPaymentUrl() !== '') {
      $actions['checkout'] = [
        'title' => $this->t('Ir a pagar / validar'),
        'url' => Url::fromUri($payment->getPaymentUrl()),
        'attributes' => ['class' => ['button', 'button--primary']],
      ];
    }
    if ($this->accessResolveRevision($currentUser, $payment)->isAllowed()) {
      $actions['resolve'] = [
        'title' => $this->t('Resolver revisión'),
        'url' => Url::fromRoute('rtm_core.payment_resolve_revision', ['payment' => $payment->id()]),
        'attributes' => ['class' => ['button', 'button--primary']],
      ];
    }
    if ($this->accessVoid($currentUser, $payment)->isAllowed()) {
      $actions['void'] = [
        'title' => $this->t('Anular pago'),
        'url' => Url::fromRoute('rtm_core.payment_void', ['payment' => $payment->id()]),
        'attributes' => ['class' => ['button']],
      ];
    }
    $build['actions'] = [
      '#type' => 'operations',
      '#links' => $actions,
    ];

    // Linked service requests via payment_item.
    $requests = $this->paymentBuilder->loadPaymentRequests((int) $payment->id());
    $reqRows = [];
    foreach ($requests as $request) {
      $reqRows[] = [
        $request->toLink($request->getRequestNumber()),
        strtoupper($request->bundle()),
        $request->getVehiclePlate(),
        '$' . number_format((float) $request->getAmount(), 0, ',', '.') . ' COP',
        ServiceRequestInterface::STATUS_LABELS[$request->getStatus()] ?? $request->getStatus(),
      ];
    }
    $build['requests'] = [
      '#type' => 'details',
      '#title' => $this->t('Solicitudes incluidas en este pago'),
      '#open' => TRUE,
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('N° Solicitud'),
          $this->t('Servicio'),
          $this->t('Placa'),
          $this->t('Valor aplicado'),
          $this->t('Estado actual'),
        ],
        '#rows' => $reqRows,
        '#empty' => $this->t('No hay solicitudes asociadas.'),
      ],
    ];

    // Gateway transactions audit log.
    $txStorage = $this->entityTypeManager()->getStorage('payment_transaction');
    $txIds = $txStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('payment_id', $payment->id())
      ->sort('id', 'DESC')
      ->execute();
    $txRows = [];
    foreach ($txStorage->loadMultiple($txIds) as $tx) {
      if (!$tx instanceof PaymentTransactionInterface) {
        continue;
      }
      $txRows[] = [
        PaymentTransactionInterface::OPERATIONS[$tx->getOperation()] ?? $tx->getOperation(),
        $tx->getGatewayStatus() ?: '-',
        $tx->getHttpCode(),
        $this->dateFormatter->format((int) $tx->get('created')->value, 'short'),
      ];
    }
    $build['transactions'] = [
      '#type' => 'details',
      '#title' => $this->t('Bitácora de transacciones'),
      '#open' => FALSE,
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Operación'), $this->t('Estado pasarela'), $this->t('HTTP'), $this->t('Fecha')],
        '#rows' => $txRows,
        '#empty' => $this->t('No hay transacciones registradas.'),
      ],
    ];

    $build['#cache'] = [
      'contexts' => ['user', 'user.permissions'],
      'tags' => array_merge($payment->getCacheTags(), ['service_request_list']),
    ];

    return $build;
  }

  /**
   * Renders the FakeGateway checkout simulation page.
   *
   * @return array<string, mixed>
   *   Render array with return link.
   */
  public function fakeCheckout(PaymentInterface $payment): array {
    return [
      'info' => [
        '#markup' => '<p>' . $this->t('Pasarela simulada (FakeGateway) para el pago @num por $@amount COP.', [
          '@num' => $payment->getPaymentNumber(),
          '@amount' => number_format((float) $payment->getTotalAmount(), 0, ',', '.'),
        ]) . '</p>',
      ],
      'continue' => [
        '#type' => 'link',
        '#title' => $this->t('Continuar y consultar resultado del pago'),
        '#url' => Url::fromRoute('rtm_core.payment_return', ['payment' => $payment->id()]),
        '#attributes' => ['class' => ['button', 'button--primary']],
      ],
    ];
  }

  /**
   * Handles gateway return by querying authoritative gateway status.
   */
  public function handleReturn(PaymentInterface $payment): RedirectResponse {
    try {
      $updated = $this->paymentCheckout->syncPaymentStatus($payment, $this->currentUser());
      $statusLabel = PaymentInterface::STATUS_LABELS[$updated->getStatus()] ?? $updated->getStatus();
      $this->messenger()->addStatus($this->t('Pago @num en estado: @status.', [
        '@num' => $updated->getPaymentNumber(),
        '@status' => $statusLabel,
      ]));
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($this->t('Error al consultar el estado del pago: @msg', [
        '@msg' => $e->getMessage(),
      ]));
    }

    return new RedirectResponse(Url::fromRoute('entity.payment.canonical', ['payment' => $payment->id()])->toString());
  }

  /**
   * Streams a PDF receipt for a payment using Entity Print (dompdf).
   */
  public function downloadReceiptPdf(PaymentInterface $payment): Response {
    $cda = $payment->get('cda_id')->entity;
    $requests = $this->paymentBuilder->loadPaymentRequests((int) $payment->id());
    $itemsHtml = '';
    foreach ($requests as $request) {
      $itemsHtml .= sprintf(
        '<tr><td>%s</td><td>%s</td><td>$%s COP</td></tr>',
        htmlspecialchars($request->getRequestNumber(), ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($request->getVehiclePlate(), ENT_QUOTES, 'UTF-8'),
        number_format((float) $request->getAmount(), 0, ',', '.'),
      );
    }

    $html = sprintf(
      '<html><head><meta charset="utf-8"><style>body{font-family:sans-serif;font-size:12px;}table{width:100%%;border-collapse:collapse;margin-top:12px;}th,td{border:1px solid #ccc;padding:6px;text-align:left;}</style></head><body>'
      . '<h1>Comprobante de pago %s</h1>'
      . '<p><strong>CDA:</strong> %s<br><strong>Estado:</strong> %s<br><strong>Canal:</strong> %s<br><strong>Total:</strong> $%s COP</p>'
      . '<table><thead><tr><th>Solicitud</th><th>Placa</th><th>Valor</th></tr></thead><tbody>%s</tbody></table>'
      . '</body></html>',
      htmlspecialchars($payment->getPaymentNumber(), ENT_QUOTES, 'UTF-8'),
      htmlspecialchars($cda !== NULL ? (string) $cda->label() : '-', ENT_QUOTES, 'UTF-8'),
      htmlspecialchars(PaymentInterface::STATUS_LABELS[$payment->getStatus()] ?? $payment->getStatus(), ENT_QUOTES, 'UTF-8'),
      htmlspecialchars(PaymentInterface::CHANNELS[$payment->getChannel()] ?? $payment->getChannel(), ENT_QUOTES, 'UTF-8'),
      number_format((float) $payment->getTotalAmount(), 0, ',', '.'),
      $itemsHtml,
    );

    return $this->renderPdfResponse($html, $payment->getPaymentNumber() . '.pdf');
  }

  /**
   * Streams a PDF payment order for a service request via dompdf.
   */
  public function downloadOrderPdf(ServiceRequestInterface $service_request): Response {
    $cda = $service_request->get('cda_id')->entity;
    $html = sprintf(
      '<html><head><meta charset="utf-8"><style>body{font-family:sans-serif;font-size:12px;}</style></head><body>'
      . '<h1>Orden de pago %s</h1>'
      . '<p><strong>CDA:</strong> %s<br><strong>Servicio:</strong> %s<br><strong>Placa:</strong> %s<br><strong>Titular:</strong> %s<br><strong>Valor a pagar:</strong> $%s COP<br><strong>Estado:</strong> %s</p>'
      . '</body></html>',
      htmlspecialchars($service_request->getRequestNumber(), ENT_QUOTES, 'UTF-8'),
      htmlspecialchars($cda !== NULL ? (string) $cda->label() : '-', ENT_QUOTES, 'UTF-8'),
      htmlspecialchars(strtoupper($service_request->bundle()), ENT_QUOTES, 'UTF-8'),
      htmlspecialchars($service_request->getVehiclePlate(), ENT_QUOTES, 'UTF-8'),
      htmlspecialchars($service_request->getHolderName(), ENT_QUOTES, 'UTF-8'),
      number_format((float) $service_request->getAmount(), 0, ',', '.'),
      htmlspecialchars(ServiceRequestInterface::STATUS_LABELS[$service_request->getStatus()] ?? $service_request->getStatus(), ENT_QUOTES, 'UTF-8'),
    );

    return $this->renderPdfResponse($html, 'orden-' . $service_request->getRequestNumber() . '.pdf');
  }

  /**
   * Renders HTML to binary PDF response via Entity Print's dompdf engine.
   */
  private function renderPdfResponse(string $html, string $filename): Response {
    $pdfContent = NULL;
    if ($this->printEngineManager !== NULL) {
      try {
        $engine = $this->printEngineManager->createSelectedInstance('pdf');
        $engine->addPage($html);
        $pdfContent = (string) $engine->getBlob();
      }
      catch (PrintEngineException) {
        // Entity Print disables DomPdf when drupal_valid_test_ua() is TRUE.
      }
    }

    if ($pdfContent === NULL && class_exists(Dompdf::class)) {
      $dompdf = new Dompdf();
      $dompdf->loadHtml($html);
      $dompdf->render();
      $pdfContent = (string) $dompdf->output();
    }

    if ($pdfContent !== NULL) {
      return new Response($pdfContent, 200, [
        'Content-Type' => 'application/pdf',
        'Content-Disposition' => 'attachment; filename="' . $filename . '"',
      ]);
    }

    return new Response($html, 200, [
      'Content-Type' => 'text/html; charset=UTF-8',
    ]);
  }

}
