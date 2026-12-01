<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a CDA-scoped listing of payment entities.
 */
final class PaymentListBuilder extends EntityListBuilder {

  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    $entityTypeManager = $container->get('entity_type.manager');
    return new static(
      $entity_type,
      $entityTypeManager->getStorage($entity_type->id()),
      $entityTypeManager,
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int|string>
   *   Entity IDs scoped to the current user's CDA when applicable.
   */
  protected function getEntityIds(): array {
    $query = $this->getStorage()->getQuery()
      ->accessCheck(TRUE)
      ->addTag('payment_access')
      ->sort('id', 'DESC');

    if ($this->limit) {
      $query->pager($this->limit);
    }

    return $query->execute();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table header cells.
   */
  public function buildHeader(): array {
    $header['payment_number'] = $this->t('N° Pago');
    $header['cda'] = $this->t('Organización CDA');
    $header['channel'] = $this->t('Canal');
    $header['total_amount'] = $this->t('Valor total (COP)');
    $header['status'] = $this->t('Estado');
    $header['paid_at'] = $this->t('Fecha aprobación');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof PaymentInterface);
    $cdaId = $entity->getCdaId();
    $cda = $cdaId !== NULL ? $this->entityTypeManager->getStorage('rtm_cda')->load($cdaId) : NULL;

    $row['payment_number'] = $entity->toLink($entity->getPaymentNumber() ?: '#' . $entity->id());
    $row['cda'] = $cda !== NULL ? $cda->label() : '-';
    $row['channel'] = PaymentInterface::CHANNELS[$entity->getChannel()] ?? $entity->getChannel();
    $row['total_amount'] = '$' . number_format((float) $entity->getTotalAmount(), 0, ',', '.');
    $row['status'] = PaymentInterface::STATUS_LABELS[$entity->getStatus()] ?? $entity->getStatus();
    $row['paid_at'] = $entity->getPaidAt() ?? '-';
    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Render array for the payment listing.
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#cache']['contexts'][] = 'user';
    $build['table']['#cache']['contexts'][] = 'user.permissions';
    return $build;
  }

}
