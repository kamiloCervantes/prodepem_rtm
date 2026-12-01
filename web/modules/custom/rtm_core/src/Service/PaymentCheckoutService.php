<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentInterface;

/**
 * Coordinates online gateway checkout creation and return synchronization.
 */
final class PaymentCheckoutService {

  public function __construct(
    private readonly PaymentBuilder $paymentBuilder,
    private readonly PaymentGatewayResolver $gatewayResolver,
    private readonly PaymentStateManager $paymentStateManager,
  ) {}

  /**
   * Builds a Refácil-channel payment, calls the gateway, and sets in_proceso.
   *
   * @param array<int, \Drupal\rtm_core\Entity\ServiceRequestInterface> $requests
   *   Requests to include in the payment.
   * @param \Drupal\Core\Session\AccountInterface $actor
   *   User initiating the payment.
   * @param array<string, mixed> $options
   *   Additional gateway options.
   */
  public function startGatewayPayment(array $requests, AccountInterface $actor, array $options = []): PaymentInterface {
    $payment = $this->paymentBuilder->createForRequests(
      $requests,
      PaymentInterface::CHANNEL_REFACIL,
      $actor,
    );

    if (!isset($options['return_url'])) {
      $options['return_url'] = Url::fromRoute('rtm_core.payment_return', [
        'payment' => $payment->id(),
      ], ['absolute' => TRUE])->toString();
    }

    $gateway = $this->gatewayResolver->getActiveGateway();
    $linkResult = $gateway->createPaymentLink($payment, $requests, $options);
    $this->paymentStateManager->markInProgress(
      $payment,
      $linkResult->transactionId,
      $linkResult->paymentUrl,
    );

    return $payment;
  }

  /**
   * Queries gateway status if needed and updates payment & request states.
   */
  public function syncPaymentStatus(PaymentInterface $payment, AccountInterface $actor): PaymentInterface {
    $current = $payment->getStatus();
    if (in_array($current, [
      PaymentInterface::STATUS_APROBADO,
      PaymentInterface::STATUS_ANULADO,
    ], TRUE)) {
      return $payment;
    }

    $gateway = $this->gatewayResolver->getActiveGateway();
    $statusResult = $gateway->queryStatus($payment);

    if ($statusResult->mappedStatus === PaymentInterface::STATUS_APROBADO) {
      if (bccomp($statusResult->realAmount, $payment->getTotalAmount(), 2) !== 0
        && (float) $statusResult->realAmount > 0) {
        return $this->paymentStateManager->markInRevision($payment, $statusResult->transactionId);
      }

      return $this->paymentStateManager->approve($payment, $actor, [
        'transaction_id' => $statusResult->transactionId,
        'gateway_cost' => $statusResult->gatewayCost,
        'net_amount' => $statusResult->netAmount,
      ]);
    }

    if ($statusResult->mappedStatus === PaymentInterface::STATUS_EN_REVISION) {
      return $this->paymentStateManager->markInRevision($payment, $statusResult->transactionId);
    }

    if (in_array($statusResult->mappedStatus, [
      PaymentInterface::STATUS_RECHAZADO,
      PaymentInterface::STATUS_EXPIRADO,
    ], TRUE)) {
      return $this->paymentStateManager->markFailed($payment, $statusResult->mappedStatus);
    }

    return $payment;
  }

}
