<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Theme;

use Drupal\Core\Extension\ThemeHandlerInterface;
use Drupal\Core\Routing\RouteMatchInterface;
use Drupal\Core\Theme\ThemeNegotiatorInterface;

/**
 * Activates rtm_theme exclusively on RTM/SOAT platform routes.
 */
final class RtmThemeNegotiator implements ThemeNegotiatorInterface {

  public function __construct(
    private readonly ThemeHandlerInterface $themeHandler,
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

    return FALSE;
  }

  /**
   * {@inheritdoc}
   */
  public function determineActiveTheme(RouteMatchInterface $route_match): string {
    return 'rtm_theme';
  }

}
