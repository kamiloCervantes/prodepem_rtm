<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Commands;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\taxonomy\TermInterface;
use Drush\Attributes as CLI;
use Drush\Commands\DrushCommands;

/**
 * Drush commands for RTM CDA organizations.
 */
final class RtmCdaCommands extends DrushCommands {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct();
  }

  /**
   * Synchronizes CDA organizations from the legacy 'cdas' taxonomy vocabulary.
   */
  #[CLI\Command(name: 'rtm-core:sync-cdas-from-taxonomy', aliases: ['rtm-sync-cdas'])]
  #[CLI\Usage(name: 'drush rtm-core:sync-cdas-from-taxonomy', description: 'Crea organizaciones rtm_cda a partir de los términos existentes en la taxonomía cdas sin modificar la taxonomía.')]
  public function syncCdasFromTaxonomy(): int {
    $termStorage = $this->entityTypeManager->getStorage('taxonomy_term');
    $cdaStorage = $this->entityTypeManager->getStorage('rtm_cda');

    $tids = $termStorage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', 'cdas')
      ->execute();

    if ($tids === []) {
      $this->logger()?->notice('No se encontraron términos en el vocabulario "cdas".');
      return self::EXIT_SUCCESS;
    }

    $created = 0;
    $skipped = 0;
    $terms = $termStorage->loadMultiple($tids);

    foreach ($terms as $term) {
      $name = trim($term->label());
      if ($name === '') {
        continue;
      }

      $existing = $cdaStorage->loadByProperties(['name' => $name]);
      if ($existing !== []) {
        $skipped++;
        continue;
      }

      $city = '';
      if ($term->hasField('field_ciudad') && !$term->get('field_ciudad')->isEmpty()) {
        $cityField = $term->get('field_ciudad');
        $cityEntity = $cityField->entity ?? NULL;
        $city = $cityEntity instanceof TermInterface
          ? $cityEntity->label()
          : (string) ($cityField->value ?? '');
      }

      $nit = '';
      if ($term->hasField('field_nit') && !$term->get('field_nit')->isEmpty()) {
        $nit = trim((string) $term->get('field_nit')->value);
      }
      if ($nit === '') {
        $nit = 'LEGACY-' . $term->id();
      }

      $cda = $cdaStorage->create([
        'name' => $name,
        'nit' => $nit,
        'city' => $city,
        'max_users' => 10,
        'credit_enabled' => TRUE,
        'credit_limit' => '1000000.00',
        'status' => TRUE,
      ]);
      $cda->save();
      $created++;
    }

    $this->logger()?->success(dt('Sincronización finalizada: @created creadas, @skipped ya existentes.', [
      '@created' => $created,
      '@skipped' => $skipped,
    ]));

    return self::EXIT_SUCCESS;
  }

}
