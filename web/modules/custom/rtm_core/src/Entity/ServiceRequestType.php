<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Entity;

use Drupal\Core\Config\Entity\ConfigEntityBase;
use Drupal\Core\Entity\Attribute\ConfigEntityType;
use Drupal\Core\Entity\EntityDeleteForm;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\rtm_core\Form\ServiceRequestTypeForm;
use Drupal\rtm_core\ServiceRequestTypeListBuilder;

/**
 * Defines the Service Request Type configuration entity.
 */
#[ConfigEntityType(
  id: 'service_request_type',
  label: new TranslatableMarkup('Tipo de solicitud'),
  label_collection: new TranslatableMarkup('Tipos de solicitud'),
  label_singular: new TranslatableMarkup('tipo de solicitud'),
  label_plural: new TranslatableMarkup('tipos de solicitud'),
  config_prefix: 'service_request_type',
  bundle_of: 'service_request',
  entity_keys: [
    'id' => 'id',
    'label' => 'label',
    'uuid' => 'uuid',
    'status' => 'status',
  ],
  handlers: [
    'list_builder' => ServiceRequestTypeListBuilder::class,
    'form' => [
      'add' => ServiceRequestTypeForm::class,
      'edit' => ServiceRequestTypeForm::class,
      'delete' => EntityDeleteForm::class,
    ],
  ],
  links: [
    'collection' => '/admin/config/rtm/service-request-types',
    'add-form' => '/admin/config/rtm/service-request-types/add',
    'edit-form' => '/admin/config/rtm/service-request-types/{service_request_type}/edit',
    'delete-form' => '/admin/config/rtm/service-request-types/{service_request_type}/delete',
  ],
  admin_permission: 'administer rtm settings',
  config_export: [
    'id',
    'label',
    'allowed_payment_modes',
    'rate_calculator',
    'status',
  ],
)]
final class ServiceRequestType extends ConfigEntityBase implements ServiceRequestTypeInterface {

  /**
   * The request type machine name.
   */
  protected string $id = '';

  /**
   * The request type label.
   */
  protected string $label = '';

  /**
   * The allowed payment mode machine names.
   *
   * @var array<int, string>
   */
  protected array $allowed_payment_modes = [];

  /**
   * The rate calculator plugin ID.
   */
  protected string $rate_calculator = '';

  /**
   * {@inheritdoc}
   */
  public function getAllowedPaymentModes(): array {
    return array_values(array_filter(array_map('strval', $this->allowed_payment_modes)));
  }

  /**
   * {@inheritdoc}
   */
  public function setAllowedPaymentModes(array $paymentModes): ServiceRequestTypeInterface {
    $this->allowed_payment_modes = array_values(array_unique(array_filter(array_map('strval', $paymentModes))));
    return $this;
  }

  /**
   * {@inheritdoc}
   */
  public function allowsPaymentMode(string $paymentModeId): bool {
    return in_array($paymentModeId, $this->getAllowedPaymentModes(), TRUE);
  }

  /**
   * {@inheritdoc}
   */
  public function getRateCalculator(): string {
    return $this->rate_calculator;
  }

  /**
   * {@inheritdoc}
   */
  public function setRateCalculator(string $pluginId): ServiceRequestTypeInterface {
    $this->rate_calculator = $pluginId;
    return $this;
  }

}
