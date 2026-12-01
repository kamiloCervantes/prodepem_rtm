<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\PaymentCheckoutService;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Allows CDAs to pay one or more pending 7-day requests in a single batch.
 */
final class PendingRequestsPayForm extends FormBase {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected PaymentCheckoutService $paymentCheckout,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('rtm_core.payment_checkout'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_core_pending_requests_pay_form';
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
      ->condition('payment_mode', 'pago_7_dias')
      ->condition('status', [
        ServiceRequestInterface::STATUS_POR_PAGAR,
        ServiceRequestInterface::STATUS_VENCIDA,
      ], 'IN')
      ->sort('due_date', 'ASC')
      ->sort('id', 'ASC')
      ->execute();

    $options = [];
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface[] $requests */
    $requests = $storage->loadMultiple($ids);
    foreach ($requests as $request) {
      if ((float) $request->getBalance() <= 0) {
        continue;
      }
      $options[(int) $request->id()] = [
        'number' => $request->toLink($request->getRequestNumber())->toString(),
        'type' => strtoupper($request->bundle()),
        'plate' => $request->getVehiclePlate(),
        'due_date' => $request->getDueDate() ?? '-',
        'status' => ServiceRequestInterface::STATUS_LABELS[$request->getStatus()] ?? $request->getStatus(),
        'amount' => '$' . number_format((float) $request->getBalance(), 0, ',', '.'),
      ];
    }

    $form['requests'] = [
      '#type' => 'tableselect',
      '#header' => [
        'number' => $this->t('N° Solicitud'),
        'type' => $this->t('Servicio'),
        'plate' => $this->t('Placa'),
        'due_date' => $this->t('Vencimiento'),
        'status' => $this->t('Estado'),
        'amount' => $this->t('Saldo (COP)'),
      ],
      '#options' => $options,
      '#empty' => $this->t('No hay solicitudes pendientes por pagar en modo 7 días.'),
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Pagar seleccionadas'),
      '#button_type' => 'primary',
      '#disabled' => $options === [],
    ];

    $form['#cache'] = [
      'contexts' => ['user', 'user.permissions'],
      'tags' => ['service_request_list', 'payment_list'],
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $selected = array_filter((array) $form_state->getValue('requests', []));
    if ($selected === []) {
      $form_state->setErrorByName('requests', $this->t('Debes seleccionar al menos una solicitud para pagar.'));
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

    try {
      $payment = $this->paymentCheckout->startGatewayPayment($requests, $this->currentUser());
      $paymentUrl = $payment->getPaymentUrl();
      if ($paymentUrl !== '') {
        $form_state->setResponse(new TrustedRedirectResponse($paymentUrl));
        return;
      }
      $form_state->setRedirect('entity.payment.canonical', ['payment' => $payment->id()]);
    }
    catch (\Throwable $e) {
      $this->messenger()->addError($e->getMessage());
    }
  }

}
