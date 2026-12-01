<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\rtm_core\Entity\SoatRateInterface;

/**
 * Provides a listing of SOAT Rate entities.
 */
final class SoatRateListBuilder extends EntityListBuilder {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table header cells.
   */
  public function buildHeader(): array {
    $header['code'] = $this->t('Código');
    $header['category'] = $this->t('Categoría');
    $header['service_type'] = $this->t('Servicio');
    $header['total'] = $this->t('Total (COP)');
    $header['valid_from'] = $this->t('Vigente desde');
    $header['valid_to'] = $this->t('Vigente hasta');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof SoatRateInterface);
    $row['code'] = $entity->getCode();
    $row['category'] = SoatRateInterface::CATEGORIES[$entity->getCategory()] ?? $entity->getCategory();
    $row['service_type'] = SoatRateInterface::SERVICE_TYPES[$entity->getServiceType()] ?? $entity->getServiceType();
    $row['total'] = '$' . number_format((float) $entity->getTotal(), 0, ',', '.');
    $row['valid_from'] = $entity->getValidFrom();
    $row['valid_to'] = $entity->getValidTo() ?? $this->t('Sin fin');
    return $row + parent::buildRow($entity);
  }

}
