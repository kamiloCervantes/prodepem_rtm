<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityChangedTrait;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Entity\EntityViewBuilder;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\PaymentAccessControlHandler;
use Drupal\rtm_core\PaymentListBuilder;
use Drupal\rtm_core\PaymentStorageSchema;
use Drupal\rtm_core\PaymentViewsData;
use Drupal\user\EntityOwnerTrait;

/**
 * Defines the Payment content entity.
 */
#[ContentEntityType(
  id: 'payment',
  label: new TranslatableMarkup('Pago'),
  label_collection: new TranslatableMarkup('Pagos'),
  label_singular: new TranslatableMarkup('pago'),
  label_plural: new TranslatableMarkup('pagos'),
  entity_keys: [
    'id' => 'id',
    'label' => 'payment_number',
    'uuid' => 'uuid',
    'owner' => 'uid',
  ],
  handlers: [
    'storage_schema' => PaymentStorageSchema::class,
    'access' => PaymentAccessControlHandler::class,
    'view_builder' => EntityViewBuilder::class,
    'list_builder' => PaymentListBuilder::class,
    'views_data' => PaymentViewsData::class,
  ],
  links: [
    'canonical' => '/pagos/{payment}',
    'collection' => '/pagos',
  ],
  admin_permission: 'administer rtm settings',
  base_table: 'payment',
  list_cache_contexts: [
    'user',
    'user.permissions',
  ],
)]
final class Payment extends ContentEntityBase implements PaymentInterface {

  use EntityChangedTrait;
  use EntityOwnerTrait;

  /**
   * {@inheritdoc}
   */
  public function getPaymentNumber(): string {
    return (string) ($this->get('payment_number')->value ?? '');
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
  public function getChannel(): string {
    return (string) ($this->get('channel')->value ?? self::CHANNEL_REFACIL);
  }

  /**
   * {@inheritdoc}
   */
  public function getStatus(): string {
    return (string) ($this->get('status')->value ?? self::STATUS_PENDIENTE);
  }

  /**
   * {@inheritdoc}
   */
  public function setStatus(string $status): PaymentInterface {
    $this->set('status', $status);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getTotalAmount(): string {
    return number_format((float) ($this->get('total_amount')->value ?? '0.00'), 2, '.', '');
  }

  /**
   * {@inheritdoc}
   */
  public function getCurrency(): string {
    return (string) ($this->get('currency')->value ?? 'COP');
  }

  /**
   * {@inheritdoc}
   */
  public function getGatewayReference(): string {
    return (string) ($this->get('gateway_reference')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getGatewayTransactionId(): string {
    return (string) ($this->get('gateway_transaction_id')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getPaymentUrl(): string {
    return (string) ($this->get('payment_url')->uri ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getPaidAt(): ?string {
    $value = $this->get('paid_at')->value;
    return is_string($value) && $value !== '' ? $value : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getVoidReason(): string {
    return (string) ($this->get('void_reason')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getGatewayCost(): string {
    return number_format((float) ($this->get('gateway_cost')->value ?? '0.00'), 2, '.', '');
  }

  /**
   * {@inheritdoc}
   */
  public function getNetAmount(): string {
    return number_format((float) ($this->get('net_amount')->value ?? '0.00'), 2, '.', '');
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

    $fields['payment_number'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Número de pago'))
      ->setRequired(TRUE)
      ->setReadOnly(TRUE)
      ->setSetting('max_length', 20);

    if ($fields['uid'] instanceof BaseFieldDefinition) {
      $fields['uid']
        ->setLabel(new TranslatableMarkup('Usuario pagador'))
        ->setRequired(TRUE);
    }

    $fields['cda_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Organización CDA'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'rtm_cda');

    $fields['channel'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Canal'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::CHANNELS)
      ->setDefaultValue(self::CHANNEL_REFACIL);

    $fields['status'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Estado'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::STATUS_LABELS)
      ->setDefaultValue(self::STATUS_PENDIENTE);

    $fields['total_amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Valor total (COP)'))
      ->setRequired(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);

    $fields['currency'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Moneda'))
      ->setRequired(TRUE)
      ->setDefaultValue('COP')
      ->setSetting('max_length', 3);

    $fields['gateway_reference'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Referencia pasarela'))
      ->setRequired(FALSE)
      ->setSetting('max_length', 64);

    $fields['gateway_transaction_id'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('ID transacción pasarela'))
      ->setRequired(FALSE)
      ->setSetting('max_length', 128);

    $fields['payment_url'] = BaseFieldDefinition::create('link')
      ->setLabel(new TranslatableMarkup('URL de pago'))
      ->setRequired(FALSE);

    $fields['paid_at'] = BaseFieldDefinition::create('datetime')
      ->setLabel(new TranslatableMarkup('Fecha de aprobación'))
      ->setRequired(FALSE)
      ->setSetting('datetime_type', 'datetime');

    $fields['support_file'] = BaseFieldDefinition::create('file')
      ->setLabel(new TranslatableMarkup('Soporte de pago'))
      ->setRequired(FALSE)
      ->setSetting('uri_scheme', 'private')
      ->setSetting('file_directory', 'rtm-soportes/[date:custom:Y]-[date:custom:m]')
      ->setSetting('file_extensions', 'pdf png jpg jpeg');

    $fields['void_reason'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Motivo de anulación'))
      ->setRequired(FALSE);

    $fields['gateway_cost'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Costo pasarela (COP)'))
      ->setRequired(FALSE)
      ->setDefaultValue('0.00')
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);

    $fields['net_amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Neto recibido (COP)'))
      ->setRequired(FALSE)
      ->setDefaultValue('0.00')
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Fecha de creación'));

    $fields['changed'] = BaseFieldDefinition::create('changed')
      ->setLabel(new TranslatableMarkup('Última modificación'));

    return $fields;
  }

}
