<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Entity\RevisionableContentEntityBase;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Field\BalanceFieldItemList;
use Drupal\rtm_core\ServiceRequestAccessControlHandler;
use Drupal\rtm_core\ServiceRequestListBuilder;
use Drupal\rtm_core\ServiceRequestStorageSchema;
use Drupal\rtm_core\ServiceRequestViewsData;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the revisionable Service Request content entity.
 */
#[ContentEntityType(
  id: 'service_request',
  label: new TranslatableMarkup('Solicitud de servicio'),
  label_collection: new TranslatableMarkup('Solicitudes de servicio'),
  label_singular: new TranslatableMarkup('solicitud de servicio'),
  label_plural: new TranslatableMarkup('solicitudes de servicio'),
  entity_keys: [
    'id' => 'id',
    'revision' => 'vid',
    'bundle' => 'type',
    'label' => 'request_number',
    'uuid' => 'uuid',
    'owner' => 'uid',
  ],
  handlers: [
    'storage_schema' => ServiceRequestStorageSchema::class,
    'access' => ServiceRequestAccessControlHandler::class,
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => ServiceRequestListBuilder::class,
    'views_data' => ServiceRequestViewsData::class,
    'form' => [
      'delete' => ContentEntityDeleteForm::class,
    ],
  ],
  links: [
    'canonical' => '/solicitudes/{service_request}',
    'collection' => '/solicitudes',
    'delete-form' => '/solicitudes/{service_request}/delete',
  ],
  admin_permission: 'administer rtm settings',
  bundle_entity_type: 'service_request_type',
  base_table: 'service_request',
  revision_table: 'service_request_revision',
  list_cache_contexts: [
    'user',
    'user.permissions',
  ],
  show_revision_ui: TRUE,
  revision_metadata_keys: [
    'revision_user' => 'revision_uid',
    'revision_created' => 'revision_timestamp',
    'revision_log_message' => 'revision_log',
  ],
)]
final class ServiceRequest extends RevisionableContentEntityBase implements ServiceRequestInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public function getRequestNumber(): string {
    return (string) ($this->get('request_number')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getCdaId(): ?int {
    $targetId = $this->get('cda_id')->target_id;
    return is_numeric($targetId) ? (int) $targetId : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getPaymentModeId(): string {
    return (string) ($this->get('payment_mode')->target_id ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getStatus(): string {
    return (string) ($this->get('status')->value ?? self::STATUS_PENDIENTE_PAGO);
  }

  /**
   * {@inheritdoc}
   */
  public function setStatus(string $status): ServiceRequestInterface {
    $this->set('status', $status);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getAmount(): string {
    return number_format((float) ($this->get('amount')->value ?? '0.00'), 2, '.', '');
  }

  /**
   * {@inheritdoc}
   */
  public function getPaidAmount(): string {
    return number_format((float) ($this->get('paid_amount')->value ?? '0.00'), 2, '.', '');
  }

  /**
   * {@inheritdoc}
   */
  public function getBalance(): string {
    return number_format((float) ($this->get('balance')->value ?? '0.00'), 2, '.', '');
  }

  /**
   * {@inheritdoc}
   */
  public function getRateSource(): string {
    return (string) ($this->get('rate_source')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getRateReference(): string {
    return (string) ($this->get('rate_reference')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getRateDetails(): array {
    $raw = (string) ($this->get('rate_details')->value ?? '');
    if ($raw === '') {
      return [];
    }
    $decoded = json_decode($raw, TRUE);
    return is_array($decoded) ? $decoded : [];
  }

  /**
   * {@inheritdoc}
   */
  public function getDueDate(): ?string {
    $value = $this->get('due_date')->value;
    return is_string($value) && $value !== '' ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getVehiclePlate(): string {
    return strtoupper(trim((string) ($this->get('vehicle_plate')->value ?? '')));
  }

  /**
   * {@inheritdoc}
   */
  public function getVehicleClassId(): ?int {
    $targetId = $this->get('vehicle_class')->target_id;
    return is_numeric($targetId) ? (int) $targetId : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getHolderName(): string {
    return (string) ($this->get('holder_name')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getHolderEmail(): string {
    return (string) ($this->get('holder_email')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getHolderPhone(): string {
    return (string) ($this->get('holder_phone')->value ?? '');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   *   The base field definitions.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);
    $fields += self::ownerBaseFieldDefinitions($entity_type);

    $fields['request_number'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Número de solicitud'))
      ->setRequired(TRUE)
      ->setReadOnly(TRUE)
      ->setSetting('max_length', 20);

    if ($fields['uid'] instanceof BaseFieldDefinition) {
      $fields['uid']
        ->setLabel(new TranslatableMarkup('Creado por'))
        ->setRequired(TRUE);
    }

    $fields['cda_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Organización CDA'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'rtm_cda');

    $fields['payment_mode'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Modo de pago'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'payment_mode');

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Estado'))
      ->setRequired(TRUE)
      ->setRevisionable(TRUE)
      ->setSetting('allowed_values', self::STATUS_LABELS)
      ->setDefaultValue(self::STATUS_PENDIENTE_PAGO);

    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Valor congelado (COP)'))
      ->setRequired(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);

    $fields['paid_amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Valor pagado (COP)'))
      ->setRequired(TRUE)
      ->setDefaultValue('0.00')
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);

    $fields['balance'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Saldo pendiente (COP)'))
      ->setComputed(TRUE)
      ->setClass(BalanceFieldItemList::class)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);

    $fields['rate_source'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Calculador de tarifa'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 64);

    $fields['rate_reference'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Referencia de tarifa'))
      ->setRequired(FALSE)
      ->setSetting('max_length', 64);

    $fields['rate_details'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Detalle de tarifa (JSON)'))
      ->setRequired(FALSE);

    $fields['due_date'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Fecha límite de pago'))
      ->setRequired(FALSE)
      ->setSetting('datetime_type', 'date');

    $fields['vehicle_plate'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Placa'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 6);

    $fields['vehicle_class'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Tipo de vehículo'))
      ->setRequired(FALSE)
      ->setSetting('target_type', 'taxonomy_term')
      ->setSetting('handler', 'default:taxonomy_term')
      ->setSetting('handler_settings', [
        'target_bundles' => ['vehicle_type' => 'vehicle_type'],
      ]);

    $fields['holder_doc_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Tipo de documento'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::DOC_TYPES)
      ->setDefaultValue('CC');

    $fields['holder_doc_number'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Número de documento'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 32);

    $fields['holder_name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Nombre completo / Razón social'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255);

    $fields['holder_email'] = BaseFieldDefinition::create('email')
      ->setLabel(new TranslatableMarkup('Correo electrónico del titular'))
      ->setRequired(TRUE);

    $fields['holder_phone'] = BaseFieldDefinition::create('telephone')
      ->setLabel(new TranslatableMarkup('Teléfono del titular'))
      ->setRequired(TRUE);

    $fields['notes'] = BaseFieldDefinition::create('text_long')
      ->setLabel(new TranslatableMarkup('Observaciones'))
      ->setRequired(FALSE)
      ->setRevisionable(TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Fecha de creación'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Última modificación'))
      ->setRevisionable(TRUE);

    return $fields;
  }

}
