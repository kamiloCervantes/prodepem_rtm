<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Entity\EntityForm;
use Drupal\Core\Form\FormStateInterface;
use Drupal\rtm_core\Entity\PaymentMode;

/**
 * Add/edit form for Payment Mode config entities.
 */
final class PaymentModeForm extends EntityForm {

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
    /** @var \Drupal\rtm_core\Entity\PaymentModeInterface $mode */
    $mode = $this->entity;

    $form['label'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre'),
      '#maxlength' => 255,
      '#default_value' => $mode->label(),
      '#required' => TRUE,
    ];

    $form['id'] = [
      '#type' => 'machine_name',
      '#default_value' => $mode->id(),
      '#machine_name' => [
        'exists' => [PaymentMode::class, 'load'],
      ],
      '#disabled' => !$mode->isNew(),
    ];

    $form['online_charge'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Cobro en línea (pasarela de pagos)'),
      '#default_value' => $mode->isOnlineCharge(),
    ];

    $form['due_days'] = [
      '#type' => 'number',
      '#title' => $this->t('Plazo de vencimiento (días calendario)'),
      '#min' => 0,
      '#default_value' => $mode->getDueDays(),
      '#required' => TRUE,
    ];

    $form['allows_batch'] = [
      '#type' => 'checkbox',
      '#title' => $this->t('Permite pago por bloque'),
      '#default_value' => $mode->allowsBatch(),
    ];

    $form['weight'] = [
      '#type' => 'weight',
      '#title' => $this->t('Peso'),
      '#default_value' => $mode->getWeight(),
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function save(array $form, FormStateInterface $form_state): int {
    /** @var \Drupal\rtm_core\Entity\PaymentModeInterface $mode */
    $mode = $this->entity;
    $status = $mode->save();

    $this->messenger()->addStatus($status === SAVED_NEW
      ? $this->t('Modo de pago %label creado.', ['%label' => $mode->label()])
      : $this->t('Modo de pago %label actualizado.', ['%label' => $mode->label()]));

    $form_state->setRedirectUrl($mode->toUrl('collection'));
    return $status;
  }

}
