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
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Row-level CDA access control handler for service_request entities.
 */
final class ServiceRequestAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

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
   *
   * @phpstan-param array<string, mixed> $context
   */
  protected function checkCreateAccess(AccountInterface $account, array $context, $entity_bundle = NULL): AccessResultInterface {
    if (!is_string($entity_bundle) || $entity_bundle === '') {
      return AccessResult::forbidden()->cachePerPermissions();
    }

    if (!$account->hasPermission('create service_request ' . $entity_bundle)) {
      return AccessResult::forbidden()->cachePerPermissions();
    }

    if ($account->hasPermission('view any service_request')) {
      return AccessResult::allowed()->cachePerPermissions();
    }

    $cda = $this->organizationContext->getUserCda($account);
    if ($cda === NULL || !$cda->isActive()) {
      return AccessResult::forbidden('Tu cuenta no pertenece a una organización CDA activa.')
        ->cachePerUser()
        ->cachePerPermissions();
    }

    return AccessResult::allowed()
      ->cachePerUser()
      ->cachePerPermissions()
      ->addCacheableDependency($cda);
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    assert($entity instanceof ServiceRequestInterface);

    if ($operation === 'view') {
      if ($account->hasPermission('view any service_request')) {
        return AccessResult::allowed()->cachePerPermissions();
      }

      if ($account->hasPermission('view own service_request')) {
        $userCdaId = $this->organizationContext->getUserCdaId($account);
        $entityCdaId = $entity->getCdaId();

        return AccessResult::allowedIf($userCdaId !== NULL && $entityCdaId === $userCdaId)
          ->cachePerUser()
          ->cachePerPermissions()
          ->addCacheableDependency($entity);
      }

      return AccessResult::forbidden()->cachePerPermissions();
    }

    if (in_array($operation, ['update', 'delete'], TRUE)) {
      return AccessResult::allowedIfHasPermission($account, 'administer rtm settings');
    }

    return AccessResult::forbidden()->cachePerPermissions();
  }

}
