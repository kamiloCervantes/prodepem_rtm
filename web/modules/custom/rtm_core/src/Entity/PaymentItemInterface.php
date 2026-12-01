<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;

/**
 * Provides an interface defining a Payment Item bridge entity.
 */
interface PaymentItemInterface extends ContentEntityInterface {

  /**
   * Returns the parent payment entity ID, or NULL.
   */
  public function getPaymentId(): ?int;

  /**
   * Returns the associated service_request entity ID, or NULL.
   */
  public function getServiceRequestId(): ?int;

  /**
   * Returns the full service request amount applied to this item.
   */
  public function getAmount(): string;

}
