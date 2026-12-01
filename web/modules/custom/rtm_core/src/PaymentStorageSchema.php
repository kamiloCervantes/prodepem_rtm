<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Defines unique database key on payment.payment_number.
 */
final class PaymentStorageSchema extends SqlContentEntityStorageSchema {

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   The entity schema array.
   */
  protected function getEntitySchema(ContentEntityTypeInterface $entity_type, $reset = FALSE): array {
    $schema = parent::getEntitySchema($entity_type, $reset);
    $baseTable = $this->storage->getBaseTable();

    if ($baseTable !== '' && isset($schema[$baseTable])) {
      $schema[$baseTable]['unique keys'] += [
        'payment__payment_number' => ['payment_number'],
      ];
    }

    return $schema;
  }

}
