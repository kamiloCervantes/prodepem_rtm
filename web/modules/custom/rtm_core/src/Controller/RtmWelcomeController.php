<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Url;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Drupal\rtm_core\Service\RtmReportingService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders the role-adapted /bienvenida landing page after login.
 */
final class RtmWelcomeController extends ControllerBase {

  public function __construct(
    private readonly OrganizationContextInterface $orgContext,
    private readonly RtmReportingService $reporting,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.organization_context'),
      $container->get('rtm_core.reporting'),
    );
  }

  /**
   * Renders the /bienvenida page tailored to the current user's role.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function index(): array {
    $account = $this->currentUser();
    $roles = $account->getRoles(TRUE);
    $name = $account->getDisplayName();

    if (in_array('distribuidor', $roles, TRUE)) {
      $roleTitle = $this->t('Distribuidor');
      $subtitle = $this->t('Supervisa todas las organizaciones CDA, valida pagos manuales o en revisión y gestiona el avance de solicitudes.');
      $summary = $this->reporting->getDashboardSummary(NULL);
      $contextLine = $this->t('Recaudo del mes: $@gross COP | Por pagar: @cnt ($@bal COP)', [
        '@gross' => number_format($summary['monthly_revenue']['gross'], 0, ',', '.'),
        '@cnt' => $summary['to_pay']['count'],
        '@bal' => number_format($summary['to_pay']['balance'], 0, ',', '.'),
      ]);
      $cards = [
        [
          'title' => $this->t('Tablero operativo'),
          'desc' => $this->t('Indicadores globales de solicitudes, vencidas y recaudo.'),
          'route' => 'rtm_core.dashboard',
          'btn' => $this->t('Ir al tablero'),
        ],
        [
          'title' => $this->t('Solicitudes de servicio'),
          'desc' => $this->t('Consulta, avanza a en proceso/finalizada y exporta.'),
          'route' => 'entity.service_request.collection',
          'btn' => $this->t('Ver solicitudes'),
        ],
        [
          'title' => $this->t('Pagos y conciliación'),
          'desc' => $this->t('Revisa pagos Refácil, resuelve en revisión y registra pagos manuales.'),
          'route' => 'entity.payment.collection',
          'btn' => $this->t('Ver pagos'),
        ],
        [
          'title' => $this->t('Organizaciones CDA'),
          'desc' => $this->t('Administra CDAs, cupos de crédito y límites de usuarios.'),
          'route' => 'entity.rtm_cda.collection',
          'btn' => $this->t('Gestionar CDAs'),
        ],
        [
          'title' => $this->t('Reportes y auditoría'),
          'desc' => $this->t('Ranking de CDAs, cartera 7 días, conciliación y trazabilidad.'),
          'route' => 'rtm_core.reports',
          'btn' => $this->t('Abrir reportes'),
        ],
      ];
    }
    elseif (in_array('cda_admin', $roles, TRUE)) {
      $cda = $this->orgContext->getUserCda($account);
      $cdaName = $cda !== NULL ? $cda->label() : $this->t('Tu organización CDA');
      $roleTitle = $this->t('Administrador de organización CDA');
      $subtitle = $this->t('Gestiona las solicitudes, pagos y equipo de usuarios de @cda.', ['@cda' => $cdaName]);
      $summary = $this->reporting->getDashboardSummary($cda !== NULL ? (int) $cda->id() : NULL);
      $avail = is_array($summary['credit']) ? number_format($summary['credit']['available'], 0, ',', '.') : '0';
      $limit = is_array($summary['credit']) ? number_format($summary['credit']['limit'], 0, ',', '.') : '0';
      $contextLine = $this->t('Organización: @cda | Cupo 7 días disponible: $@avail de $@limit COP', [
        '@cda' => $cdaName,
        '@avail' => $avail,
        '@limit' => $limit,
      ]);
      $cards = [
        [
          'title' => $this->t('Nueva solicitud RTM'),
          'desc' => $this->t('Registra una revisión técnico-mecánica con tarifa vigente.'),
          'route' => 'rtm_core.service_request_create',
          'params' => ['tipo' => 'rtm'],
          'btn' => $this->t('Crear RTM'),
        ],
        [
          'title' => $this->t('Nueva solicitud SOAT'),
          'desc' => $this->t('Registra una solicitud SOAT y selecciona modo de pago.'),
          'route' => 'rtm_core.service_request_create',
          'params' => ['tipo' => 'soat'],
          'btn' => $this->t('Crear SOAT'),
        ],
        [
          'title' => $this->t('Solicitudes por pagar'),
          'desc' => $this->t('Paga en bloque tus solicitudes pendientes a 7 días.'),
          'route' => 'rtm_core.pending_requests_pay',
          'btn' => $this->t('Pagar pendientes'),
        ],
        [
          'title' => $this->t('Usuarios de mi organización'),
          'desc' => $this->t('Crea, edita o bloquea colaboradores de tu CDA.'),
          'route' => 'rtm_core.organization_users',
          'btn' => $this->t('Gestionar equipo'),
        ],
        [
          'title' => $this->t('Tablero de indicadores'),
          'desc' => $this->t('Visualiza el estado de tus solicitudes y recaudo del mes.'),
          'route' => 'rtm_core.dashboard',
          'btn' => $this->t('Ir al tablero'),
        ],
      ];
    }
    elseif (in_array('cda_colaborador', $roles, TRUE)) {
      $cda = $this->orgContext->getUserCda($account);
      $cdaName = $cda !== NULL ? $cda->label() : $this->t('Tu organización CDA');
      $roleTitle = $this->t('Colaborador de organización CDA');
      $subtitle = $this->t('Crea solicitudes RTM/SOAT y consulta el estado de pagos de @cda.', ['@cda' => $cdaName]);
      $summary = $this->reporting->getDashboardSummary($cda !== NULL ? (int) $cda->id() : NULL);
      $contextLine = $this->t('Organización: @cda | Por pagar: @cnt ($@bal COP)', [
        '@cda' => $cdaName,
        '@cnt' => $summary['to_pay']['count'],
        '@bal' => number_format($summary['to_pay']['balance'], 0, ',', '.'),
      ]);
      $cards = [
        [
          'title' => $this->t('Nueva solicitud RTM'),
          'desc' => $this->t('Crea una nueva solicitud RTM en Prepago o Pago a 7 días.'),
          'route' => 'rtm_core.service_request_create',
          'params' => ['tipo' => 'rtm'],
          'btn' => $this->t('Crear RTM'),
        ],
        [
          'title' => $this->t('Nueva solicitud SOAT'),
          'desc' => $this->t('Calcula la tarifa SOAT y genera la solicitud.'),
          'route' => 'rtm_core.service_request_create',
          'params' => ['tipo' => 'soat'],
          'btn' => $this->t('Crear SOAT'),
        ],
        [
          'title' => $this->t('Mis solicitudes'),
          'desc' => $this->t('Consulta todas las solicitudes registradas por tu CDA.'),
          'route' => 'entity.service_request.collection',
          'btn' => $this->t('Ver solicitudes'),
        ],
        [
          'title' => $this->t('Solicitudes por pagar'),
          'desc' => $this->t('Selecciona solicitudes a 7 días y págalas en línea.'),
          'route' => 'rtm_core.pending_requests_pay',
          'btn' => $this->t('Ir a por pagar'),
        ],
      ];
    }
    else {
      $roleTitle = $this->t('Administrador');
      $subtitle = $this->t('Acceso administrativo completo a la plataforma PRODEPEM RTM & SOAT.');
      $contextLine = $this->t('Panel de administración y configuración general.');
      $cards = [
        [
          'title' => $this->t('Contenido del sitio'),
          'desc' => $this->t('Administración general de Drupal.'),
          'route' => 'system.admin_content',
          'btn' => $this->t('Ir a contenido'),
        ],
        [
          'title' => $this->t('Tablero RTM / SOAT'),
          'desc' => $this->t('Indicadores operativos de la plataforma RTM.'),
          'route' => 'rtm_core.dashboard',
          'btn' => $this->t('Ir al tablero'),
        ],
      ];
    }

    $cardsHtml = '<div class="row g-3 mt-2">';
    foreach ($cards as $card) {
      $url = Url::fromRoute($card['route'], $card['params'] ?? [])->toString();
      $cardsHtml .= sprintf(
        '<div class="col-md-6 col-xl-4"><div class="card h-100 shadow-sm"><div class="card-body d-flex flex-column">'
        . '<h5 class="card-title">%s</h5><p class="card-text text-muted flex-grow-1">%s</p>'
        . '<a href="%s" class="btn btn-primary btn-sm align-self-start">%s</a>'
        . '</div></div></div>',
        htmlspecialchars((string) $card['title'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string) $card['desc'], ENT_QUOTES, 'UTF-8'),
        htmlspecialchars($url, ENT_QUOTES, 'UTF-8'),
        htmlspecialchars((string) $card['btn'], ENT_QUOTES, 'UTF-8'),
      );
    }
    $cardsHtml .= '</div>';

    $headerHtml = sprintf(
      '<div class="card border-0 shadow-sm mb-3"><div class="card-body">'
      . '<span class="badge bg-primary mb-2">%s</span>'
      . '<h2 class="h4 mb-1">%s</h2>'
      . '<p class="text-muted mb-2">%s</p>'
      . '<div class="small fw-semibold text-secondary">%s</div>'
      . '</div></div>',
      htmlspecialchars((string) $roleTitle, ENT_QUOTES, 'UTF-8'),
      htmlspecialchars((string) $this->t('Bienvenido, @name', ['@name' => $name]), ENT_QUOTES, 'UTF-8'),
      htmlspecialchars((string) $subtitle, ENT_QUOTES, 'UTF-8'),
      htmlspecialchars((string) $contextLine, ENT_QUOTES, 'UTF-8'),
    );

    return [
      'welcome_header' => [
        '#markup' => $headerHtml,
      ],
      'welcome_cards' => [
        '#markup' => $cardsHtml,
      ],
    ];
  }

}
