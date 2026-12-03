<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Form;

use Drupal\Core\Form\ConfigFormBase;
use Drupal\Core\Form\FormStateInterface;

/**
 * Configuration form for Refácil Pay API 2.0 integration.
 */
final class RefacilSettingsForm extends ConfigFormBase {

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_refacil_settings_form';
  }

  /**
   * {@inheritdoc}
   *
   * @return array<int, string>
   *   Editable config names.
   */
  protected function getEditableConfigNames(): array {
    return ['rtm_refacil.settings', 'rtm_core.settings'];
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
    $config = $this->config('rtm_refacil.settings');
    $coreConfig = $this->config('rtm_core.settings');

    $form['general'] = [
      '#type' => 'details',
      '#title' => $this->t('Ambiente y activación'),
      '#open' => TRUE,
    ];

    $form['general']['environment'] = [
      '#type' => 'select',
      '#title' => $this->t('Ambiente Refácil'),
      '#options' => [
        'qa' => $this->t('QA (https://pay-api.qa.refacil.co)'),
        'prod' => $this->t('Producción (https://pay-api.refacil.co)'),
      ],
      '#default_value' => $config->get('environment') ?: 'qa',
      '#required' => TRUE,
    ];

    $form['general']['active_gateway'] = [
      '#type' => 'select',
      '#title' => $this->t('Pasarela activa en RTM'),
      '#description' => $this->t('Define qué plugin implementa los cobros en línea de la plataforma.'),
      '#options' => [
        'fake' => $this->t('Pasarela simulada (FakeGateway)'),
        'refacil' => $this->t('Refácil Pay API 2.0'),
      ],
      '#default_value' => $coreConfig->get('active_gateway') ?: 'fake',
      '#required' => TRUE,
    ];

    $form['credentials'] = [
      '#type' => 'details',
      '#title' => $this->t('Credenciales en módulo Key'),
      '#description' => $this->t('Los secretos nunca se almacenan en configuración exportada; seleccione claves respaldadas por variables de entorno.'),
      '#open' => TRUE,
    ];

    $form['credentials']['username_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('Clave de usuario Refácil'),
      '#default_value' => $config->get('username_key') ?: '',
    ];

    $form['credentials']['password_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('Clave de contraseña Refácil'),
      '#default_value' => $config->get('password_key') ?: '',
    ];

    $form['credentials']['hash_key'] = [
      '#type' => 'key_select',
      '#title' => $this->t('Clave HASH_KEY (firma de webhook)'),
      '#default_value' => $config->get('hash_key') ?: '',
    ];

    $form['link'] = [
      '#type' => 'details',
      '#title' => $this->t('Parámetros del enlace de pago'),
      '#open' => TRUE,
    ];

    $form['link']['brand_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Brand ID (opcional)'),
      '#description' => $this->t('Dejar vacío para usar la marca por defecto de Refácil (79).'),
      '#default_value' => $config->get('brand_id') ?: '',
      '#maxlength' => 64,
    ];

    $form['link']['expires_in'] = [
      '#type' => 'number',
      '#title' => $this->t('Expiración del enlace (minutos)'),
      '#default_value' => $config->get('expires_in') ?? 60,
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
    $this->config('rtm_refacil.settings')
      ->set('environment', (string) $form_state->getValue('environment'))
      ->set('username_key', (string) $form_state->getValue('username_key'))
      ->set('password_key', (string) $form_state->getValue('password_key'))
      ->set('hash_key', (string) $form_state->getValue('hash_key'))
      ->set('brand_id', trim((string) $form_state->getValue('brand_id')))
      ->set('expires_in', (int) $form_state->getValue('expires_in'))
      ->save();

    $this->config('rtm_core.settings')
      ->set('active_gateway', (string) $form_state->getValue('active_gateway'))
      ->save();

    parent::submitForm($form, $form_state);
  }

}
