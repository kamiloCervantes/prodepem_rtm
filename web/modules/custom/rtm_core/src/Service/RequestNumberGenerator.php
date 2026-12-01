<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Database\Connection;
use Drupal\Core\Lock\LockBackendInterface;

/**
 * Generates concurrency-safe sequential numbers for service requests.
 */
final class RequestNumberGenerator {

  public function __construct(
    private readonly Connection $database,
    private readonly LockBackendInterface $lock,
  ) {}

  /**
   * Generates the next request number formatted as PREFIX-YYYY-NNNNNN.
   */
  public function generate(string $bundle, ?\DateTimeInterface $date = NULL): string {
    $now = $date ?? new \DateTimeImmutable('now');
    $year = $now->format('Y');
    $prefix = strtoupper(trim($bundle)) . '-' . $year;
    $lockName = 'rtm_core_seq_' . $prefix;

    $acquired = $this->lock->acquire($lockName, 10.0);
    if (!$acquired && !$this->lock->wait($lockName, 10)) {
      throw new \RuntimeException('No se pudo obtener bloqueo para generar el consecutivo de solicitud.');
    }

    try {
      $this->ensureSequenceTable();
      $transaction = $this->database->startTransaction();
      try {
        $current = $this->database->select('rtm_core_sequences', 's')
          ->fields('s', ['last_value'])
          ->condition('prefix', $prefix)
          ->execute()
          ->fetchField();

        $next = $current !== FALSE ? ((int) $current + 1) : 1;
        $this->database->merge('rtm_core_sequences')
          ->keys(['prefix' => $prefix])
          ->fields(['last_value' => $next])
          ->execute();

        return sprintf('%s-%06d', $prefix, $next);
      }
      catch (\Throwable $e) {
        $transaction->rollBack();
        throw $e;
      }
    }
    finally {
      $this->lock->release($lockName);
    }
  }

  /**
   * Ensures the internal sequence table exists (including in Kernel tests).
   */
  private function ensureSequenceTable(): void {
    $schema = $this->database->schema();
    if ($schema->tableExists('rtm_core_sequences')) {
      return;
    }

    $schema->createTable('rtm_core_sequences', [
      'description' => 'Sequential counters for RTM entities.',
      'fields' => [
        'prefix' => [
          'type' => 'varchar',
          'length' => 32,
          'not null' => TRUE,
        ],
        'last_value' => [
          'type' => 'int',
          'unsigned' => TRUE,
          'not null' => TRUE,
          'default' => 0,
        ],
      ],
      'primary key' => ['prefix'],
    ]);
  }

}
