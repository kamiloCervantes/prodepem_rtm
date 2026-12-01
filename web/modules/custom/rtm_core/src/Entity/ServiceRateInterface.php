<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\ContentEntityInterface;
use Drupal\Core\Entity\EntityChangedInterface;

/**
 * Provides an interface defining a Service Rate content entity.
 */
interface ServiceRateInterface extends ContentEntityInterface, EntityChangedInterface {

  /**
   * Returns the request type machine name (rtm or soat).
   */
  public function getRequestType(): string;

  /**
   * Returns the referenced vehicle_type taxonomy term ID.
   */
  public function getVehicleTypeId(): ?int;

  /**
   * Returns the rate amount in COP as a decimal string.
   */
  public function getAmount(): string;

  /**
   * Returns the start date (YYYY-MM-DD).
   */
  public function getValidFrom(): string;

  /**
   * Returns the optional end date (YYYY-MM-DD) or NULL.
   */
  public function getValidTo(): ?string;

  /**
   * Returns the source filename if imported from Excel.
   */
  public function getSourceFile(): string;

}
