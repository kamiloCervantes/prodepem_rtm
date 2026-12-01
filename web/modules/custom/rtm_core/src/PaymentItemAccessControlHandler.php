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
use Drupal\rtm_core\Entity\PaymentItemInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Access control handler for payment_item bridge entities.
 *
 * View access mirrors parent payment; update and delete are disallowed to
 * enforce no partial payments and immutability of applied amounts.
 */
final class PaymentItemAccessControlHandler extends EntityAccessControlHandler implements EntityHandlerInterface {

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
    assert($entity instanceof PaymentItemInterface);

    if ($operation === 'view') {
      $paymentId = $entity->getPaymentId();
      if ($paymentId === NULL) {
        return AccessResult::forbidden();
      }
      $payment = $this->entityTypeManager->getStorage('payment')->load($paymentId);
      if ($payment === NULL) {
        return AccessResult::forbidden();
      }
      return $payment->access('view', $account, TRUE);
    }

    return AccessResult::forbidden('Las líneas de pago no son editables ni eliminables.')
      ->addCacheableDependency($entity);
  }

}
