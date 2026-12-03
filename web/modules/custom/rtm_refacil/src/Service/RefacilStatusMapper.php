<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Service;

use Drupal\rtm_core\Entity\PaymentInterface;

/**
 * Maps Refácil Pay API 2.0 numeric status codes to internal payment statuses.
 */
final class RefacilStatusMapper {

  /**
   * Maps a Refácil status code to a PaymentInterface::STATUS_* constant.
   */
  public function map(int|string $refacilStatus): string {
    return match ((string) $refacilStatus) {
      '2' => PaymentInterface::STATUS_APROBADO,
      '1', '9' => PaymentInterface::STATUS_EN_PROCESO,
      '0', '3' => PaymentInterface::STATUS_RECHAZADO,
      '5' => PaymentInterface::STATUS_EXPIRADO,
      default => PaymentInterface::STATUS_EN_PROCESO,
    };
  }

}
