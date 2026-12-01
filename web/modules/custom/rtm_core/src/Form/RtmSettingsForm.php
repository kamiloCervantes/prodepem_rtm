<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Global configuration form for the RTM platform.
 */
final class RtmSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_core_settings_form';
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int, string>
   *   The editable config names.
   */
  protected function getEditableConfigNames(): array {
    return ['rtm_core.settings'];
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function buildForm(array $form, FormStateInterface $form_state): array {
    $config = $this->config('rtm_core.settings');

    $form['credit'] = [
      '#type' => 'details',
      '#title' => $this->t('Crédito a 7 días y control de mora'),
      '#open' => TRUE,
    ];

    $form['credit']['credit_due_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Plazo de vencimiento (días calendario)'),
      '#description' => $this->t('Cantidad de días calendario otorgados para solicitudes creadas en modo Pago a 7 días.'),
      '#default_value' => $config->get('credit_due_days') ?? 7,
      '#min' => 1,
      '#max' => 90,
      '#required' => TRUE,
    ];

    $form['credit']['block_on_overdue'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Bloquear nuevas solicitudes a 7 días cuando la organización tenga solicitudes vencidas'),
      '#description' => $this->t('Cuando está activo, una organización con al menos una solicitud en estado vencida no podrá crear nuevas solicitudes a crédito hasta pagarlas.'),
      '#default_value' => $config->get('block_on_overdue') ?? TRUE,
    ];

    $form['gateway'] = [
      '#type' => 'details',
      '#title' => $this->t('Pasarela de pagos'),
      '#open' => TRUE,
    ];

    $form['gateway']['payment_link_ttl_minutes'] = [
      '#type' => 'number',
      '#title' => $this->t('Expiración del enlace de pago (minutos)'),
      '#description' => $this->t('Tiempo máximo en minutos antes de expirar una transacción pendiente en pasarela.'),
      '#default_value' => $config->get('payment_link_ttl_minutes') ?? 60,
      '#min' => 5,
      '#max' => 1440,
      '#required' => TRUE,
    ];

    return parent::buildForm($form, $form_state);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $this->config('rtm_core.settings')
      ->set('credit_due_days', (int) $form_state->getValue('credit_due_days'))
      ->set('block_on_overdue', (bool) $form_state->getValue('block_on_overdue'))
      ->set('payment_link_ttl_minutes', (int) $form_state->getValue('payment_link_ttl_minutes'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
