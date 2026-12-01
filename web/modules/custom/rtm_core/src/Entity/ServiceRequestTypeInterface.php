<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityInterface;

/**
 * Provides an interface defining a service request type config entity.
 */
interface ServiceRequestTypeInterface extends ConfigEntityInterface {

  /**
   * Returns the list of allowed payment mode IDs for this request type.
   *
   * @return array<int, string>
   *   The allowed payment mode machine names.
   */
  public function getAllowedPaymentModes(): array;

  /**
   * Sets the allowed payment mode IDs for this request type.
   *
   * @param array<int, string> $paymentModes
   *   The allowed payment mode machine names.
   */
  public function setAllowedPaymentModes(array $paymentModes): self;

  /**
   * Checks whether a given payment mode ID is allowed for this request type.
   */
  public function allowsPaymentMode(string $paymentModeId): bool;

  /**
   * Returns the rate calculator plugin ID for this request type.
   */
  public function getRateCalculator(): string;

  /**
   * Sets the rate calculator plugin ID for this request type.
   */
  public function setRateCalculator(string $pluginId): self;

}
