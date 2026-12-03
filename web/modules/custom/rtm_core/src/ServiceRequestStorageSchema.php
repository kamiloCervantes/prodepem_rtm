<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\ContentEntityTypeInterface;
use Drupal\Core\Entity\Sql\SqlContentEntityStorageSchema;

/**
 * Defines database unique index on service_request.request_number.
 */
final class ServiceRequestStorageSchema extends SqlContentEntityStorageSchema {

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
        'service_request__request_number' => ['request_number'],
      ];
      $schema[$baseTable]['indexes'] += [
        'service_request__status' => ['status'],
        'service_request__cda_id' => ['cda_id'],
        'service_request__created' => ['created'],
        'service_request__vehicle_plate' => ['vehicle_plate'],
        'service_request__cda_status_created' => ['cda_id', 'status', 'created'],
      ];
    }

    return $schema;
  }

}
