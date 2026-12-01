<?php

declare(strict_types=1);

namespace Drupal\rtm_core\PaymentGateway;

/**
 * Value object returned after generating a payment gateway checkout link.
 */
final class GatewayLinkResult {

  /**
   * Constructs a GatewayLinkResult.
   *
   * @param string $paymentUrl
   *   URL to redirect the payer to complete checkout.
   * @param string $transactionId
   *   Gateway transaction reference ID.
   * @param string $gatewayReference
   *   Idempotency reference sent to the gateway.
   * @param array<string, mixed> $rawResponse
   *   Sanitized gateway response payload.
   * @param int $httpCode
   *   HTTP status code.
   */
  public function __construct(
    public readonly string $paymentUrl,
    public readonly string $transactionId,
    public readonly string $gatewayReference,
    public readonly array $rawResponse = [],
    public readonly int $httpCode = 200,
  ) {}

}
