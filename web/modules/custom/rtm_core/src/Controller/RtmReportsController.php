<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Drupal\rtm_core\Service\RtmReportingService;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Renders the six operational reports in /reportes with CSV export.
 */
final class RtmReportsController extends ControllerBase {

  private const DISTRIBUIDOR_ONLY_REPORTS = [
    'pending_orders',
    'reconciliation',
    'cda_ranking',
  ];

  public function __construct(
    private readonly RtmReportingService $reporting,
    private readonly OrganizationContextInterface $orgContext,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.reporting'),
      $container->get('rtm_core.organization_context'),
    );
  }

  /**
   * Access callback for individual reports.
   */
  public function accessReport(string $report, AccountInterface $account): AccessResultInterface {
    if (!$account->hasPermission('access rtm reports')) {
      return AccessResult::forbidden()->cachePerPermissions();
    }
    if (in_array($report, self::DISTRIBUIDOR_ONLY_REPORTS, TRUE) && !$this->isDistributor($account)) {
      return AccessResult::forbidden('Reporte exclusivo del Distribuidor.')->cachePerPermissions();
    }
    return AccessResult::allowed()->cachePerPermissions();
  }

  /**
   * Renders the /reportes index listing available reports for the role.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function index(): array {
    $isDistributor = $this->isDistributor($this->currentUser());
    $items = [
      'revenue' => [
        'title' => $this->t('Recaudo por período'),
        'desc' => $this->t('Total aprobado por día, semana o mes, por canal.'),
      ],
      'portfolio' => [
        'title' => $this->t('Cartera 7 días por antigüedad'),
        'desc' => $this->t('Saldos por pagar y vencidos en tramos 0–7, 8–15, 16–30 y >30 días.'),
      ],
      'requests_summary' => [
        'title' => $this->t('Solicitudes por tipo y estado'),
        'desc' => $this->t('Conteo, valor total y saldo de RTM y SOAT por estado.'),
      ],
    ];

    if ($isDistributor) {
      $items['pending_orders'] = [
        'title' => $this->t('Órdenes sin método pendientes'),
        'desc' => $this->t('Órdenes generadas sin pago registrado.'),
      ];
      $items['reconciliation'] = [
        'title' => $this->t('Conciliación Refácil'),
        'desc' => $this->t('Pagos aprobados localmente vs. transacciones registradas.'),
      ];
      $items['cda_ranking'] = [
        'title' => $this->t('Ranking de CDAs'),
        'desc' => $this->t('Volumen de solicitudes y recaudo aprobado por CDA.'),
      ];
    }

    $rows = [];
    foreach ($items as $key => $meta) {
      $rows[] = [
        [
          'data' => [
            '#type' => 'link',
            '#title' => $meta['title'],
            '#url' => Url::fromRoute('rtm_core.report_detail', ['report' => $key]),
          ],
        ],
        $meta['desc'],
        [
          'data' => [
            '#type' => 'link',
            '#title' => $this->t('Exportar CSV'),
            '#url' => Url::fromRoute('rtm_core.report_export', ['report' => $key]),
          ],
        ],
      ];
    }

    return [
      'intro' => [
        '#markup' => '<p>' . $this->t('Reportes operativos de la plataforma PRODEPEM RTM y SOAT.') . '</p>',
      ],
      'table' => [
        '#type' => 'table',
        '#header' => [$this->t('Reporte'), $this->t('Descripción'), $this->t('Exportar')],
        '#rows' => $rows,
      ],
    ];
  }

  /**
   * Renders one report page with optional chart and export button.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function view(string $report, Request $request): array {
    $granularity = (string) $request->query->get('granularity', 'month');
    [$title, $headers, $rows, $chartLabels, $chartData] = $this->buildReportData($report, $granularity);

    $build = [
      'heading' => [
        '#markup' => '<h2>' . htmlspecialchars((string) $title, ENT_QUOTES, 'UTF-8') . '</h2>',
      ],
      'actions' => [
        '#type' => 'operations',
        '#links' => [
          'back' => [
            'title' => $this->t('Todos los reportes'),
            'url' => Url::fromRoute('rtm_core.reports'),
          ],
          'export' => [
            'title' => $this->t('Exportar CSV'),
            'url' => Url::fromRoute('rtm_core.report_export', ['report' => $report], [
              'query' => ['granularity' => $granularity],
            ]),
          ],
        ],
      ],
      'table' => [
        '#type' => 'table',
        '#header' => $headers,
        '#rows' => $rows,
        '#empty' => $this->t('No hay datos disponibles para este reporte.'),
      ],
    ];

    if ($this->moduleHandler()->moduleExists('charts') && $chartLabels !== []) {
      $build['chart'] = [
        '#type' => 'chart',
        '#chart_type' => 'column',
        '#title' => $title,
        'xaxis' => [
          '#type' => 'chart_xaxis',
          '#labels' => $chartLabels,
        ],
        'series' => [
          '#type' => 'chart_data',
          '#title' => $title,
          '#data' => $chartData,
        ],
      ];
    }

    return $build;
  }

  /**
   * Exports a report table as a UTF-8 CSV download.
   */
  public function exportCsv(string $report, Request $request): Response {
    $granularity = (string) $request->query->get('granularity', 'month');
    [, $headers, $rows] = $this->buildReportData($report, $granularity);

    $handle = fopen('php://temp', 'r+');
    if ($handle === FALSE) {
      return new Response('', 500);
    }
    fwrite($handle, "\xEF\xBB\xBF");
    fputcsv($handle, array_map(static fn($h): string => (string) $h, $headers));
    foreach ($rows as $row) {
      fputcsv($handle, array_map(static fn($c): string => (string) $c, $row));
    }
    rewind($handle);
    $csv = (string) stream_get_contents($handle);
    fclose($handle);

    return new Response($csv, 200, [
      'Content-Type' => 'text/csv; charset=UTF-8',
      'Content-Disposition' => sprintf('attachment; filename="reporte-%s.csv"', $report),
    ]);
  }

  /**
   * Builds report title, table headers, rows, and chart series.
   *
   * @return array{0: string, 1: array<int, string>, 2: array<int, array<int, mixed>>, 3: array<int, string>, 4: array<int, float|int>}
   *   Tuple of title, headers, rows, chartLabels, chartData.
   */
  private function buildReportData(string $report, string $granularity): array {
    $isDistributor = $this->isDistributor($this->currentUser());
    $cdaId = $isDistributor ? NULL : $this->orgContext->getUserCdaId($this->currentUser());

    switch ($report) {
      case 'revenue':
        $data = $this->reporting->getRevenueByPeriod($cdaId, $granularity);
        $headers = ['Período', 'Canal', 'Pagos', 'Valor bruto (COP)'];
        if ($isDistributor) {
          $headers[] = 'Costo Refácil (COP)';
          $headers[] = 'Neto (COP)';
        }
        $rows = [];
        $labels = [];
        $series = [];
        foreach ($data as $item) {
          $row = [
            $item['period'],
            PaymentInterface::CHANNELS[$item['channel']] ?? $item['channel'],
            $item['count'],
            number_format($item['gross'], 2, '.', ''),
          ];
          if ($isDistributor) {
            $row[] = number_format($item['cost'], 2, '.', '');
            $row[] = number_format($item['net'], 2, '.', '');
          }
          $rows[] = $row;
          $labels[] = $item['period'] . ' (' . $item['channel'] . ')';
          $series[] = $item['gross'];
        }
        return ['Recaudo por período', $headers, $rows, $labels, $series];

      case 'portfolio':
        $buckets = $this->reporting->getPortfolioAging($cdaId);
        $headers = ['Antigüedad', 'Solicitudes', 'Saldo pendiente (COP)'];
        $rows = [];
        $labels = [];
        $series = [];
        foreach ($buckets as $bucket) {
          $rows[] = [
            $bucket['label'],
            $bucket['count'],
            number_format($bucket['balance'], 2, '.', ''),
          ];
          $labels[] = $bucket['label'];
          $series[] = $bucket['balance'];
        }
        return ['Cartera 7 días por antigüedad', $headers, $rows, $labels, $series];

      case 'requests_summary':
        $data = $this->reporting->getRequestsByTypeAndStatus($cdaId);
        $headers = ['Tipo', 'Estado', 'Cantidad', 'Valor total (COP)', 'Saldo (COP)'];
        $rows = [];
        $labels = [];
        $series = [];
        foreach ($data as $item) {
          $statusLabel = ServiceRequestInterface::STATUS_LABELS[$item['status']] ?? $item['status'];
          $rows[] = [
            strtoupper($item['type']),
            $statusLabel,
            $item['count'],
            number_format($item['total'], 2, '.', ''),
            number_format($item['balance'], 2, '.', ''),
          ];
          $labels[] = strtoupper($item['type']) . ' - ' . $statusLabel;
          $series[] = $item['count'];
        }
        return ['Solicitudes por tipo y estado', $headers, $rows, $labels, $series];

      case 'pending_orders':
        $data = $this->reporting->getPendingManualOrders();
        $headers = ['N.º solicitud', 'CDA', 'Placa', 'Valor (COP)', 'Fecha creación'];
        $rows = [];
        foreach ($data as $item) {
          $rows[] = [
            $item['request_number'],
            $item['cda_name'],
            $item['vehicle_plate'],
            number_format($item['amount'], 2, '.', ''),
            date('Y-m-d H:i', $item['created']),
          ];
        }
        return ['Órdenes sin método pendientes', $headers, $rows, [], []];

      case 'reconciliation':
        $data = $this->reporting->getRefacilReconciliation();
        $headers = ['N.º pago', 'Total (COP)', 'Costo Refácil (COP)', 'Neto (COP)', 'Logs', 'Logs aprobados', 'Estado'];
        $rows = [];
        foreach ($data as $item) {
          $rows[] = [
            $item['payment_number'],
            number_format($item['total_amount'], 2, '.', ''),
            number_format($item['gateway_cost'], 2, '.', ''),
            number_format($item['net_amount'], 2, '.', ''),
            $item['tx_count'],
            $item['approved_tx_count'],
            $item['match_status'],
          ];
        }
        return ['Conciliación Refácil', $headers, $rows, [], []];

      case 'cda_ranking':
        $data = $this->reporting->getCdaRanking();
        $headers = ['CDA', 'Solicitudes', 'Valor solicitado (COP)', 'Pagos aprobados', 'Recaudo aprobado (COP)'];
        $rows = [];
        $labels = [];
        $series = [];
        foreach ($data as $item) {
          $rows[] = [
            $item['cda_name'],
            $item['request_count'],
            number_format($item['request_total'], 2, '.', ''),
            $item['approved_count'],
            number_format($item['approved_revenue'], 2, '.', ''),
          ];
          $labels[] = $item['cda_name'];
          $series[] = $item['approved_revenue'];
        }
        return ['Ranking de CDAs', $headers, $rows, $labels, $series];
    }

    throw new NotFoundHttpException();
  }

  /**
   * Checks whether account has global Distributor-level report scope.
   */
  private function isDistributor(AccountInterface $account): bool {
    return $account->hasPermission('view any payment')
      || $account->hasPermission('view any service_request')
      || $account->hasPermission('administer rtm settings');
  }

}
