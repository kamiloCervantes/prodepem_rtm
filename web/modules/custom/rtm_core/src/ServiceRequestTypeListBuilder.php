<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\rtm_core\Entity\ServiceRequestTypeInterface;

/**
 * Provides a listing of Service Request Type entities.
 */
final class ServiceRequestTypeListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table header cells.
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Tipo de solicitud');
    $header['id'] = $this->t('Nombre máquina');
    $header['rate_calculator'] = $this->t('Calculador de tarifa');
    $header['allowed_payment_modes'] = $this->t('Modos de pago permitidos');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof ServiceRequestTypeInterface);
    $row['label'] = $entity->label();
    $row['id'] = $entity->id();
    $row['rate_calculator'] = $entity->getRateCalculator() ?: '-';
    $modes = $entity->getAllowedPaymentModes();
    $row['allowed_payment_modes'] = $modes !== [] ? implode(', ', $modes) : '-';
    return $row + parent::buildRow($entity);
  }

}
