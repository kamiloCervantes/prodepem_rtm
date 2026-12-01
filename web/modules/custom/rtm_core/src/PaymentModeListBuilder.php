<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Config\Entity\ConfigEntityListBuilder;
use Drupal\Core\Entity\EntityInterface;
use Drupal\rtm_core\Entity\PaymentModeInterface;

/**
 * Provides a listing of Payment Mode entities.
 */
final class PaymentModeListBuilder extends ConfigEntityListBuilder {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table header cells.
   */
  public function buildHeader(): array {
    $header['label'] = $this->t('Modo de pago');
    $header['id'] = $this->t('Nombre máquina');
    $header['online_charge'] = $this->t('Cobro en línea');
    $header['due_days'] = $this->t('Plazo (días)');
    $header['allows_batch'] = $this->t('Pago por bloque');
    $header['weight'] = $this->t('Peso');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof PaymentModeInterface);
    $row['label'] = $entity->label();
    $row['id'] = $entity->id();
    $row['online_charge'] = $entity->isOnlineCharge() ? $this->t('Sí') : $this->t('No');
    $row['due_days'] = $entity->getDueDays();
    $row['allows_batch'] = $entity->allowsBatch() ? $this->t('Sí') : $this->t('No');
    $row['weight'] = $entity->getWeight();
    return $row + parent::buildRow($entity);
  }

}
