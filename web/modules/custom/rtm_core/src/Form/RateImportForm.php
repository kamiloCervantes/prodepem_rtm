<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Batch\BatchBuilder;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\File\FileSystemInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Url;
use Drupal\file\FileInterface;
use Drupal\rtm_core\Service\RateImporterService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Multi-step Excel rate importer form with validation preview and batch save.
 */
final class RateImportForm extends FormBase {

  public function __construct(
    protected RateImporterService $rateImporter,
    protected FileSystemInterface $fileSystem,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.rate_importer'),
      $container->get('file_system'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_core_rate_import_form';
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form render array.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $preview = $form_state->get('preview_result');
    $targetType = (string) ($form_state->get('target_type') ?? 'service_rate');

    $form['templates'] = [
      '#type' => 'details',
      '#title' => $this->t('Plantillas Excel descargables'),
      '#open' => TRUE,
      'service_rate_link' => [
        '#type' => 'link',
        '#title' => $this->t('Descargar plantilla de tarifas por vehículo (service_rate.xlsx)'),
        '#url' => Url::fromRoute('rtm_core.rate_template', ['tipo' => 'service_rate']),
        '#attributes' => ['class' => ['button', 'button--small']],
      ],
      'soat_rate_link' => [
        '#type' => 'link',
        '#title' => $this->t('Descargar plantilla de tarifario SOAT (soat_rate.xlsx)'),
        '#url' => Url::fromRoute('rtm_core.rate_template', ['tipo' => 'soat_rate']),
        '#attributes' => ['class' => ['button', 'button--small']],
      ],
    ];

    if (is_array($preview)) {
      $summary = $preview['summary'] ?? [];
      $rows = $preview['rows'] ?? [];
      $form['preview_summary'] = [
        '#markup' => '<div class="messages messages--status">' . $this->t('Vista previa lista: @create nuevas, @update cambios, @unchanged sin cambios.', [
          '@create' => (int) ($summary['create'] ?? 0),
          '@update' => (int) ($summary['update'] ?? 0),
          '@unchanged' => (int) ($summary['unchanged'] ?? 0),
        ]) . '</div>',
      ];

      $tableRows = [];
      foreach (array_slice($rows, 0, 50) as $row) {
        $label = $targetType === 'soat_rate'
          ? sprintf('%s (%s / %s)', $row['code'], $row['category'], $row['service_type'])
          : sprintf('%s (%s)', $row['vehicle_code'], $row['request_type']);
        $amount = $targetType === 'soat_rate' ? $row['total'] : $row['amount'];
        $tableRows[] = [
          $row['line'],
          $row['action'],
          $label,
          '$' . number_format((float) $amount, 0, ',', '.'),
          $row['valid_from'],
          $row['valid_to'] ?? '-',
        ];
      }

      $form['preview_table'] = [
        '#type' => 'table',
        '#header' => [
          $this->t('Fila'),
          $this->t('Acción'),
          $this->t('Referencia'),
          $this->t('Valor (COP)'),
          $this->t('Vigente desde'),
          $this->t('Vigente hasta'),
        ],
        '#rows' => $tableRows,
      ];

      $form['actions'] = ['#type' => 'actions'];
      $form['actions']['confirm'] = [
        '#type' => 'submit',
        '#value' => $this->t('Confirmar importación'),
        '#button_type' => 'primary',
      ];
      $form['actions']['cancel'] = [
        '#type' => 'submit',
        '#value' => $this->t('Cancelar'),
        '#submit' => ['::cancelPreview'],
        '#limit_validation_errors' => [],
      ];

      return $form;
    }

    $form['target_type'] = [
      '#type' => 'radios',
      '#title' => $this->t('Tipo de tarifario a importar'),
      '#options' => [
        'service_rate' => $this->t('Tarifas por tipo de vehículo (RTM / SOAT simple)'),
        'soat_rate' => $this->t('Tarifario SOAT por rangos oficiales/simulados'),
      ],
      '#default_value' => 'service_rate',
      '#required' => TRUE,
    ];

    $form['default_valid_from'] = [
      '#type' => 'date',
      '#title' => $this->t('Fecha de vigencia por defecto (si la columna viene vacía)'),
      '#default_value' => date('Y-m-d'),
    ];

    $form['excel_file'] = [
      '#type' => 'file',
      '#title' => $this->t('Archivo Excel (.xlsx) o CSV'),
      '#description' => $this->t('Formatos permitidos: .xlsx, .csv'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['preview'] = [
      '#type' => 'submit',
      '#value' => $this->t('Validar y previsualizar'),
      '#button_type' => 'primary',
    ];

    return $form;
  }

  /**
   * Cancels the preview step and resets form state.
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function cancelPreview(array &$form, FormStateInterface $form_state): void {
    $form_state->set('preview_result', NULL);
    $form_state->set('uploaded_name', NULL);
    $form_state->setRebuild(TRUE);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    if ($form_state->get('preview_result') !== NULL) {
      return;
    }

    $validators = ['FileExtension' => ['extensions' => 'xlsx csv']];
    $file = file_save_upload('excel_file', $validators, 'temporary://', 0);
    if (!$file instanceof FileInterface) {
      $form_state->setErrorByName('excel_file', $this->t('Debes subir un archivo .xlsx o .csv válido.'));
      return;
    }

    $realPath = $this->fileSystem->realpath($file->getFileUri());
    if ($realPath === FALSE) {
      $form_state->setErrorByName('excel_file', $this->t('No se pudo leer el archivo subido.'));
      return;
    }

    $targetType = (string) $form_state->getValue('target_type');
    $defaultDate = (string) $form_state->getValue('default_valid_from', '');
    $preview = $targetType === 'soat_rate'
      ? $this->rateImporter->previewSoatRates($realPath, $defaultDate ?: NULL)
      : $this->rateImporter->previewServiceRates($realPath, $defaultDate ?: NULL);

    if ($preview['errors'] !== []) {
      foreach (array_slice($preview['errors'], 0, 15) as $error) {
        $form_state->setErrorByName('excel_file', $error);
      }
      return;
    }

    $form_state->set('parsed_preview', $preview);
    $form_state->set('target_type', $targetType);
    $form_state->set('uploaded_name', $file->getFilename());
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $confirmedPreview = $form_state->get('preview_result');
    if (!is_array($confirmedPreview)) {
      $form_state->set('preview_result', $form_state->get('parsed_preview'));
      $form_state->set('parsed_preview', NULL);
      $form_state->setRebuild(TRUE);
      return;
    }

    $targetType = (string) $form_state->get('target_type');
    $sourceFile = (string) $form_state->get('uploaded_name');
    $rows = $confirmedPreview['rows'] ?? [];
    $chunks = array_chunk($rows, 25);

    $batchBuilder = (new BatchBuilder())
      ->setTitle($this->t('Importando tarifario RTM/SOAT...'))
      ->setFinishCallback([self::class, 'finishBatch']);

    foreach ($chunks as $chunk) {
      $batchBuilder->addOperation([self::class, 'processBatchChunk'], [
        $targetType,
        $chunk,
        $sourceFile,
      ]);
    }

    batch_set($batchBuilder->toArray());
    $form_state->setRedirect($targetType === 'soat_rate' ? 'entity.soat_rate.collection' : 'entity.service_rate.collection');
  }

  /**
   * Processes one batch chunk of validated rate rows.
   *
   * @phpstan-param array<int, array<string, mixed>> $chunk
   * @phpstan-param array<string, mixed>|\ArrayAccess<string, mixed> $context
   */
  public static function processBatchChunk(string $targetType, array $chunk, string $sourceFile, array|\ArrayAccess &$context): void {
    /** @var \Drupal\rtm_core\Service\RateImporterService $importer */
    $importer = \Drupal::service('rtm_core.rate_importer');
    $count = $targetType === 'soat_rate'
      ? $importer->importSoatRateRows($chunk, $sourceFile)
      : $importer->importServiceRateRows($chunk, $sourceFile);

    $context['results']['processed'] = (int) ($context['results']['processed'] ?? 0) + $count;
  }

  /**
   * Batch completion callback.
   *
   * @phpstan-param array<string, mixed> $results
   * @phpstan-param array<int, mixed> $operations
   */
  public static function finishBatch(bool $success, array $results, array $operations): void {
    if ($success) {
      \Drupal::messenger()->addStatus(t('Importación completada: @count tarifa(s) creadas o actualizadas.', [
        '@count' => (int) ($results['processed'] ?? 0),
      ]));
    }
    else {
      \Drupal::messenger()->addError(t('La importación del tarifario finalizó con errores.'));
    }
  }

}
