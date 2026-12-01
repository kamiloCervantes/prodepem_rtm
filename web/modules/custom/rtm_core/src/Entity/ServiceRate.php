<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\ContentEntityDeleteForm;
use Drupal\Core\Entity\ContentEntityForm;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\ServiceRateListBuilder;
use Drupal\rtm_core\ServiceRateStorageSchema;

/**
 * Defines the Service Rate content entity.
 */
#[ContentEntityType(
  id: 'service_rate',
  label: new TranslatableMarkup('Tarifa de servicio'),
  label_collection: new TranslatableMarkup('Tarifario por tipo de vehículo'),
  label_singular: new TranslatableMarkup('tarifa de servicio'),
  label_plural: new TranslatableMarkup('tarifas de servicio'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
  handlers: [
    'storage_schema' => ServiceRateStorageSchema::class,
    'list_builder' => ServiceRateListBuilder::class,
    'form' => [
      'default' => ContentEntityForm::class,
      'add' => ContentEntityForm::class,
      'edit' => ContentEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/rtm/tarifas',
    'add-form' => '/admin/config/rtm/tarifas/add',
    'edit-form' => '/admin/config/rtm/tarifas/{service_rate}/edit',
    'delete-form' => '/admin/config/rtm/tarifas/{service_rate}/delete',
  ],
  admin_permission: 'administer service rates',
  base_table: 'service_rate',
)]
final class ServiceRate extends ContentEntityBase implements ServiceRateInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public function getRequestType(): string {
    return (string) ($this->get('request_type')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getVehicleTypeId(): ?int {
    $targetId = $this->get('vehicle_type')->target_id;
    return is_numeric($targetId) ? (int) $targetId : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getAmount(): string {
    return (string) ($this->get('amount')->value ?? '0.00');
  }

  /**
   * {@inheritdoc}
   */
  public function getValidFrom(): string {
    return (string) ($this->get('valid_from')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getValidTo(): ?string {
    $value = $this->get('valid_to')->value;
    return is_string($value) && $value !== '' ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getSourceFile(): string {
    return (string) ($this->get('source_file')->value ?? '');
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   *   The base field definitions.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['request_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Tipo de solicitud'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', [
        'rtm' => 'RTM',
        'soat' => 'SOAT',
      ])
      ->setDefaultValue('rtm')
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['vehicle_type'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Tipo de vehículo'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'taxonomy_term')
      ->setSetting('handler', 'default:taxonomy_term')
      ->setSetting('handler_settings', [
        'target_bundles' => ['vehicle_type' => 'vehicle_type'],
      ])
      ->setDisplayOptions('form', [
        'type' => 'options_select',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Valor (COP)'))
      ->setRequired(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 2,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['valid_from'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Vigente desde'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 3,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['valid_to'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Vigente hasta'))
      ->setRequired(FALSE)
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', [
        'type' => 'datetime_default',
        'weight' => 4,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['source_file'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Archivo origen'))
      ->setRequired(FALSE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 5,
      ])
      ->setDisplayConfigurable('form', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Fecha de creación'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Última modificación'));

    return $fields;
  }

}
