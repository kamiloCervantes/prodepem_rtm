<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\rtm_core\Entity\ServiceRequestType;

/**
 * Add/edit form for Service Request Type config entities.
 */
final class ServiceRequestTypeForm extends EntityForm {

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function form(array $form, FormStateInterface $form_state): array {
    $form = parent::form($form, $form_state);
    /** @var \Drupal\rtm_core\Entity\ServiceRequestTypeInterface $requestType */
    $requestType = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre'),
      '#maxlength' => 255,
      '#default_value' => $requestType->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $requestType->id(),
      '#machine_name' => [
        'exists' => [ServiceRequestType::class, 'load'],
      ],
      '#disabled' => !$requestType->isNew(),
    ];

    $paymentModes = $this->entityTypeManager->getStorage('payment_mode')->loadMultiple();
    $modeOptions = [];
    foreach ($paymentModes as $mode) {
      $modeOptions[(string) $mode->id()] = (string) $mode->label();
    }

    $form['allowed_payment_modes'] = [
      '#type' => 'checkboxes',
      '#title' => $this->t('Modos de pago permitidos'),
      '#options' => $modeOptions,
      '#default_value' => $requestType->getAllowedPaymentModes(),
      '#description' => $this->t('Modos de pago disponibles al crear solicitudes de este tipo.'),
    ];

    $form['rate_calculator'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Plugin calculador de tarifa'),
      '#default_value' => $requestType->getRateCalculator(),
      '#description' => $this->t('Identificador del plugin RateCalculator (ej. rtm_rate_table, soat_simulated).'),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\rtm_core\Entity\ServiceRequestTypeInterface $requestType */
    $requestType = $this->entity;
    $rawModes = $form_state->getValue('allowed_payment_modes', []);
    $selectedModes = is_array($rawModes) ? array_keys(array_filter($rawModes)) : [];
    $requestType->setAllowedPaymentModes(array_map('strval', $selectedModes));

    $status = $requestType->save();
    $this->messenger()->addStatus($status === SAVED_NEW
      ? $this->t('Tipo de solicitud %label creado.', ['%label' => $requestType->label()])
      : $this->t('Tipo de solicitud %label actualizado.', ['%label' => $requestType->label()]));

    $form_state->setRedirectUrl($requestType->toUrl('collection'));
    return $status;
  }

}
