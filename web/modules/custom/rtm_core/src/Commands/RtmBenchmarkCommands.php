<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Commands;

use Drupal\Core\Database\Connection;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\RtmCda;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for seeding and benchmarking 100k service_request rows.
 */
final class RtmBenchmarkCommands extends DrushCommands {

  public function __construct(
    private readonly Connection $database,
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * Seeds synthetic service_request rows in batches for performance testing.
   */
  #[CLI\Command(name: 'rtm-core:seed-requests', aliases: ['rtm-seed'])]
  #[CLI\Argument(name: 'count', description: 'Cantidad de solicitudes de prueba a insertar (por defecto 100000).')]
  #[CLI\Usage(name: 'drush rtm-core:seed-requests 100000', description: 'Inserta solicitudes sintéticas para pruebas de rendimiento.')]
  public function seedRequests(int $count = 100000): int {
    $cdaStorage = $this->entityTypeManager->getStorage('rtm_cda');
    $cdas = $cdaStorage->loadMultiple();
    if ($cdas === []) {
      $cda = RtmCda::create([
        'name' => 'CDA Benchmark',
        'nit' => '900999000',
        'city' => 'Bogotá',
        'max_users' => 10,
        'credit_enabled' => TRUE,
        'credit_limit' => '1000000.00',
        'status' => TRUE,
      ]);
      $cda->save();
      $cdaIds = [(int) $cda->id()];
    }
    else {
      $cdaIds = array_map(static fn($e): int => (int) $e->id(), $cdas);
    }

    $statuses = [
      ServiceRequestInterface::STATUS_POR_PAGAR,
      ServiceRequestInterface::STATUS_PAGADA,
      ServiceRequestInterface::STATUS_VENCIDA,
      ServiceRequestInterface::STATUS_FINALIZADA,
    ];

    $now = time();
    $batchSize = 1000;
    $prefix = 'BENCH-' . date('YmdHis') . '-';
    $inserted = 0;

    for ($offset = 0; $offset < $count; $offset += $batchSize) {
      $limit = min($batchSize, $count - $offset);
      $baseInsert = $this->database->insert('service_request')->fields([
        'type',
        'uuid',
        'request_number',
        'uid',
        'cda_id',
        'payment_mode',
        'status',
        'amount',
        'paid_amount',
        'rate_source',
        'rate_reference',
        'vehicle_plate',
        'holder_name',
        'doc_type',
        'doc_number',
        'created',
        'changed',
        'revision_default',
      ]);

      for ($i = 0; $i < $limit; $i++) {
        $seq = $offset + $i + 1;
        $status = $statuses[$seq % count($statuses)];
        $cdaId = $cdaIds[$seq % count($cdaIds)];
        $paid = in_array($status, [ServiceRequestInterface::STATUS_PAGADA, ServiceRequestInterface::STATUS_FINALIZADA], TRUE)
          ? '150000.00'
          : '0.00';

        $baseInsert->values([
          'type' => 'rtm',
          'uuid' => sprintf('bench-%s-%07d', date('His'), $seq),
          'request_number' => $prefix . str_pad((string) $seq, 6, '0', STR_PAD_LEFT),
          'uid' => 1,
          'cda_id' => $cdaId,
          'payment_mode' => 'pago_7_dias',
          'status' => $status,
          'amount' => '150000.00',
          'paid_amount' => $paid,
          'rate_source' => 'vehicle_type_table',
          'rate_reference' => 'BENCH',
          'vehicle_plate' => sprintf('BNC%03d', $seq % 1000),
          'holder_name' => 'Benchmark Usuario',
          'doc_type' => 'CC',
          'doc_number' => (string) (10000000 + $seq),
          'created' => $now - ($seq % 864000),
          'changed' => $now,
          'revision_default' => 1,
        ]);
      }

      $baseInsert->execute();
      $inserted += $limit;
    }

    $this->logger()?->success(dt('Insertadas @count solicitudes sintéticas en service_request.', ['@count' => $inserted]));
    return self::EXIT_SUCCESS;
  }

  /**
   * Benchmarks indexed listing queries on service_request.
   */
  #[CLI\Command(name: 'rtm-core:benchmark-queries', aliases: ['rtm-bench'])]
  #[CLI\Usage(name: 'drush rtm-core:benchmark-queries', description: 'Mide el tiempo de respuesta de consultas filtradas sobre service_request.')]
  public function benchmarkQueries(): int {
    $total = (int) $this->database->select('service_request', 'sr')->countQuery()->execute()->fetchField();

    $start = microtime(TRUE);
    $this->database->select('service_request', 'sr')
      ->fields('sr', ['id', 'request_number', 'status', 'vehicle_plate', 'amount', 'created'])
      ->condition('status', ServiceRequestInterface::STATUS_POR_PAGAR)
      ->orderBy('created', 'DESC')
      ->range(0, 50)
      ->execute()
      ->fetchAll();
    $elapsedMs = round((microtime(TRUE) - $start) * 1000, 2);

    $this->output()->writeln(sprintf(
      'Total filas: %d | Consulta filtrada (50 filas por status + ORDER BY created DESC): %.2f ms',
      $total,
      $elapsedMs,
    ));

    return self::EXIT_SUCCESS;
  }

}
