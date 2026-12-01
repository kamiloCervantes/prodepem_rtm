<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Row-level CDA access control handler for payment entities.
 */
final class PaymentAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

  public function __construct(
    EntityTypeInterface $entity_type,
    protected OrganizationContextInterface $organizationContext,
  ) {
    parent::__construct($entity_type);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('rtm_core.organization_context'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    assert($entity instanceof PaymentInterface);

    if ($operation === 'view') {
      if ($account->hasPermission('view any payment')) {
        return AccessResult::allowed()->cachePerPermissions();
      }

      if ($account->hasPermission('view own payment')) {
        $userCdaId = $this->organizationContext->getUserCdaId($account);
        return AccessResult::allowedIf($userCdaId !== NULL && $entity->getCdaId() === $userCdaId)
          ->cachePerUser()
          ->cachePerPermissions()
          ->addCacheableDependency($entity);
      }

      return AccessResult::forbidden()->cachePerPermissions();
    }

    return AccessResult::allowedIfHasPermission($account, 'administer rtm settings');
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $context
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    return AccessResult::allowedIf(
      $account->hasPermission('pay service_request') || $account->hasPermission('register manual payment'),
    )->cachePerPermissions();
  }

}
