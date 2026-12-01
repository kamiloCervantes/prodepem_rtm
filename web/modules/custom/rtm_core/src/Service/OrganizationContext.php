<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\Core\Session\AccountProxyInterface;
use Drupal\rtm_core\Entity\RtmCdaInterface;
use Drupal\user\UserInterface;

/**
 * Default implementation of OrganizationContextInterface.
 */
final class OrganizationContext implements OrganizationContextInterface {

  public function __construct(
    private readonly AccountProxyInterface $currentUser,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public function getCurrentCda(): ?RtmCdaInterface {
    return $this->getUserCda($this->currentUser);
  }

  /**
   * {@inheritdoc}
   */
  public function getCurrentCdaId(): ?int {
    return $this->getUserCdaId($this->currentUser);
  }

  /**
   * {@inheritdoc}
   */
  public function getUserCda(AccountInterface $account): ?RtmCdaInterface {
    $cdaId = $this->getUserCdaId($account);
    if ($cdaId === NULL) {
      return NULL;
    }

    $cda = $this->entityTypeManager->getStorage('rtm_cda')->load($cdaId);
    return $cda instanceof RtmCdaInterface ? $cda : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getUserCdaId(AccountInterface $account): ?int {
    if ($account->isAnonymous()) {
      return NULL;
    }

    $user = $account instanceof UserInterface
      ? $account
      : $this->entityTypeManager->getStorage('user')->load($account->id());

    if (!$user instanceof UserInterface || !$user->hasField('cda_id') || $user->get('cda_id')->isEmpty()) {
      return NULL;
    }

    $targetId = $user->get('cda_id')->target_id;
    return is_numeric($targetId) ? (int) $targetId : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function countActiveUsers(int $cdaId, ?int $excludeUid = NULL): int {
    $query = $this->entityTypeManager->getStorage('user')->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->condition('cda_id', $cdaId);

    if ($excludeUid !== NULL && $excludeUid > 0) {
      $query->condition('uid', $excludeUid, '<>');
    }

    return (int) $query->count()->execute();
  }

  /**
   * {@inheritdoc}
   */
  public function countActiveAdmins(int $cdaId, ?int $excludeUid = NULL): int {
    $query = $this->entityTypeManager->getStorage('user')->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', 1)
      ->condition('cda_id', $cdaId)
      ->condition('roles', 'cda_admin');

    if ($excludeUid !== NULL && $excludeUid > 0) {
      $query->condition('uid', $excludeUid, '<>');
    }

    return (int) $query->count()->execute();
  }

}
