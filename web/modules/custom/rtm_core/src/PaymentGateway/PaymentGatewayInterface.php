<?php

declare(strict_types=1);

namespace Drupal\rtm_core\PaymentGateway;

use Drupal\Component\Plugin\PluginInspectionInterface;
use Drupal\rtm_core\Entity\PaymentInterface;

/**
 * Contract for online payment gateway plugins (FakeGateway, RefacilGateway).
 */
interface PaymentGatewayInterface extends PluginInspectionInterface {

  /**
   * Creates an online checkout link for a payment entity.
   *
   * @param \Drupal\rtm_core\Entity\PaymentInterface $payment
   *   The payment entity to charge.
   * @param array<int, \Drupal\rtm_core\Entity\ServiceRequestInterface> $requests
   *   The linked service request entities.
   * @param array<string, mixed> $options
   *   Optional caller context (return_url, payer_ip, etc.).
   */
  public function createPaymentLink(PaymentInterface $payment, array $requests, array $options = []): GatewayLinkResult;

  /**
   * Queries current transaction status directly from the payment gateway.
   */
  public function queryStatus(PaymentInterface $payment): GatewayStatusResult;

}
