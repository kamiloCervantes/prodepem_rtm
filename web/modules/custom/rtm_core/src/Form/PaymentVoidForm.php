<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Service\PaymentStateManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Confirmation form to void an approved or in-revision payment with reason.
 */
final class PaymentVoidForm extends ConfirmFormBase {

  /**
   * The target payment entity.
   */
  protected ?PaymentInterface $payment = NULL;

  public function __construct(
    protected PaymentStateManager $paymentStateManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.payment_state_manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_core_payment_void_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    return $this->t('¿Confirmar la anulación del pago @num?', [
      '@num' => $this->payment?->getPaymentNumber() ?? '',
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    if ($this->payment !== NULL) {
      return Url::fromRoute('entity.payment.canonical', ['payment' => $this->payment->id()]);
    }
    return Url::fromRoute('entity.payment.collection');
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?PaymentInterface $payment = NULL): array {
    if ($payment === NULL) {
      throw new NotFoundHttpException();
    }
    $this->payment = $payment;

    $form = parent::buildForm($form, $form_state);
    $form['void_reason'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Motivo de anulación'),
      '#description' => $this->t('Obligatorio. Al anularse un pago aprobado, las solicitudes asociadas regresan a estado pendiente o vencida.'),
      '#required' => TRUE,
      '#rows' => 3,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->payment === NULL) {
      return;
    }

    $reason = trim((string) $form_state->getValue('void_reason', ''));
    try {
      $this->paymentStateManager->void($this->payment, $reason, $this->currentUser());
      $this->messenger()->addStatus($this->t('Pago @num anulado y saldos recalculados.', [
        '@num' => $this->payment->getPaymentNumber(),
      ]));
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($e->getMessage());
    }

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
