<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\PaymentTransactionAccessControlHandler;

/**
 * Defines the read-only Payment Transaction audit log entity.
 */
#[ContentEntityType(
  id: 'payment_transaction',
  label: new TranslatableMarkup('Transacción de pasarela'),
  label_collection: new TranslatableMarkup('Transacciones de pasarela'),
  label_singular: new TranslatableMarkup('transacción de pasarela'),
  label_plural: new TranslatableMarkup('transacciones de pasarela'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
  handlers: [
    'access' => PaymentTransactionAccessControlHandler::class,
  ],
  admin_permission: 'administer rtm settings',
  base_table: 'payment_transaction',
)]
final class PaymentTransaction extends ContentEntityBase implements PaymentTransactionInterface {

  /**
   * {@inheritdoc}
   */
  public function getPaymentId(): ?int {
    $targetId = $this->get('payment_id')->target_id;
    return is_numeric($targetId) ? (int) $targetId : NULL;
  }

  /**
   * {@inheritdoc}
   */
  public function getOperation(): string {
    return (string) ($this->get('operation')->value ?? self::OP_CREATE);
  }

  /**
   * {@inheritdoc}
   */
  public function getGatewayStatus(): string {
    return (string) ($this->get('gateway_status')->value ?? '');
  }

  /**
   * {@inheritdoc}
   */
  public function getHttpCode(): int {
    return (int) ($this->get('http_code')->value ?? 0);
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\Field\BaseFieldDefinition>
   *   The base field definitions.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['payment_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Pago'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'payment');

    $fields['operation'] = BaseFieldDefinition::create('list_string')
      ->setLabel(new TranslatableMarkup('Operación'))
      ->setRequired(TRUE)
      ->setSetting('allowed_values', self::OPERATIONS)
      ->setDefaultValue(self::OP_CREATE);

    $fields['request_payload'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Request payload (JSON)'))
      ->setRequired(FALSE);

    $fields['response_payload'] = BaseFieldDefinition::create('string_long')
      ->setLabel(new TranslatableMarkup('Response payload (JSON)'))
      ->setRequired(FALSE);

    $fields['gateway_status'] = BaseFieldDefinition::create('string')
      ->setLabel(new TranslatableMarkup('Estado pasarela'))
      ->setRequired(FALSE)
      ->setSetting('max_length', 64);

    $fields['http_code'] = BaseFieldDefinition::create('integer')
      ->setLabel(new TranslatableMarkup('Código HTTP'))
      ->setRequired(FALSE);

    $fields['created'] = BaseFieldDefinition::create('created')
      ->setLabel(new TranslatableMarkup('Fecha'));

    return $fields;
  }

}
