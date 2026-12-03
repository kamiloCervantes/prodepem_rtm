<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Drupal\rtm_core\Service\RtmReportingService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders the role-scoped /panel dashboard.
 */
final class RtmDashboardController extends ControllerBase {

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
   * Renders the /panel dashboard page.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function index(): array {
    $isGlobal = $this->currentUser()->hasPermission('view any service_request')
      || $this->currentUser()->hasPermission('administer rtm settings');
    $cdaId = $isGlobal ? NULL : $this->orgContext->getUserCdaId($this->currentUser());
    $summary = $this->reporting->getDashboardSummary($cdaId);

    $cards = [
      'to_pay' => [
        'label' => $this->t('Solicitudes por pagar'),
        'value' => $this->t('@cnt ($@amt COP)', [
          '@cnt' => $summary['to_pay']['count'],
          '@amt' => number_format($summary['to_pay']['balance'], 0, ',', '.'),
        ]),
        'class' => 'rtm-kpi--info',
      ],
      'overdue' => [
        'label' => $this->t('Solicitudes vencidas'),
        'value' => $this->t('@cnt ($@amt COP)', [
          '@cnt' => $summary['overdue']['count'],
          '@amt' => number_format($summary['overdue']['balance'], 0, ',', '.'),
        ]),
        'class' => 'rtm-kpi--danger',
      ],
      'monthly_revenue' => [
        'label' => $this->t('Recaudo del mes'),
        'value' => $this->t('$@amt COP (@cnt pagos)', [
          '@amt' => number_format($summary['monthly_revenue']['gross'], 0, ',', '.'),
          '@cnt' => $summary['monthly_revenue']['count'],
        ]),
        'class' => 'rtm-kpi--success',
      ],
    ];

    if ($isGlobal) {
      $cards['monthly_net'] = [
        'label' => $this->t('Neto del mes (después de costo pasarela)'),
        'value' => $this->t('$@net COP (costo: $@cost)', [
          '@net' => number_format($summary['monthly_revenue']['net'], 0, ',', '.'),
          '@cost' => number_format($summary['monthly_revenue']['cost'], 0, ',', '.'),
        ]),
        'class' => 'rtm-kpi--neutral',
      ];
    }
    elseif (is_array($summary['credit'])) {
      $cards['credit'] = [
        'label' => $this->t('Cupo disponible 7 días'),
        'value' => $this->t('Cupo disponible: $@avail de $@limit COP', [
          '@avail' => number_format($summary['credit']['available'], 0, ',', '.'),
          '@limit' => number_format($summary['credit']['limit'], 0, ',', '.'),
        ]),
        'class' => 'rtm-kpi--neutral',
      ];
    }

    $kpiMarkup = '<div class="rtm-kpi-grid">';
    foreach ($cards as $card) {
      $kpiMarkup .= sprintf(
        '<div class="rtm-kpi-card %s"><div class="rtm-kpi-label">%s</div><div class="rtm-kpi-value">%s</div></div>',
        $card['class'],
        htmlspecialchars((string) $card['label'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string) $card['value'], ENT_QUOTES, 'UTF-8'),
      );
    }
    $kpiMarkup .= '</div>';

    $statusRows = [];
    foreach ($summary['by_status'] as $status => $data) {
      $statusRows[] = [
        ServiceRequestInterface::STATUS_LABELS[$status] ?? $status,
        $data['count'],
        '$' . number_format($data['total'], 0, ',', '.') . ' COP',
        '$' . number_format($data['balance'], 0, ',', '.') . ' COP',
      ];
    }

    $build = [
      'kpis' => [
        '#markup' => $kpiMarkup,
      ],
      'status_heading' => [
        '#markup' => '<h3>' . $this->t('Solicitudes por estado') . '</h3>',
      ],
      'status_table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('Estado'),
          $this->t('Cantidad'),
          $this->t('Valor total'),
          $this->t('Saldo pendiente'),
        ],
        '#rows' => $statusRows,
        '#empty' => $this->t('No hay solicitudes registradas aún.'),
      ],
      'quick_links' => [
        '#type' => 'operations',
        '#links' => [
          'requests' => [
            'title' => $this->t('Ver solicitudes'),
            'url' => Url::fromRoute('entity.service_request.collection'),
          ],
          'reports' => [
            'title' => $this->t('Ir a reportes'),
            'url' => Url::fromRoute('rtm_core.reports'),
          ],
        ],
      ],
    ];

    if ($this->moduleHandler()->moduleExists('charts') && $summary['by_status'] !== []) {
      $labels = [];
      $counts = [];
      foreach ($summary['by_status'] as $status => $data) {
        $labels[] = ServiceRequestInterface::STATUS_LABELS[$status] ?? $status;
        $counts[] = $data['count'];
      }
      $build['status_chart'] = [
        '#type' => 'chart',
        '#chart_type' => 'column',
        '#title' => $this->t('Solicitudes por estado'),
        'xaxis' => [
          '#type' => 'chart_xaxis',
          '#labels' => $labels,
        ],
        'series' => [
          '#type' => 'chart_data',
          '#title' => $this->t('Solicitudes'),
          '#data' => $counts,
        ],
      ];
    }

    return $build;
  }

}
