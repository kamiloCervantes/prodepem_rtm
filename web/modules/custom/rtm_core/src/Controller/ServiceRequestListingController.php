<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\Query\QueryInterface;
use Drupal\Core\Render\RendererInterface;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentModeInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;

/**
 * Renders the Twig + AJAX service_request listing at /solicitudes.
 */
final class ServiceRequestListingController extends ControllerBase {

  private const ITEMS_PER_PAGE = 50;

  public function __construct(
    private readonly Connection $database,
    private readonly RendererInterface $renderer,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
      $container->get('renderer'),
    );
  }

  /**
   * Renders the full /solicitudes page with filters and initial table.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function index(Request $request): array {
    $isDistributor = $this->currentUser()->hasPermission('view any service_request')
      || $this->currentUser()->hasPermission('administer rtm settings');

    $filters = $this->extractFilters($request, $isDistributor);
    $tableData = $this->loadTableData($filters, $isDistributor);

    $cdas = [];
    if ($isDistributor) {
      $cdaEntities = $this->entityTypeManager()->getStorage('rtm_cda')->loadMultiple();
      foreach ($cdaEntities as $cda) {
        $cdas[(int) $cda->id()] = $cda->label();
      }
      asort($cdas);
    }

    $modes = [];
    foreach ($this->entityTypeManager()->getStorage('payment_mode')->loadMultiple() as $mode) {
      if ($mode instanceof PaymentModeInterface && $mode->status()) {
        $modes[(string) $mode->id()] = (string) $mode->label();
      }
    }

    return [
      '#theme' => 'rtm_service_requests_listing',
      '#is_distributor' => $isDistributor,
      '#can_create_rtm' => $this->currentUser()->hasPermission('create service_request rtm'),
      '#can_create_soat' => $this->currentUser()->hasPermission('create service_request soat'),
      '#create_rtm_url' => Url::fromRoute('rtm_core.service_request_create', ['tipo' => 'rtm'])->toString(),
      '#create_soat_url' => Url::fromRoute('rtm_core.service_request_create', ['tipo' => 'soat'])->toString(),
      '#ajax_url' => Url::fromRoute('rtm_core.service_requests_ajax')->toString(),
      '#export_csv_url' => $this->safeRouteUrl('view.service_requests.data_export_1', $request->query->all()),
      '#export_xlsx_url' => $this->safeRouteUrl('view.service_requests.data_export_2', $request->query->all()),
      '#filters' => $filters,
      '#statuses' => ServiceRequestInterface::STATUS_LABELS,
      '#payment_modes' => $modes,
      '#cdas' => $cdas,
      '#table' => [
        '#theme' => 'rtm_service_requests_table',
        '#rows' => $tableData['rows'],
        '#is_distributor' => $isDistributor,
        '#pagination' => $tableData['pagination'],
        '#total' => $tableData['total'],
      ],
      '#cache' => [
        'contexts' => ['user', 'user.permissions', 'url.query_args'],
      ],
    ];
  }

  /**
   * Returns rendered table HTML + pagination via AJAX.
   */
  public function ajaxTable(Request $request): JsonResponse {
    $isDistributor = $this->currentUser()->hasPermission('view any service_request')
      || $this->currentUser()->hasPermission('administer rtm settings');

    $filters = $this->extractFilters($request, $isDistributor);
    $tableData = $this->loadTableData($filters, $isDistributor);

    $renderable = [
      '#theme' => 'rtm_service_requests_table',
      '#rows' => $tableData['rows'],
      '#is_distributor' => $isDistributor,
      '#pagination' => $tableData['pagination'],
      '#total' => $tableData['total'],
    ];

    $html = (string) $this->renderer->renderInIsolation($renderable);

    return new JsonResponse([
      'html' => $html,
      'total' => $tableData['total'],
    ]);
  }

  /**
   * Extracts sanitized filter values from the request query.
   *
   * @return array<string, mixed>
   *   Filter array.
   */
  private function extractFilters(Request $request, bool $isDistributor): array {
    $q = $request->query;
    return [
      'request_number' => trim((string) $q->get('request_number', '')),
      'vehicle_plate' => strtoupper(trim((string) $q->get('vehicle_plate', ''))),
      'doc_number' => trim((string) $q->get('doc_number', '')),
      'type' => trim((string) $q->get('type', '')),
      'status' => trim((string) $q->get('status', '')),
      'payment_mode' => trim((string) $q->get('payment_mode', '')),
      'payment_number' => trim((string) $q->get('payment_number', '')),
      'created_from' => trim((string) $q->get('created_from', '')),
      'created_to' => trim((string) $q->get('created_to', '')),
      'has_balance' => (string) $q->get('has_balance', '') === '1',
      'overdue' => (string) $q->get('overdue', '') === '1',
      'cda_id' => $isDistributor ? trim((string) $q->get('cda_id', '')) : '',
      'page' => max(0, (int) $q->get('page', 0)),
    ];
  }

  /**
   * Queries scoped service requests, formats rows, and builds pagination.
   *
   * @param array<string, mixed> $filters
   *   Sanitized filter values.
   * @param bool $isDistributor
   *   Whether the current user has global Distribuidor visibility.
   *
   * @return array{rows: array<int, array<string, mixed>>, total: int, pagination: array<string, mixed>}
   *   Rows, total count, and pagination metadata.
   */
  private function loadTableData(array $filters, bool $isDistributor): array {
    $storage = $this->entityTypeManager()->getStorage('service_request');

    $countQuery = $this->buildFilteredQuery($filters, $isDistributor);
    $total = (int) $countQuery->count()->execute();
    $totalPages = max(1, (int) ceil($total / self::ITEMS_PER_PAGE));
    $page = min((int) $filters['page'], $totalPages - 1);
    $offset = $page * self::ITEMS_PER_PAGE;

    $listQuery = $this->buildFilteredQuery($filters, $isDistributor);
    $listQuery->sort('created', 'DESC');
    $listQuery->sort('id', 'DESC');
    /** @var array<int|string> $ids */
    $ids = $listQuery->range($offset, self::ITEMS_PER_PAGE)->execute();
    $entities = $ids !== [] ? $storage->loadMultiple($ids) : [];

    $paymentsByRequest = $this->loadPaymentsByRequest(array_keys($entities));
    $cdaNames = $this->loadCdaNames();
    $modeLabels = $this->loadPaymentModeLabels();

    $canProgress = $this->currentUser()->hasPermission('update service_request progress');
    $canCancel = $this->currentUser()->hasPermission('cancel service_request');
    $tz = new \DateTimeZone('America/Bogota');

    $rows = [];
    foreach ($entities as $entity) {
      if (!$entity instanceof ServiceRequestInterface) {
        continue;
      }
      $id = (int) $entity->id();
      $status = $entity->getStatus();
      $modeId = $entity->getPaymentModeId();

      $actions = [
        [
          'label' => (string) $this->t('Ver'),
          'url' => Url::fromRoute('entity.service_request.canonical', ['service_request' => $id])->toString(),
          'class' => 'btn-outline-primary',
        ],
      ];

      if ($modeId === 'sin_metodo' && $status === ServiceRequestInterface::STATUS_ORDEN_GENERADA) {
        $actions[] = [
          'label' => (string) $this->t('Orden PDF'),
          'url' => Url::fromRoute('rtm_core.service_request_order_pdf', ['service_request' => $id])->toString(),
          'class' => 'btn-outline-secondary',
        ];
      }

      if ($canProgress && $status === ServiceRequestInterface::STATUS_PAGADA) {
        $actions[] = [
          'label' => (string) $this->t('En proceso'),
          'url' => Url::fromRoute('rtm_core.service_request_transition', [
            'service_request' => $id,
            'target_status' => ServiceRequestInterface::STATUS_EN_PROCESO,
          ])->toString(),
          'class' => 'btn-outline-info',
        ];
      }
      elseif ($canProgress && $status === ServiceRequestInterface::STATUS_EN_PROCESO) {
        $actions[] = [
          'label' => (string) $this->t('Finalizar'),
          'url' => Url::fromRoute('rtm_core.service_request_transition', [
            'service_request' => $id,
            'target_status' => ServiceRequestInterface::STATUS_FINALIZADA,
          ])->toString(),
          'class' => 'btn-outline-success',
        ];
      }

      if ($canCancel && in_array($status, [
        ServiceRequestInterface::STATUS_PENDIENTE_PAGO,
        ServiceRequestInterface::STATUS_POR_PAGAR,
        ServiceRequestInterface::STATUS_ORDEN_GENERADA,
        ServiceRequestInterface::STATUS_VENCIDA,
      ], TRUE)) {
        $actions[] = [
          'label' => (string) $this->t('Anular'),
          'url' => Url::fromRoute('rtm_core.service_request_transition', [
            'service_request' => $id,
            'target_status' => ServiceRequestInterface::STATUS_ANULADA,
          ])->toString(),
          'class' => 'btn-outline-danger',
        ];
      }

      $createdTs = (int) ($entity->get('created')->value ?? 0);
      $createdFormatted = $createdTs > 0
        ? (new \DateTimeImmutable('@' . $createdTs))->setTimezone($tz)->format('Y-m-d H:i')
        : '—';

      $rows[] = [
        'id' => $id,
        'request_number' => $entity->getRequestNumber() ?: '#' . $id,
        'url' => Url::fromRoute('entity.service_request.canonical', ['service_request' => $id])->toString(),
        'type' => strtoupper($entity->bundle()),
        'vehicle_plate' => $entity->getVehiclePlate(),
        'holder_name' => $entity->getHolderName(),
        'doc_number' => (string) ($entity->get('doc_number')->value ?? ''),
        'cda_name' => $cdaNames[$entity->getCdaId() ?? 0] ?? '—',
        'payment_mode' => $modeLabels[$modeId] ?? $modeId,
        'amount' => '$' . number_format((float) $entity->getAmount(), 0, ',', '.'),
        'paid_amount' => '$' . number_format((float) $entity->getPaidAmount(), 0, ',', '.'),
        'balance' => '$' . number_format((float) $entity->getBalance(), 0, ',', '.'),
        'status' => $status,
        'status_label' => ServiceRequestInterface::STATUS_LABELS[$status] ?? $status,
        'due_date' => $entity->getDueDate() ?: '—',
        'payments' => $paymentsByRequest[$id] ?? [],
        'created' => $createdFormatted,
        'actions' => $actions,
      ];
    }

    return [
      'rows' => $rows,
      'total' => $total,
      'pagination' => [
        'current' => $page,
        'total_pages' => $totalPages,
        'has_prev' => $page > 0,
        'has_next' => $page < ($totalPages - 1),
        'prev_page' => max(0, $page - 1),
        'next_page' => min($totalPages - 1, $page + 1),
        'from' => $total > 0 ? $offset + 1 : 0,
        'to' => min($total, $offset + count($rows)),
      ],
    ];
  }

  /**
   * Loads associated payments for a batch of service_request IDs.
   *
   * @param array<int, int|string> $requestIds
   *   Service request IDs.
   *
   * @return array<int, array<int, array{number: string, url: string}>>
   *   Payments grouped by service_request_id.
   */
  private function loadPaymentsByRequest(array $requestIds): array {
    if ($requestIds === []) {
      return [];
    }
    $query = $this->database->select('payment_item', 'pi');
    $query->innerJoin('payment', 'p', 'p.id = pi.payment_id');
    $query->fields('pi', ['service_request_id']);
    $query->fields('p', ['id', 'payment_number']);
    $query->condition('pi.service_request_id', $requestIds, 'IN');
    $query->orderBy('p.id', 'DESC');

    $grouped = [];
    foreach ($query->execute() as $record) {
      $reqId = (int) $record->service_request_id;
      $grouped[$reqId][] = [
        'number' => (string) $record->payment_number,
        'url' => Url::fromRoute('entity.payment.canonical', ['payment' => (int) $record->id])->toString(),
      ];
    }
    return $grouped;
  }

  /**
   * Loads CDA names keyed by ID.
   *
   * @return array<int, string>
   *   CDA names.
   */
  private function loadCdaNames(): array {
    $names = [];
    foreach ($this->entityTypeManager()->getStorage('rtm_cda')->loadMultiple() as $cda) {
      $names[(int) $cda->id()] = (string) $cda->label();
    }
    return $names;
  }

  /**
   * Loads payment_mode labels keyed by ID.
   *
   * @return array<string, string>
   *   Mode labels.
   */
  private function loadPaymentModeLabels(): array {
    $labels = [];
    foreach ($this->entityTypeManager()->getStorage('payment_mode')->loadMultiple() as $mode) {
      $labels[(string) $mode->id()] = (string) $mode->label();
    }
    return $labels;
  }

  /**
   * Builds a filtered, access-scoped EntityQuery for service_request.
   *
   * @param array<string, mixed> $filters
   *   Sanitized filter values.
   * @param bool $isDistributor
   *   Whether the current user has global Distribuidor visibility.
   */
  private function buildFilteredQuery(array $filters, bool $isDistributor): QueryInterface {
    $query = $this->entityTypeManager()->getStorage('service_request')->getQuery()
      ->accessCheck(TRUE)
      ->addTag('service_request_access');

    if ($filters['request_number'] !== '') {
      $query->condition('request_number', $filters['request_number'], 'CONTAINS');
    }
    if ($filters['vehicle_plate'] !== '') {
      $query->condition('vehicle_plate', $filters['vehicle_plate'], 'CONTAINS');
    }
    if ($filters['doc_number'] !== '') {
      $query->condition('doc_number', $filters['doc_number'], 'CONTAINS');
    }
    if ($filters['type'] !== '') {
      $query->condition('type', $filters['type']);
    }
    if ($filters['status'] !== '') {
      $query->condition('status', $filters['status']);
    }
    if ($filters['payment_mode'] !== '') {
      $query->condition('payment_mode', $filters['payment_mode']);
    }
    if ($isDistributor && $filters['cda_id'] !== '' && ctype_digit((string) $filters['cda_id'])) {
      $query->condition('cda_id', (int) $filters['cda_id']);
    }

    $tz = new \DateTimeZone('America/Bogota');
    if ($filters['created_from'] !== '') {
      $fromDt = \DateTimeImmutable::createFromFormat('Y-m-d', (string) $filters['created_from'], $tz);
      if ($fromDt instanceof \DateTimeImmutable) {
        $query->condition('created', $fromDt->setTime(0, 0, 0)->getTimestamp(), '>=');
      }
    }
    if ($filters['created_to'] !== '') {
      $toDt = \DateTimeImmutable::createFromFormat('Y-m-d', (string) $filters['created_to'], $tz);
      if ($toDt instanceof \DateTimeImmutable) {
        $query->condition('created', $toDt->setTime(23, 59, 59)->getTimestamp(), '<=');
      }
    }

    if ($filters['payment_number'] !== '') {
      $paySelect = $this->database->select('payment_item', 'pi');
      $paySelect->innerJoin('payment', 'p', 'p.id = pi.payment_id');
      $paySelect->fields('pi', ['service_request_id']);
      $paySelect->condition('p.payment_number', '%' . $this->database->escapeLike((string) $filters['payment_number']) . '%', 'LIKE');
      $matchingIds = $paySelect->execute()->fetchCol();
      $query->condition('id', $matchingIds !== [] ? $matchingIds : [0], 'IN');
    }

    if ($filters['has_balance']) {
      $balSelect = $this->database->select('service_request', 'sr');
      $balSelect->fields('sr', ['id']);
      $balSelect->where('sr.amount > sr.paid_amount');
      $balIds = $balSelect->execute()->fetchCol();
      $query->condition('id', $balIds !== [] ? $balIds : [0], 'IN');
    }

    if ($filters['overdue']) {
      $today = (new \DateTimeImmutable('now', $tz))->format('Y-m-d');
      $orGroup = $query->orConditionGroup()
        ->condition('status', ServiceRequestInterface::STATUS_VENCIDA)
        ->condition(
          $query->andConditionGroup()
            ->condition('status', ServiceRequestInterface::STATUS_POR_PAGAR)
            ->condition('due_date', $today, '<'),
        );
      $query->condition($orGroup);
    }

    return $query;
  }

  /**
   * Builds a route URL if the route exists, or empty string otherwise.
   *
   * @param string $routeName
   *   Route machine name.
   * @param array<string, mixed> $query
   *   Optional query parameters.
   */
  private function safeRouteUrl(string $routeName, array $query = []): string {
    try {
      return Url::fromRoute($routeName, [], ['query' => $query])->toString();
    }
    catch (\Throwable) {
      return '';
    }
  }

}
