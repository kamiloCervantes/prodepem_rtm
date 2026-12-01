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
use Drupal\rtm_core\SoatRateListBuilder;

/**
 * Defines the SOAT Rate content entity.
 */
#[ContentEntityType(
  id: 'soat_rate',
  label: new TranslatableMarkup('Tarifa SOAT'),
  label_collection: new TranslatableMarkup('Tarifario SOAT'),
  label_singular: new TranslatableMarkup('tarifa SOAT'),
  label_plural: new TranslatableMarkup('tarifas SOAT'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'code',
  ],
  handlers: [
    'list_builder' => SoatRateListBuilder::class,
    'form' => [
      'default' => ContentEntityForm::class,
      'add' => ContentEntityForm::class,
      'edit' => ContentEntityForm::class,
      'delete' => ContentEntityDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/rtm/tarifas-soat',
    'add-form' => '/admin/config/rtm/tarifas-soat/add',
    'edit-form' => '/admin/config/rtm/tarifas-soat/{soat_rate}/edit',
    'delete-form' => '/admin/config/rtm/tarifas-soat/{soat_rate}/delete',
  ],
  admin_permission: 'administer service rates',
  base_table: 'soat_rate',
)]
final class SoatRate extends ContentEntityBase implements SoatRateInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public function getCode(): string {
    return (string) ($this->get('code')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getCategory(): string {
    return (string) ($this->get('category')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getServiceType(): string {
    return (string) ($this->get('service_type')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getCcMin(): ?int {
    $value = $this->get('cc_min')->value;
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getCcMax(): ?int {
    $value = $this->get('cc_max')->value;
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getAgeMin(): ?int {
    $value = $this->get('age_min')->value;
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getAgeMax(): ?int {
    $value = $this->get('age_max')->value;
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getPassengersMin(): ?int {
    $value = $this->get('passengers_min')->value;
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getPassengersMax(): ?int {
    $value = $this->get('passengers_max')->value;
    return is_numeric($value) ? (int) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getTonsMin(): ?float {
    $value = $this->get('tons_min')->value;
    return is_numeric($value) ? (float) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getTonsMax(): ?float {
    $value = $this->get('tons_max')->value;
    return is_numeric($value) ? (float) $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getPremium(): string {
    return (string) ($this->get('premium')->value ?? '0.00');
  }

  /**
   * {@inheritdoc}
   */
  public function getAdresContribution(): string {
    return (string) ($this->get('adres_contribution')->value ?? '0.00');
  }

  /**
   * {@inheritdoc}
   */
  public function getRuntFee(): string {
    return (string) ($this->get('runt_fee')->value ?? '0.00');
  }

  /**
   * {@inheritdoc}
   */
  public function getTotal(): string {
    return (string) ($this->get('total')->value ?? '0.00');
  }

  /**
   * {@inheritdoc}
   */
  public function isSpecialRate(): bool {
    return (bool) $this->get('special_rate')->value;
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
   *
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   *   The base field definitions.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['code'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Código tarifa'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', ['type' => 'string_textfield', 'weight' => 0])
      ->setDisplayConfigurable('form', TRUE);

    $fields['category'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Categoría SOAT'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::CATEGORIES)
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 1])
      ->setDisplayConfigurable('form', TRUE);

    $fields['service_type'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Tipo de servicio'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::SERVICE_TYPES)
      ->setDefaultValue('particular')
      ->setDisplayOptions('form', ['type' => 'options_select', 'weight' => 2])
      ->setDisplayConfigurable('form', TRUE);

    foreach ([
      'cc_min' => 'Cilindraje mínimo (c.c.)',
      'cc_max' => 'Cilindraje máximo (c.c.)',
      'age_min' => 'Antigüedad mínima (años)',
      'age_max' => 'Antigüedad máxima (años)',
      'passengers_min' => 'Pasajeros mínimo',
      'passengers_max' => 'Pasajeros máximo',
    ] as $idx => $label) {
      $fields[$idx] = BaseFieldDefinition::create('integer')
        ->setLabel(new TranslatableMarkup('@label', ['@label' => $label]))
        ->setRequired(FALSE)
        ->setDisplayOptions('form', ['type' => 'number', 'weight' => 3])
        ->setDisplayConfigurable('form', TRUE);
    }

    foreach ([
      'tons_min' => 'Toneladas mínimo',
      'tons_max' => 'Toneladas máximo',
    ] as $fieldName => $label) {
      $fields[$fieldName] = BaseFieldDefinition::create('decimal')
        ->setLabel(new TranslatableMarkup('@label', ['@label' => $label]))
        ->setRequired(FALSE)
        ->setSetting('precision', 8)
        ->setSetting('scale', 2)
        ->setDisplayOptions('form', ['type' => 'number', 'weight' => 4])
        ->setDisplayConfigurable('form', TRUE);
    }

    foreach ([
      'premium' => 'Prima (COP)',
      'adres_contribution' => 'Contribución ADRES (COP)',
      'runt_fee' => 'Tasa RUNT (COP)',
      'total' => 'Total a pagar (COP)',
    ] as $fieldName => $label) {
      $fields[$fieldName] = BaseFieldDefinition::create('decimal')
        ->setLabel(new TranslatableMarkup('@label', ['@label' => $label]))
        ->setRequired(TRUE)
        ->setSetting('precision', 12)
        ->setSetting('scale', 2)
        ->setDisplayOptions('form', ['type' => 'number', 'weight' => 5])
        ->setDisplayConfigurable('form', TRUE);
    }

    $fields['special_rate'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Tarifa especial'))
      ->setDefaultValue(FALSE)
      ->setDisplayOptions('form', ['type' => 'boolean_checkbox', 'weight' => 6])
      ->setDisplayConfigurable('form', TRUE);

    $fields['valid_from'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Vigente desde'))
      ->setRequired(TRUE)
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => 7])
      ->setDisplayConfigurable('form', TRUE);

    $fields['valid_to'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Vigente hasta'))
      ->setRequired(FALSE)
      ->setSetting('datetime_type', 'date')
      ->setDisplayOptions('form', ['type' => 'datetime_default', 'weight' => 8])
      ->setDisplayConfigurable('form', TRUE);

    $fields['source_file'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Archivo origen'))
      ->setRequired(FALSE)
      ->setSetting('max_length', 255);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Fecha de creación'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Última modificación'));

    return $fields;
  }

}
