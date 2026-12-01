<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface defining a payment mode configuration entity.
 */
interface PaymentModeInterface extends ConfigEntityInterface {

  /**
   * Returns whether this payment mode charges online via payment gateway.
   */
  public function isOnlineCharge(): bool;

  /**
   * Sets whether this payment mode charges online via payment gateway.
   */
  public function setOnlineCharge(bool $onlineCharge): self;

  /**
   * Returns the due period in calendar days (0 for immediate or none).
   */
  public function getDueDays(): int;

  /**
   * Sets the due period in calendar days.
   */
  public function setDueDays(int $dueDays): self;

  /**
   * Returns whether multiple requests can be paid together in a batch.
   */
  public function allowsBatch(): bool;

  /**
   * Sets whether multiple requests can be paid together in a batch.
   */
  public function setAllowsBatch(bool $allowsBatch): self;

  /**
   * Returns the sort weight.
   */
  public function getWeight(): int;

  /**
   * Sets the sort weight.
   */
  public function setWeight(int $weight): self;

}
