<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Defines unique composite database key on (payment_id, service_request_id).
 */
final class PaymentItemStorageSchema extends SqlContentEntityStorageSchema {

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
        'payment_item__unique_pair' => ['payment_id', 'service_request_id'],
      ];
    }

    return $schema;
  }

}
