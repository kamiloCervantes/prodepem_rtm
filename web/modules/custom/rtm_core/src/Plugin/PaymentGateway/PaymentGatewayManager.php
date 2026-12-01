<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\PaymentGateway;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\rtm_core\Attribute\PaymentGateway;
use Drupal\rtm_core\PaymentGateway\PaymentGatewayInterface;

/**
 * Manages PaymentGateway plugins.
 */
final class PaymentGatewayManager extends DefaultPluginManager {

  /**
   * Constructs a PaymentGatewayManager.
   *
   * @param \Traversable<string, string> $namespaces
   *   Plugin namespaces.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   Module handler.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    parent::__construct(
      'Plugin/PaymentGateway',
      $namespaces,
      $module_handler,
      PaymentGatewayInterface::class,
      PaymentGateway::class,
    );
    $this->alterInfo('rtm_payment_gateway_info');
    $this->setCacheBackend($cache_backend, 'rtm_payment_gateway_plugins');
  }

}
