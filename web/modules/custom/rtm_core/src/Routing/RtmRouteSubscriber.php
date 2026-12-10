<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Routing;

use Drupal\Core\Routing\RouteSubscriberBase;
use Drupal\rtm_core\Controller\ServiceRequestListingController;
use Symfony\Component\Routing\RouteCollection;

/**
 * Routes /solicitudes to the Twig + AJAX listing controller.
 */
final class RtmRouteSubscriber extends RouteSubscriberBase {

  /**
   * {@inheritdoc}
   */
  protected function alterRoutes(RouteCollection $collection): void {
    if ($route = $collection->get('view.service_requests.page_1')) {
      $route->setDefault('_controller', ServiceRequestListingController::class . '::index');
      $route->setDefault('_title', 'Solicitudes de servicio');
    }
  }

}
