<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\file\FileInterface;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\PaymentBuilder;
use Drupal\rtm_core\Service\PaymentStateManager;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Registers manual payments (consignment/cash) with private:// support file.
 */
final class ManualPaymentForm extends FormBase {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected PaymentBuilder $paymentBuilder,
    protected PaymentStateManager $paymentStateManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('rtm_core.payment_builder'),
      $container->get('rtm_core.payment_state_manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_core_manual_payment_form';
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
    $storage = $this->entityTypeManager->getStorage('service_request');
    $ids = $storage->getQuery()
      ->accessCheck(TRUE)
      ->addTag('service_request_access')
      ->condition('payment_mode', 'sin_metodo')
      ->condition('status', ServiceRequestInterface::STATUS_ORDEN_GENERADA)
      ->sort('id', 'ASC')
      ->execute();

    $options = [];
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface[] $requests */
    $requests = $storage->loadMultiple($ids);
    foreach ($requests as $request) {
      if ((float) $request->getBalance() <= 0) {
        continue;
      }
      $cda = $request->get('cda_id')->entity;
      $options[(int) $request->id()] = [
        'number' => $request->getRequestNumber(),
        'cda' => $cda !== NULL ? $cda->label() : '-',
        'plate' => $request->getVehiclePlate(),
        'holder' => $request->getHolderName(),
        'amount' => '$' . number_format((float) $request->getBalance(), 0, ',', '.'),
      ];
    }

    $form['requests'] = [
      '#type' => 'tableselect',
      '#header' => [
        'number' => $this->t('Orden / Solicitud'),
        'cda' => $this->t('Organización CDA'),
        'plate' => $this->t('Placa'),
        'holder' => $this->t('Titular'),
        'amount' => $this->t('Valor (COP)'),
      ],
      '#options' => $options,
      '#empty' => $this->t('No hay órdenes sin método de pago pendientes por conciliar.'),
    ];

    $form['gateway_transaction_id'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Referencia de consignación / comprobante'),
      '#maxlength' => 128,
      '#required' => TRUE,
    ];

    $form['support_file'] = [
      '#type' => 'managed_file',
      '#title' => $this->t('Soporte de pago (PDF o imagen)'),
      '#upload_location' => 'private://rtm-soportes/' . date('Y-m'),
      '#upload_validators' => [
        'FileExtension' => ['extensions' => 'pdf png jpg jpeg'],
      ],
      '#required' => TRUE,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Registrar y aprobar pago manual'),
      '#button_type' => 'primary',
      '#disabled' => $options === [],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $selectedIds = array_map('intval', array_keys(array_filter((array) $form_state->getValue('requests', []))));
    if ($selectedIds === []) {
      $form_state->setErrorByName('requests', $this->t('Debes seleccionar al menos una orden sin método de pago.'));
      return;
    }

    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface[] $requests */
    $requests = $this->entityTypeManager->getStorage('service_request')->loadMultiple($selectedIds);
    $cdaIds = [];
    foreach ($requests as $request) {
      $cdaIds[(int) $request->getCdaId()] = TRUE;
    }
    if (count($cdaIds) > 1) {
      $form_state->setErrorByName('requests', $this->t('Solo puedes agrupar órdenes pertenecientes a una misma organización CDA.'));
    }
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $selectedIds = array_map('intval', array_keys(array_filter((array) $form_state->getValue('requests', []))));
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface[] $requests */
    $requests = $this->entityTypeManager->getStorage('service_request')->loadMultiple($selectedIds);

    $fids = (array) $form_state->getValue('support_file', []);
    $fid = reset($fids);
    $reference = trim((string) $form_state->getValue('gateway_transaction_id'));

    try {
      $payment = $this->paymentBuilder->createForRequests(
        $requests,
        PaymentInterface::CHANNEL_MANUAL,
        $this->currentUser(),
      );

      if (is_numeric($fid)) {
        $file = $this->entityTypeManager->getStorage('file')->load((int) $fid);
        if ($file instanceof FileInterface) {
          $file->setPermanent();
          $file->save();
          $payment->set('support_file', ['target_id' => $file->id()]);
        }
      }

      $this->paymentStateManager->approve($payment, $this->currentUser(), [
        'transaction_id' => $reference,
        'gateway_cost' => '0.00',
        'net_amount' => $payment->getTotalAmount(),
      ], 'Pago manual aprobado (' . $reference . ').');

      $this->messenger()->addStatus($this->t('Pago manual @num aprobado correctamente por $@amount COP.', [
        '@num' => $payment->getPaymentNumber(),
        '@amount' => number_format((float) $payment->getTotalAmount(), 0, ',', '.'),
      ]));
      $form_state->setRedirect('entity.payment.canonical', ['payment' => $payment->id()]);
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($e->getMessage());
    }
  }

}
