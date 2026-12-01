<?php

declare(strict_types=1);

namespace Drupal\rtm_core\PaymentGateway;

/**
 * Value object returned after querying payment status from a gateway.
 */
final class GatewayStatusResult {

  /**
   * Constructs a GatewayStatusResult.
   *
   * @param string $mappedStatus
   *   Internal PaymentInterface status key.
   * @param string $gatewayStatus
   *   Raw gateway status string.
   * @param string $transactionId
   *   Gateway transaction ID.
   * @param string $realAmount
   *   Amount reported by the gateway as paid.
   * @param string $gatewayCost
   *   Fee charged by the gateway.
   * @param string $netAmount
   *   Net amount received after gateway cost.
   * @param array<string, mixed> $rawResponse
   *   Sanitized gateway response payload.
   * @param int $httpCode
   *   HTTP status code.
   */
  public function __construct(
    public readonly string $mappedStatus,
    public readonly string $gatewayStatus,
    public readonly string $transactionId,
    public readonly string $realAmount = '0.00',
    public readonly string $gatewayCost = '0.00',
    public readonly string $netAmount = '0.00',
    public readonly array $rawResponse = [],
    public readonly int $httpCode = 200,
  ) {}

}
