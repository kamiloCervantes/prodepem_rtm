<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\RateCalculator;

use Drupal\Core\Cache\CacheBackendInterface;
use Drupal\Core\Extension\ModuleHandlerInterface;
use Drupal\Core\Plugin\DefaultPluginManager;
use Drupal\rtm_core\Attribute\RateCalculator;

/**
 * Manages RateCalculator plugins.
 */
final class RateCalculatorManager extends DefaultPluginManager {

  /**
   * Constructs a RateCalculatorManager object.
   *
   * @param \Traversable<string, string> $namespaces
   *   An object that implements \Traversable which contains the root paths
   *   keyed by the corresponding namespace to look for plugin implementations.
   * @param \Drupal\Core\Cache\CacheBackendInterface $cache_backend
   *   Cache backend instance to use.
   * @param \Drupal\Core\Extension\ModuleHandlerInterface $module_handler
   *   The module handler to invoke the alter hook with.
   */
  public function __construct(
    \Traversable $namespaces,
    CacheBackendInterface $cache_backend,
    ModuleHandlerInterface $module_handler,
  ) {
    parent::__construct(
      'Plugin/RateCalculator',
      $namespaces,
      $module_handler,
      RateCalculatorInterface::class,
      RateCalculator::class,
    );
    $this->alterInfo('rtm_rate_calculator_info');
    $this->setCacheBackend($cache_backend, 'rtm_rate_calculator_plugins');
  }

}
