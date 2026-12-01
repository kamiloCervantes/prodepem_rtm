<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Service\PaymentStateManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Allows Distribuidor to resolve an en_revision payment (approve or reject).
 */
final class PaymentResolveRevisionForm extends FormBase {

  /**
   * The payment in revision.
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
    return 'rtm_core_payment_resolve_revision_form';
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

    $form['summary'] = [
      '#markup' => '<p>' . $this->t('Resolver pago @num en revisión por $@amount COP.', [
        '@num' => $payment->getPaymentNumber(),
        '@amount' => number_format((float) $payment->getTotalAmount(), 0, ',', '.'),
      ]) . '</p>',
    ];

    $form['resolution'] = [
      '#type' => 'radios',
      '#title' => $this->t('Decisión'),
      '#options' => [
        'approve' => $this->t('Aprobar pago tras conciliación'),
        'reject' => $this->t('Rechazar / anular con motivo'),
      ],
      '#required' => TRUE,
    ];

    $form['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Motivo o nota de conciliación'),
      '#required' => TRUE,
      '#rows' => 3,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Guardar resolución'),
      '#button_type' => 'primary',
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

    $resolution = (string) $form_state->getValue('resolution');
    $note = trim((string) $form_state->getValue('note', ''));

    try {
      if ($resolution === 'approve') {
        $this->paymentStateManager->approve($this->payment, $this->currentUser(), [], $note);
        $this->messenger()->addStatus($this->t('Pago @num aprobado correctamente.', ['@num' => $this->payment->getPaymentNumber()]));
      }
      else {
        $this->paymentStateManager->void($this->payment, $note, $this->currentUser());
        $this->messenger()->addStatus($this->t('Pago @num rechazado / anulado.', ['@num' => $this->payment->getPaymentNumber()]));
      }
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($e->getMessage());
    }

    $form_state->setRedirect('entity.payment.canonical', ['payment' => $this->payment->id()]);
  }

}
