<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Form;

use Drupal\Core\Form\ConfirmFormBase;
use Drupal\Core\Form\FormStateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Service\RequestStateManager;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * Confirmation form with optional revision note for status transitions.
 */
final class ServiceRequestTransitionForm extends ConfirmFormBase {

  /**
   * The target service request entity.
   */
  protected ?ServiceRequestInterface $serviceRequest = NULL;

  /**
   * The target status key.
   */
  protected string $targetStatus = '';

  public function __construct(
    protected RequestStateManager $requestStateManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('rtm_core.request_state_manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function getFormId(): string {
    return 'rtm_core_service_request_transition_form';
  }

  /**
   * {@inheritdoc}
   */
  public function getQuestion(): TranslatableMarkup {
    $number = $this->serviceRequest?->getRequestNumber() ?? '';
    $statusLabel = ServiceRequestInterface::STATUS_LABELS[$this->targetStatus] ?? $this->targetStatus;
    return $this->t('¿Confirmar el cambio de estado de la solicitud @num a "@status"?', [
      '@num' => $number,
      '@status' => $statusLabel,
    ]);
  }

  /**
   * {@inheritdoc}
   */
  public function getCancelUrl(): Url {
    if ($this->serviceRequest !== NULL) {
      return Url::fromRoute('entity.service_request.canonical', [
        'service_request' => $this->serviceRequest->id(),
      ]);
    }
    return Url::fromRoute('entity.service_request.collection');
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $form
   *
   * @return array<string, mixed>
   *   The form array.
   */
  public function buildForm(array $form, FormStateInterface $form_state, ?ServiceRequestInterface $service_request = NULL, string $target_status = ''): array {
    if ($service_request === NULL || !array_key_exists($target_status, ServiceRequestInterface::STATUS_LABELS)) {
      throw new NotFoundHttpException();
    }

    $this->serviceRequest = $service_request;
    $this->targetStatus = $target_status;

    $form = parent::buildForm($form, $form_state);
    $form['note'] = [
      '#type' => 'textarea',
      '#title' => $this->t('Nota de avance u observación (opcional)'),
      '#rows' => 3,
      '#required' => $target_status === ServiceRequestInterface::STATUS_ANULADA,
    ];

    return $form;
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<mixed> $form
   */
  public function submitForm(array &$form, FormStateInterface $form_state): void {
    if ($this->serviceRequest === NULL) {
      return;
    }

    $note = trim((string) $form_state->getValue('note', ''));
    try {
      $this->requestStateManager->transition(
        $this->serviceRequest,
        $this->targetStatus,
        $this->currentUser(),
        $note,
      );
      $this->messenger()->addStatus($this->t('La solicitud @num pasó a estado "@status".', [
        '@num' => $this->serviceRequest->getRequestNumber(),
        '@status' => ServiceRequestInterface::STATUS_LABELS[$this->targetStatus] ?? $this->targetStatus,
      ]));
    }
    catch (\DomainException $e) {
      $this->messenger()->addError($e->getMessage());
    }

    $form_state->setRedirectUrl($this->getCancelUrl());
  }

}
