<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Entity\Attribute\ContentEntityType;
use Drupal\Core\Entity\ContentEntityBase;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\Core\Field\BaseFieldDefinition;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\PaymentItemAccessControlHandler;
use Drupal\rtm_core\PaymentItemStorageSchema;
use Drupal\views\EntityViewsData;

/**
 * Defines the Payment Item M:N bridge entity between payment and request.
 */
#[ContentEntityType(
  id: 'payment_item',
  label: new TranslatableMarkup('Línea de pago'),
  label_collection: new TranslatableMarkup('Líneas de pago'),
  label_singular: new TranslatableMarkup('línea de pago'),
  label_plural: new TranslatableMarkup('líneas de pago'),
  entity_keys: [
    'id' => 'id',
    'uuid' => 'uuid',
  ],
  handlers: [
    'storage_schema' => PaymentItemStorageSchema::class,
    'access' => PaymentItemAccessControlHandler::class,
    'views_data' => EntityViewsData::class,
  ],
  links: [
    'edit-form' => '/pagos/linea/{payment_item}/edit',
  ],
  admin_permission: 'administer rtm settings',
  base_table: 'payment_item',
)]
final class PaymentItem extends ContentEntityBase implements PaymentItemInterface {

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
  public function getServiceRequestId(): ?int {
    $targetId = $this->get('service_request_id')->target_id;
    return is_numeric($targetId) ? (int) $targetId : NULL;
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
  public function preSave(EntityStorageInterface $storage): void {
    parent::preSave($storage);
    $request = $this->get('service_request_id')->entity;
    if ($request instanceof ServiceRequestInterface) {
      // Enforce full request amount (partial payments are disallowed).
      $this->set('amount', $request->getAmount());
    }
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, \Drupal\Core\Field\FieldDefinitionInterface>
   *   The base field definitions.
   */
  public static function baseFieldDefinitions(EntityTypeInterface $entity_type): array {
    $fields = parent::baseFieldDefinitions($entity_type);

    $fields['payment_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Pago'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'payment');

    $fields['service_request_id'] = BaseFieldDefinition::create('entity_reference')
      ->setLabel(new TranslatableMarkup('Solicitud de servicio'))
      ->setRequired(TRUE)
      ->setSetting('target_type', 'service_request');

    $fields['amount'] = BaseFieldDefinition::create('decimal')
      ->setLabel(new TranslatableMarkup('Valor aplicado (COP)'))
      ->setRequired(TRUE)
      ->setReadOnly(TRUE)
      ->setSetting('precision', 12)
      ->setSetting('scale', 2);

    return $fields;
  }

}
