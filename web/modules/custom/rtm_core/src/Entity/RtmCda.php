<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Form\RtmCdaDeleteForm;
use Drupal\rtm_core\Form\RtmCdaForm;
use Drupal\rtm_core\RtmCdaAccessControlHandler;
use Drupal\rtm_core\RtmCdaListBuilder;

/**
 * Defines the RTM CDA organization entity.
 */
#[ContentEntityType(
  id: 'rtm_cda',
  label: new TranslatableMarkup('Organización CDA'),
  label_collection: new TranslatableMarkup('Organizaciones CDA'),
  label_singular: new TranslatableMarkup('organización CDA'),
  label_plural: new TranslatableMarkup('organizaciones CDA'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
    'label' => 'name',
    'status' => 'status',
  ],
  handlers: [
    'access' => RtmCdaAccessControlHandler::class,
    'list_builder' => RtmCdaListBuilder::class,
    'form' => [
      'add' => RtmCdaForm::class,
      'edit' => RtmCdaForm::class,
      'delete' => RtmCdaDeleteForm::class,
    ],
    'views_data' => \Drupal\views\EntityViewsData::class,
  ],
  links: [
    'collection' => '/admin/rtm/cda',
    'add-form' => '/admin/rtm/cda/add',
    'edit-form' => '/admin/rtm/cda/{rtm_cda}/edit',
    'delete-form' => '/admin/rtm/cda/{rtm_cda}/delete',
  ],
  admin_permission: 'administer rtm_cda',
  base_table: 'rtm_cda',
)]
class RtmCda extends ContentEntityBase implements RtmCdaInterface {

  use EntityChangedTrait;

  /**
   * {@inheritdoc}
   */
  public function getName(): string {
    return (string) $this->get('name')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function setName(string $name): static {
    $this->set('name', $name);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getNit(): string {
    return (string) $this->get('nit')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getCity(): string {
    return (string) $this->get('city')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getMaxUsers(): int {
    return max(1, (int) $this->get('max_users')->value);
  }

  /**
   * {@inheritdoc}
   */
  public function setMaxUsers(int $maxUsers): static {
    $this->set('max_users', max(1, $maxUsers));
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function isCreditEnabled(): bool {
    return (bool) $this->get('credit_enabled')->value;
  }

  /**
   * {@inheritdoc}
   */
  public function getCreditLimit(): string {
    return (string) ($this->get('credit_limit')->value ?? '1000000.00');
  }

  /**
   * {@inheritdoc}
   */
  public function isActive(): bool {
    return (bool) $this->get('status')->value;
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\Field\FieldDefinitionInterface>
   *   Base field definitions.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['name'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Razón social / Nombre'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 255)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 0,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['nit'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('NIT'))
      ->setRequired(TRUE)
      ->setSetting('max_length', 32)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 1,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['city'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Ciudad'))
      ->setRequired(FALSE)
      ->setSetting('max_length', 128)
      ->setDisplayOptions('form', [
        'type' => 'string_textfield',
        'weight' => 2,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['max_users'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Máximo de usuarios activos'))
      ->setDescription(new TranslatableMarkup('Cantidad máxima de cuentas activas permitidas para esta organización.'))
      ->setRequired(TRUE)
      ->setDefaultValue(10)
      ->setSetting('min', 1)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 3,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['credit_enabled'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Crédito a 7 días habilitado'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 4,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['credit_limit'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Cupo de crédito 7 días (COP)'))
      ->setRequired(TRUE)
      ->setDefaultValue('1000000.00')
      ->setSetting('precision', 12)
      ->setSetting('scale', 2)
      ->setDisplayOptions('form', [
        'type' => 'number',
        'weight' => 5,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['status'] = BaseFieldDefinition::create('boolean')
      ->setLabel(new TranslatableMarkup('Activo'))
      ->setDefaultValue(TRUE)
      ->setDisplayOptions('form', [
        'type' => 'boolean_checkbox',
        'weight' => 6,
      ])
      ->setDisplayConfigurable('form', TRUE)
      ->setDisplayConfigurable('view', TRUE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Fecha de creación'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Última actualización'));

    return $fields;
  }

}
