<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a scoped listing of service_request entities.
 */
final class ServiceRequestListBuilder extends EntityListBuilder {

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
      ->addTag('service_request_access')
      ->sort('created', 'DESC')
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
    $header['request_number'] = $this->t('N° Solicitud');
    $header['type'] = $this->t('Servicio');
    $header['plate'] = $this->t('Placa');
    $header['holder'] = $this->t('Titular');
    $header['payment_mode'] = $this->t('Modo de pago');
    $header['amount'] = $this->t('Valor (COP)');
    $header['status'] = $this->t('Estado');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof ServiceRequestInterface);
    $typeEntity = $this->entityTypeManager->getStorage('service_request_type')->load($entity->bundle());
    $modeEntity = $this->entityTypeManager->getStorage('payment_mode')->load($entity->getPaymentModeId());

    $row['request_number'] = $entity->toLink($entity->getRequestNumber() ?: '#' . $entity->id());
    $row['type'] = $typeEntity !== NULL ? $typeEntity->label() : strtoupper($entity->bundle());
    $row['plate'] = $entity->getVehiclePlate();
    $row['holder'] = $entity->getHolderName();
    $row['payment_mode'] = $modeEntity !== NULL ? $modeEntity->label() : $entity->getPaymentModeId();
    $row['amount'] = '$' . number_format((float) $entity->getAmount(), 0, ',', '.');
    $row['status'] = ServiceRequestInterface::STATUS_LABELS[$entity->getStatus()] ?? $entity->getStatus();
    return $row + parent::buildRow($entity);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Render array for the service request listing.
   */
  public function render(): array {
    $build = parent::render();
    $build['table']['#cache']['contexts'][] = 'user';
    $build['table']['#cache']['contexts'][] = 'user.permissions';
    return $build;
  }

}
