<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\RtmCdaInterface;

/**
 * Resolves the CDA organization context for users.
 */
interface OrganizationContextInterface {

  /**
   * Gets the CDA entity for the current user, if any.
   */
  public function getCurrentCda(): ?RtmCdaInterface;

  /**
   * Gets the CDA entity ID for the current user, if any.
   */
  public function getCurrentCdaId(): ?int;

  /**
   * Gets the CDA entity for a given user account, if any.
   */
  public function getUserCda(AccountInterface $account): ?RtmCdaInterface;

  /**
   * Gets the CDA entity ID for a given user account, if any.
   */
  public function getUserCdaId(AccountInterface $account): ?int;

  /**
   * Counts active users belonging to a CDA organization.
   */
  public function countActiveUsers(int $cdaId, ?int $excludeUid = NULL): int;

  /**
   * Counts active cda_admin users belonging to a CDA organization.
   */
  public function countActiveAdmins(int $cdaId, ?int $excludeUid = NULL): int;

}
