<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\ServiceRateInterface;
use Drupal\taxonomy\TermInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a listing of Service Rate entities.
 */
final class ServiceRateListBuilder extends EntityListBuilder {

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
   * @return array<string, mixed>
   *   Table header cells.
   */
  public function buildHeader(): array {
    $header['request_type'] = $this->t('Servicio');
    $header['vehicle_type'] = $this->t('Tipo de vehículo');
    $header['amount'] = $this->t('Valor (COP)');
    $header['valid_from'] = $this->t('Vigente desde');
    $header['valid_to'] = $this->t('Vigente hasta');
    $header['source_file'] = $this->t('Origen');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof ServiceRateInterface);
    $termId = $entity->getVehicleTypeId();
    $term = $termId !== NULL ? $this->entityTypeManager->getStorage('taxonomy_term')->load($termId) : NULL;

    $row['request_type'] = strtoupper($entity->getRequestType());
    $row['vehicle_type'] = $term instanceof TermInterface ? $term->label() : '-';
    $row['amount'] = '$' . number_format((float) $entity->getAmount(), 0, ',', '.');
    $row['valid_from'] = $entity->getValidFrom();
    $row['valid_to'] = $entity->getValidTo() ?? $this->t('Sin fin');
    $row['source_file'] = $entity->getSourceFile() ?: '-';
    return $row + parent::buildRow($entity);
  }

}
