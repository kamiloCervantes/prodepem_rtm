<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\rtm_core\PaymentGateway\PaymentGatewayInterface;
use Drupal\rtm_core\Plugin\PaymentGateway\PaymentGatewayManager;

/**
 * Resolves the active PaymentGateway plugin (FakeGateway or RefacilGateway).
 */
final class PaymentGatewayResolver {

  public function __construct(
    private readonly PaymentGatewayManager $gatewayManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Instantiates the configured active payment gateway plugin.
   */
  public function getActiveGateway(): PaymentGatewayInterface {
    $pluginId = (string) ($this->configFactory->get('rtm_core.settings')->get('active_gateway') ?: 'fake');
    if (!$this->gatewayManager->hasDefinition($pluginId)) {
      $pluginId = 'fake';
    }
    /** @var \Drupal\rtm_core\PaymentGateway\PaymentGatewayInterface $plugin */
    $plugin = $this->gatewayManager->createInstance($pluginId);
    return $plugin;
  }

}
