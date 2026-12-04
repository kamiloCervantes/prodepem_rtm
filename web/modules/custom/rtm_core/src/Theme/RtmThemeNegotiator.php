<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Theme;

use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\Core\Theme\ThemeNegotiatorInterface;

/**
 * Activates rtm_theme for RTM/SOAT routes and RTM frontend roles.
 */
final class RtmThemeNegotiator implements ThemeNegotiatorInterface {

  private const RTM_FRONTEND_ROLES = [
    'distribuidor',
    'cda_admin',
    'cda_colaborador',
  ];

  public function __construct(
    private readonly ThemeHandlerInterface $themeHandler,
    private readonly AccountProxyInterface $currentUser,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function applies(RouteMatchInterface $route_match): bool {
    if (!$this->themeHandler->themeExists('rtm_theme')) {
      return FALSE;
    }

    $routeName = (string) ($route_match->getRouteName() ?? '');
    if ($routeName === '' || str_starts_with($routeName, 'prodepem_solicitudes_rtm.')) {
      return FALSE;
    }

    $routeObject = $route_match->getRouteObject();
    $path = $routeObject !== NULL ? $routeObject->getPath() : '';

    if (str_starts_with($path, '/admin/config/prodepem/rtm-admin')) {
      return FALSE;
    }

    foreach ([
      '/bienvenida',
      '/panel',
      '/reportes',
      '/solicitudes',
      '/pagos',
      '/organizacion',
      '/admin/rtm',
      '/admin/config/rtm',
    ] as $prefix) {
      if (str_starts_with($path, $prefix)) {
        return TRUE;
      }
    }

    foreach ([
      'rtm_core.',
      'rtm_refacil.',
      'entity.service_request.',
      'entity.payment.',
      'entity.rtm_cda.',
      'view.service_requests',
      'view.payments',
      'view.rtm_cda_admin',
      'view.cda_users',
    ] as $routePrefix) {
      if (str_starts_with($routeName, $routePrefix)) {
        return TRUE;
      }
    }

    if (in_array($routeName, [
      'user.login',
      'user.pass',
      'user.reset',
      'user.reset.login',
      'user.reset.form',
    ], TRUE)) {
      return TRUE;
    }

    // For RTM roles (distribuidor, cda_admin, cda_colaborador), use rtm_theme
    // across application frontend routes (e.g. /user, /admin/people, etc.).
    $userRoles = $this->currentUser->getRoles(TRUE);
    foreach (self::RTM_FRONTEND_ROLES as $role) {
      if (in_array($role, $userRoles, TRUE)) {
        return TRUE;
      }
    }

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function determineActiveTheme(RouteMatchInterface $route_match): string {
    return 'rtm_theme';
  }

}
