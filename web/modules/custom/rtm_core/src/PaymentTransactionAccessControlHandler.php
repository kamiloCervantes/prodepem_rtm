<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Access\AccessResult;
use Drupal\Core\Access\AccessResultInterface;
use Drupal\Core\Entity\EntityAccessControlHandler;
use Drupal\Core\Entity\EntityHandlerInterface;
use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\AccountInterface;
use Drupal\rtm_core\Entity\PaymentTransactionInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Read-only access control handler for payment_transaction audit logs.
 */
final class PaymentTransactionAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

  public function __construct(
    EntityTypeInterface $entity_type,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($entity_type);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  protected function checkAccess(EntityInterface $entity, $operation, AccountInterface $account): AccessResultInterface {
    assert($entity instanceof PaymentTransactionInterface);

    if ($operation === 'view') {
      if ($account->hasPermission('view any payment') || $account->hasPermission('administer rtm settings')) {
        return AccessResult::allowed()->cachePerPermissions();
      }
      $paymentId = $entity->getPaymentId();
      if ($paymentId !== NULL) {
        $payment = $this->entityTypeManager->getStorage('payment')->load($paymentId);
        if ($payment !== NULL) {
          return $payment->access('view', $account, TRUE);
        }
      }
    }

    return AccessResult::forbidden()->cachePerPermissions();
  }

}
