<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Form\PaymentModeForm;
use Drupal\rtm_core\PaymentModeListBuilder;

/**
 * Defines the Payment Mode configuration entity.
 */
#[ConfigEntityType(
  id: 'payment_mode',
  label: new TranslatableMarkup('Modo de pago'),
  label_collection: new TranslatableMarkup('Modos de pago'),
  label_singular: new TranslatableMarkup('modo de pago'),
  label_plural: new TranslatableMarkup('modos de pago'),
  config_prefix: 'payment_mode',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'weight' => 'weight',
    'uuid' => 'uuid',
    'status' => 'status',
  ],
  handlers: [
    'list_builder' => PaymentModeListBuilder::class,
    'form' => [
      'add' => PaymentModeForm::class,
      'edit' => PaymentModeForm::class,
      'delete' => EntityDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/rtm/payment-modes',
    'add-form' => '/admin/config/rtm/payment-modes/add',
    'edit-form' => '/admin/config/rtm/payment-modes/{payment_mode}/edit',
    'delete-form' => '/admin/config/rtm/payment-modes/{payment_mode}/delete',
  ],
  admin_permission: 'administer rtm settings',
  config_export: [
    'id',
    'label',
    'online_charge',
    'due_days',
    'allows_batch',
    'weight',
    'status',
  ],
)]
final class PaymentMode extends ConfigEntityBase implements PaymentModeInterface {

  /**
   * The payment mode machine name.
   */
  protected string $id = '';

  /**
   * The payment mode label.
   */
  protected string $label = '';

  /**
   * Whether the mode performs online charges through the payment gateway.
   */
  protected bool $online_charge = FALSE;

  /**
   * Calendar days until due date.
   */
  protected int $due_days = 0;

  /**
   * Whether batch payments are allowed.
   */
  protected bool $allows_batch = FALSE;

  /**
   * Sort weight.
   */
  protected int $weight = 0;

  /**
   * {@inheritdoc}
   */
  public function isOnlineCharge(): bool {
    return (bool) $this->online_charge;
  }

  /**
   * {@inheritdoc}
   */
  public function setOnlineCharge(bool $onlineCharge): PaymentModeInterface {
    $this->online_charge = $onlineCharge;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getDueDays(): int {
    return (int) $this->due_days;
  }

  /**
   * {@inheritdoc}
   */
  public function setDueDays(int $dueDays): PaymentModeInterface {
    $this->due_days = max(0, $dueDays);
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function allowsBatch(): bool {
    return (bool) $this->allows_batch;
  }

  /**
   * {@inheritdoc}
   */
  public function setAllowsBatch(bool $allowsBatch): PaymentModeInterface {
    $this->allows_batch = $allowsBatch;
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function getWeight(): int {
    return (int) $this->weight;
  }

  /**
   * {@inheritdoc}
   */
  public function setWeight(int $weight): PaymentModeInterface {
    $this->weight = $weight;
    return $this;
  }

}
