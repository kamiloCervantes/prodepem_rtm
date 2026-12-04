<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Form\FormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\Routing\TrustedRedirectResponse;
use Drupal\rtm_core\Entity\PaymentModeInterface;
use Drupal\rtm_core\Entity\RtmCdaInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Entity\ServiceRequestTypeInterface;
use Drupal\rtm_core\Entity\SoatRateInterface;
use Drupal\rtm_core\Exception\CreditRuleViolationException;
use Drupal\rtm_core\Exception\NoRateFoundException;
use Drupal\rtm_core\Plugin\RateCalculator\RateCalculatorManager;
use Drupal\rtm_core\RateCalculator\RateResult;
use Drupal\rtm_core\Service\CreditQuotaService;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Drupal\rtm_core\Service\PaymentCheckoutService;
use Drupal\rtm_core\Service\RequestNumberGenerator;
use Drupal\rtm_core\Service\RequestStateManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Form to create RTM or SOAT service requests with live rate calculation.
 */
final class ServiceRequestCreateForm extends FormBase {

  public function __construct(
    protected EntityTypeManagerInterface $entityTypeManager,
    protected OrganizationContextInterface $organizationContext,
    protected RateCalculatorManager $rateCalculatorManager,
    protected CreditQuotaService $creditQuotaService,
    protected RequestNumberGenerator $requestNumberGenerator,
    protected RequestStateManager $requestStateManager,
    protected PaymentCheckoutService $paymentCheckout,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('rtm_core.organization_context'),
      $container->get('plugin.manager.rtm_rate_calculator'),
      $container->get('rtm_core.credit_quota'),
      $container->get('rtm_core.request_number_generator'),
      $container->get('rtm_core.request_state_manager'),
      $container->get('rtm_core.payment_checkout'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_core_service_request_create_form';
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form render array.
   */
  public function buildForm(array $form, FormStateInterface $form_state, string $tipo = 'rtm'): array {
    $requestType = $this->entityTypeManager->getStorage('service_request_type')->load($tipo);
    if (!$requestType instanceof ServiceRequestTypeInterface) {
      throw new NotFoundHttpException();
    }

    $form_state->set('request_type_id', $tipo);
    $userCda = $this->organizationContext->getCurrentCda();

    $form['service_header'] = [
      '#markup' => '<h2>' . $this->t('Nueva solicitud: @label', ['@label' => $requestType->label()]) . '</h2>',
    ];

    if ($userCda !== NULL) {
      $form['cda_id'] = [
        '#type' => 'value',
        '#value' => (int) $userCda->id(),
      ];
      $form['cda_display'] = [
        '#type' => 'item',
        '#title' => $this->t('Organización CDA'),
        '#markup' => htmlspecialchars($userCda->getName(), ENT_QUOTES, 'UTF-8'),
      ];
    }
    else {
      $cdaOptions = $this->getActiveCdaOptions();
      $form['cda_id'] = [
        '#type' => 'select',
        '#title' => $this->t('Organización CDA'),
        '#options' => $cdaOptions,
        '#required' => TRUE,
        '#empty_option' => $this->t('- Seleccionar CDA -'),
      ];
    }

    $selectedCda = $this->resolveSelectedCda($form_state, $userCda);
    if ($selectedCda !== NULL && $this->currentUser()->hasPermission('use payment mode pago_7_dias')) {
      $available = $this->creditQuotaService->getAvailableCredit($selectedCda);
      $limit = (float) $selectedCda->getCreditLimit();
      $form['credit_quota_banner'] = [
        '#markup' => '<div class="messages messages--status">' . $this->t('Cupo disponible a 7 días: $@avail de $@limit COP', [
          '@avail' => number_format($available, 0, ',', '.'),
          '@limit' => number_format($limit, 0, ',', '.'),
        ]) . '</div>',
      ];
    }

    $paymentModeOptions = $this->getAllowedPaymentModeOptions($requestType);
    if ($paymentModeOptions === []) {
      $form['no_payment_modes'] = [
        '#markup' => '<div class="messages messages--error">' . $this->t('No tienes ningún modo de pago habilitado para crear solicitudes de este tipo.') . '</div>',
      ];
    }

    if (count($paymentModeOptions) === 1) {
      $form['payment_mode'] = [
        '#type' => 'value',
        '#value' => (string) array_key_first($paymentModeOptions),
      ];
    }
    else {
      $form['payment_mode'] = [
        '#type' => 'radios',
        '#title' => $this->t('Modo de pago'),
        '#options' => $paymentModeOptions,
        '#default_value' => $paymentModeOptions !== [] ? array_key_first($paymentModeOptions) : NULL,
        '#required' => TRUE,
        '#access' => $paymentModeOptions !== [],
      ];
    }

    $form['vehicle'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Datos del vehículo y servicio'),
    ];

    $form['vehicle']['vehicle_plate'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Placa'),
      '#maxlength' => 6,
      '#required' => TRUE,
      '#description' => $this->t('5 o 6 caracteres alfanuméricos sin espacios ni guiones (ej. ABC123).'),
    ];

    $rateAjax = [
      'callback' => '::updateRatePreviewAjax',
      'wrapper' => 'rtm-rate-preview-wrapper',
      'event' => 'change',
    ];

    if ($tipo === 'rtm') {
      $form['vehicle']['vehicle_class'] = [
        '#type' => 'select',
        '#title' => $this->t('Tipo de vehículo'),
        '#options' => $this->getVehicleTypeOptions($tipo),
        '#empty_option' => $this->t('- Seleccionar tipo de vehículo -'),
        '#required' => TRUE,
        '#ajax' => $rateAjax,
      ];

      $form['vehicle']['scheduled_date'] = [
        '#type' => 'date',
        '#title' => $this->t('Fecha programada RTM'),
        '#required' => TRUE,
        '#default_value' => date('Y-m-d'),
      ];
    }
    elseif ($tipo === 'soat') {
      $form['vehicle']['policy_start_date'] = [
        '#type' => 'date',
        '#title' => $this->t('Inicio de vigencia de la póliza'),
        '#required' => TRUE,
        '#default_value' => date('Y-m-d'),
      ];

      $form['vehicle']['soat_category'] = [
        '#type' => 'select',
        '#title' => $this->t('Categoría SOAT'),
        '#options' => SoatRateInterface::CATEGORIES,
        '#empty_option' => $this->t('- Seleccionar categoría -'),
        '#required' => TRUE,
        '#ajax' => $rateAjax,
      ];

      $form['vehicle']['vehicle_use'] = [
        '#type' => 'select',
        '#title' => $this->t('Tipo de servicio'),
        '#options' => SoatRateInterface::SERVICE_TYPES,
        '#default_value' => 'particular',
        '#required' => TRUE,
        '#ajax' => $rateAjax,
      ];

      $form['vehicle']['vehicle_model_year'] = [
        '#type' => 'number',
        '#title' => $this->t('Año del modelo'),
        '#min' => 1950,
        '#max' => ((int) date('Y')) + 1,
        '#default_value' => date('Y'),
        '#required' => TRUE,
        '#ajax' => $rateAjax,
      ];

      $form['vehicle']['vehicle_cc'] = [
        '#type' => 'number',
        '#title' => $this->t('Cilindraje (c.c.)'),
        '#min' => 1,
        '#ajax' => $rateAjax,
        '#states' => [
          'visible' => [
            ':input[name="soat_category"]' => [
              ['value' => 'ciclomotor'],
              ['value' => 'motos'],
              ['value' => 'camperos_camionetas'],
              ['value' => 'autos_familiares'],
              ['value' => 'pasajeros_6_omas'],
              ['value' => 'autos_negocios_taxis'],
            ],
          ],
        ],
      ];

      $form['vehicle']['passenger_capacity'] = [
        '#type' => 'number',
        '#title' => $this->t('Capacidad de pasajeros'),
        '#min' => 1,
        '#ajax' => $rateAjax,
        '#states' => [
          'visible' => [
            ':input[name="soat_category"]' => [
              ['value' => 'pasajeros_6_omas'],
              ['value' => 'publico_urbano'],
              ['value' => 'publico_intermunicipal'],
            ],
          ],
        ],
      ];

      $form['vehicle']['tonnage'] = [
        '#type' => 'number',
        '#title' => $this->t('Tonelaje (t)'),
        '#step' => '0.01',
        '#min' => 0.01,
        '#ajax' => $rateAjax,
        '#states' => [
          'visible' => [
            ':input[name="soat_category"]' => ['value' => 'carga_mixto'],
          ],
        ],
      ];
    }

    $form['rate_preview'] = [
      '#type' => 'container',
      '#attributes' => ['id' => 'rtm-rate-preview-wrapper'],
      'content' => $this->buildRatePreviewElement($requestType, $form_state),
    ];

    $form['holder'] = [
      '#type' => 'fieldset',
      '#title' => $this->t('Datos del titular'),
    ];

    $form['holder']['holder_doc_type'] = [
      '#type' => 'select',
      '#title' => $this->t('Tipo de documento'),
      '#options' => ServiceRequestInterface::DOC_TYPES,
      '#default_value' => 'CC',
      '#required' => TRUE,
    ];

    $form['holder']['holder_doc_number'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Número de documento'),
      '#maxlength' => 32,
      '#required' => TRUE,
    ];

    $form['holder']['holder_name'] = [
      '#type' => 'textfield',
      '#title' => $this->t('Nombre completo / Razón social'),
      '#maxlength' => 255,
      '#required' => TRUE,
    ];

    $form['holder']['holder_email'] = [
      '#type' => 'email',
      '#title' => $this->t('Correo electrónico'),
      '#required' => TRUE,
    ];

    $form['holder']['holder_phone'] = [
      '#type' => 'tel',
      '#title' => $this->t('Teléfono / Celular'),
      '#required' => TRUE,
    ];

    $form['notes'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Observaciones'),
      '#required' => FALSE,
    ];

    $form['actions'] = ['#type' => 'actions'];
    $form['actions']['submit'] = [
      '#type' => 'submit',
      '#value' => $this->t('Crear solicitud'),
      '#button_type' => 'primary',
      '#disabled' => $paymentModeOptions === [],
    ];

    return $form;
  }

  /**
   * AJAX callback returning the recalculated rate container.
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The rate preview container.
   */
  public function updateRatePreviewAjax(array &$form, FormStateInterface $form_state): array {
    /** @var array<string, mixed> $preview */
    $preview = $form['rate_preview'] ?? [];
    return $preview;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   */
  public function validateForm(array &$form, FormStateInterface $form_state): void {
    $tipo = (string) $form_state->get('request_type_id');
    $requestType = $this->entityTypeManager->getStorage('service_request_type')->load($tipo);
    if (!$requestType instanceof ServiceRequestTypeInterface) {
      $form_state->setErrorByName('', $this->t('Tipo de solicitud inválido.'));
      return;
    }

    // Re-verify payment mode against both bundle config and user permissions.
    $submittedMode = (string) ($form_state->getUserInput()['payment_mode'] ?? $form_state->getValue('payment_mode', ''));
    if ($submittedMode === '' || !$requestType->allowsPaymentMode($submittedMode) || !$this->currentUser()->hasPermission('use payment mode ' . $submittedMode)) {
      $form_state->setErrorByName('payment_mode', $this->t('El modo de pago seleccionado no está permitido para tu cuenta o tipo de solicitud.'));
      return;
    }

    $plate = strtoupper(trim((string) $form_state->getValue('vehicle_plate', '')));
    if (!preg_match('/^[A-Z0-9]{5,6}$/', $plate)) {
      $form_state->setErrorByName('vehicle_plate', $this->t('La placa debe tener 5 o 6 caracteres alfanuméricos sin espacios ni guiones.'));
    }

    $cda = $this->resolveSelectedCda($form_state, $this->organizationContext->getCurrentCda());
    if (!$cda instanceof RtmCdaInterface || !$cda->isActive()) {
      $form_state->setErrorByName('cda_id', $this->t('Debes asociar una organización CDA activa.'));
      return;
    }

    try {
      $rateResult = $this->computeRate($requestType, $form_state);
    }
    catch (\Throwable $e) {
      $form_state->setErrorByName('', $this->t('No fue posible calcular la tarifa: @msg', ['@msg' => $e->getMessage()]));
      return;
    }

    if ($submittedMode === 'pago_7_dias') {
      try {
        $this->creditQuotaService->assertCanUseCredit($cda, (float) $rateResult->amount);
      }
      catch (CreditRuleViolationException $e) {
        $form_state->setErrorByName('payment_mode', $e->getMessage());
        return;
      }
    }

    $form_state->set('resolved_rate', $rateResult);
    $form_state->set('resolved_cda_id', (int) $cda->id());
    $form_state->set('normalized_plate', $plate);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    $tipo = (string) $form_state->get('request_type_id');
    $cdaId = (int) $form_state->get('resolved_cda_id');
    $modeId = (string) $form_state->getValue('payment_mode');
    /** @var \Drupal\rtm_core\RateCalculator\RateResult $rateResult */
    $rateResult = $form_state->get('resolved_rate');

    $initial = $this->requestStateManager->resolveInitialState($modeId);
    $requestNumber = $this->requestNumberGenerator->generate($tipo);

    $values = [
      'type' => $tipo,
      'request_number' => $requestNumber,
      'uid' => (int) $this->currentUser()->id(),
      'cda_id' => $cdaId,
      'payment_mode' => $modeId,
      'status' => $initial['status'],
      'due_date' => $initial['due_date'],
      'amount' => $rateResult->amount,
      'paid_amount' => '0.00',
      'rate_source' => $rateResult->source,
      'rate_reference' => $rateResult->reference,
      'rate_details' => json_encode($rateResult->details, JSON_THROW_ON_ERROR),
      'vehicle_plate' => (string) $form_state->get('normalized_plate'),
      'holder_doc_type' => (string) $form_state->getValue('holder_doc_type'),
      'holder_doc_number' => trim((string) $form_state->getValue('holder_doc_number')),
      'holder_name' => trim((string) $form_state->getValue('holder_name')),
      'holder_email' => trim((string) $form_state->getValue('holder_email')),
      'holder_phone' => trim((string) $form_state->getValue('holder_phone')),
      'notes' => [
        'value' => trim((string) $form_state->getValue('notes', '')),
        'format' => 'plain_text',
      ],
    ];

    if ($tipo === 'rtm') {
      $values['vehicle_class'] = (int) $form_state->getValue('vehicle_class');
      $values['scheduled_date'] = (string) $form_state->getValue('scheduled_date');
    }
    elseif ($tipo === 'soat') {
      $values['policy_start_date'] = (string) $form_state->getValue('policy_start_date');
      $values['vehicle_use'] = (string) $form_state->getValue('vehicle_use');
      $values['soat_category'] = (string) $form_state->getValue('soat_category');
      $values['vehicle_model_year'] = (int) $form_state->getValue('vehicle_model_year');

      $cc = $form_state->getValue('vehicle_cc');
      if (is_numeric($cc) && (int) $cc > 0) {
        $values['vehicle_cc'] = (int) $cc;
      }
      $passengers = $form_state->getValue('passenger_capacity');
      if (is_numeric($passengers) && (int) $passengers > 0) {
        $values['passenger_capacity'] = (int) $passengers;
      }
      $tons = $form_state->getValue('tonnage');
      if (is_numeric($tons) && (float) $tons > 0) {
        $values['tonnage'] = number_format((float) $tons, 2, '.', '');
      }
    }

    $storage = $this->entityTypeManager->getStorage('service_request');
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface $entity */
    $entity = $storage->create($values);
    $entity->setRevisionLogMessage('Solicitud creada en estado ' . $initial['status']);
    $entity->save();

    $this->messenger()->addStatus($this->t('Solicitud @num creada correctamente por valor de $@amount COP.', [
      '@num' => $entity->getRequestNumber(),
      '@amount' => number_format((float) $entity->getAmount(), 0, ',', '.'),
    ]));

    if ($modeId === 'prepago' && $this->currentUser()->hasPermission('pay service_request')) {
      try {
        $payment = $this->paymentCheckout->startGatewayPayment([$entity], $this->currentUser());
        $paymentUrl = $payment->getPaymentUrl();
        if ($paymentUrl !== '') {
          $form_state->setResponse(new TrustedRedirectResponse($paymentUrl));
          return;
        }
      }
      catch (\Throwable $e) {
        $this->messenger()->addWarning($this->t('La solicitud fue creada, pero no pudo iniciarse el enlace de pago automático: @msg', [
          '@msg' => $e->getMessage(),
        ]));
      }
    }

    $form_state->setRedirect('entity.service_request.canonical', ['service_request' => $entity->id()]);
  }

  /**
   * Builds the rate preview render array for the current input values.
   *
   * @return array<string, mixed>
   *   Render array for preview box.
   */
  private function buildRatePreviewElement(ServiceRequestTypeInterface $requestType, FormStateInterface $form_state): array {
    $hasInput = ($requestType->id() === 'rtm' && $form_state->getValue('vehicle_class'))
      || ($requestType->id() === 'soat' && $form_state->getValue('soat_category'));

    if (!$hasInput) {
      return [
        '#markup' => '<div class="messages messages--status">' . $this->t('Selecciona los datos del vehículo para consultar el valor vigente.') . '</div>',
      ];
    }

    try {
      $result = $this->computeRate($requestType, $form_state);
      return [
        '#markup' => '<div class="messages messages--status">' . $this->t('<strong>Valor estimado a congelar:</strong> $@amount COP <small>(@source #@ref)</small>', [
          '@amount' => number_format((float) $result->amount, 0, ',', '.'),
          '@source' => $result->source,
          '@ref' => $result->reference,
        ]) . '</div>',
      ];
    }
    catch (NoRateFoundException | \RuntimeException $e) {
      return [
        '#markup' => '<div class="messages messages--warning">' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</div>',
      ];
    }
  }

  /**
   * Computes the current rate using the bundle's configured RateCalculator.
   */
  private function computeRate(ServiceRequestTypeInterface $requestType, FormStateInterface $form_state): RateResult {
    $calculatorId = $requestType->getRateCalculator();
    /** @var \Drupal\rtm_core\Plugin\RateCalculator\RateCalculatorInterface $calculator */
    $calculator = $this->rateCalculatorManager->createInstance($calculatorId);

    $variables = ['request_type' => (string) $requestType->id()];
    if ($requestType->id() === 'rtm') {
      $variables['vehicle_type'] = $form_state->getValue('vehicle_class');
    }
    elseif ($requestType->id() === 'soat') {
      $variables['category'] = $form_state->getValue('soat_category');
      $variables['service_type'] = $form_state->getValue('vehicle_use');
      $variables['model_year'] = $form_state->getValue('vehicle_model_year');
      $variables['cc'] = $form_state->getValue('vehicle_cc');
      $variables['passengers'] = $form_state->getValue('passenger_capacity');
      $variables['tons'] = $form_state->getValue('tonnage');
    }

    return $calculator->calculate($variables, new \DateTimeImmutable('today'));
  }

  /**
   * Returns sorted payment_mode options allowed by both bundle and user.
   *
   * @return array<string, string>
   *   Options keyed by payment_mode ID.
   */
  private function getAllowedPaymentModeOptions(ServiceRequestTypeInterface $requestType): array {
    $allowedIds = $requestType->getAllowedPaymentModes();
    if ($allowedIds === []) {
      return [];
    }

    /** @var \Drupal\rtm_core\Entity\PaymentModeInterface[] $modes */
    $modes = $this->entityTypeManager->getStorage('payment_mode')->loadMultiple($allowedIds);
    uasort($modes, static fn(PaymentModeInterface $a, PaymentModeInterface $b): int => $a->getWeight() <=> $b->getWeight());

    $options = [];
    foreach ($modes as $mode) {
      if (!$mode->status()) {
        continue;
      }
      $modeId = (string) $mode->id();
      if ($this->currentUser()->hasPermission('use payment mode ' . $modeId)) {
        $options[$modeId] = (string) $mode->label();
      }
    }

    return $options;
  }

  /**
   * Returns vehicle_type term options filtered by service type.
   *
   * @return array<int, string>
   *   Term labels keyed by term ID.
   */
  private function getVehicleTypeOptions(string $serviceType): array {
    $storage = $this->entityTypeManager->getStorage('taxonomy_term');
    $tids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('vid', 'vehicle_type')
      ->sort('weight', 'ASC')
      ->sort('name', 'ASC')
      ->execute();

    $options = [];
    foreach ($storage->loadMultiple($tids) as $term) {
      $appliesTo = (string) ($term->get('applies_to')->value ?? 'ambos');
      if ($appliesTo === 'ambos' || $appliesTo === $serviceType) {
        $options[(int) $term->id()] = (string) $term->label();
      }
    }

    return $options;
  }

  /**
   * Returns active CDA options for global roles creating on behalf of a CDA.
   *
   * @return array<int, string>
   *   CDA labels keyed by entity ID.
   */
  private function getActiveCdaOptions(): array {
    $storage = $this->entityTypeManager->getStorage('rtm_cda');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('status', TRUE)
      ->sort('name', 'ASC')
      ->execute();

    $options = [];
    foreach ($storage->loadMultiple($ids) as $cda) {
      if ($cda instanceof RtmCdaInterface) {
        $options[(int) $cda->id()] = $cda->getName();
      }
    }

    return $options;
  }

  /**
   * Resolves the selected CDA entity from form state or user context.
   */
  private function resolveSelectedCda(FormStateInterface $form_state, ?RtmCdaInterface $userCda): ?RtmCdaInterface {
    if ($userCda !== NULL) {
      return $userCda;
    }

    $cdaId = $form_state->getValue('cda_id');
    if (!is_numeric($cdaId) || (int) $cdaId <= 0) {
      return NULL;
    }

    $cda = $this->entityTypeManager->getStorage('rtm_cda')->load((int) $cdaId);
    return $cda instanceof RtmCdaInterface ? $cda : NULL;
  }

}
