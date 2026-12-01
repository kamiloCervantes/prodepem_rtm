<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Defines custom unique database constraints for Service Rate entities.
 */
final class ServiceRateStorageSchema extends SqlContentEntityStorageSchema {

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
        'service_rate__unique_vigencia' => ['request_type', 'vehicle_type', 'valid_from'],
      ];
    }

    return $schema;
  }

}
