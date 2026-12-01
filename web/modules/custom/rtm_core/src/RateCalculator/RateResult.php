<?php

declare(strict_types=1);

namespace Drupal\rtm_core\RateCalculator;

/**
 * Immutable value object representing a calculated service rate.
 */
final class RateResult {

  /**
   * Constructs a RateResult.
   *
   * @param string $amount
   *   Calculated monetary amount formatted as decimal string.
   * @param string $source
   *   Rate calculator plugin ID used to compute the rate.
   * @param string $reference
   *   Rate identifier or code used as reference.
   * @param array<string, mixed> $details
   *   Structured breakdown and input variables used for traceability.
   */
  public function __construct(
    public readonly string $amount,
    public readonly string $source,
    public readonly string $reference,
    public readonly array $details = [],
  ) {}

}
