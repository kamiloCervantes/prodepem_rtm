<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;

/**
 * Provides an interface defining an RTM CDA organization entity.
 */
interface RtmCdaInterface extends ContentEntityInterface, EntityChangedInterface {

  /**
   * Gets the CDA name.
   */
  public function getName(): string;

  /**
   * Sets the CDA name.
   */
  public function setName(string $name): static;

  /**
   * Gets the CDA NIT.
   */
  public function getNit(): string;

  /**
   * Gets the CDA city.
   */
  public function getCity(): string;

  /**
   * Gets the maximum active users allowed for this CDA.
   */
  public function getMaxUsers(): int;

  /**
   * Sets the maximum active users allowed for this CDA.
   */
  public function setMaxUsers(int $maxUsers): static;

  /**
   * Checks whether 7-day credit is enabled for this CDA.
   */
  public function isCreditEnabled(): bool;

  /**
   * Gets the 7-day credit limit in COP.
   */
  public function getCreditLimit(): string;

  /**
   * Checks whether the CDA organization is active.
   */
  public function isActive(): bool;

}
