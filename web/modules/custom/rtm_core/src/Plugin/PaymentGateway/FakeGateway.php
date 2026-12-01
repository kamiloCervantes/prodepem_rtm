<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\PaymentGateway;

use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\State\StateInterface;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\rtm_core\Attribute\PaymentGateway;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\PaymentTransactionInterface;
use Drupal\rtm_core\PaymentGateway\GatewayLinkResult;
use Drupal\rtm_core\PaymentGateway\GatewayStatusResult;
use Drupal\rtm_core\PaymentGateway\PaymentGatewayInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Development/testing payment gateway that simulates checkout outcomes.
 */
#[PaymentGateway(
  id: 'fake',
  label: new TranslatableMarkup('Pasarela simulada (FakeGateway)'),
)]
final class FakeGateway extends PluginBase implements PaymentGatewayInterface, ContainerFactoryPluginInterface {

  public const STATE_OUTCOME_KEY = 'rtm_core.fake_gateway.outcome';

  /**
   * Constructs a FakeGateway plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected StateInterface $state,
    protected EntityTypeManagerInterface $entityTypeManager,
  ) {
    parent::__construct($configuration, $plugin_id, $plugin_definition);
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public static function create(ContainerInterface $container, array $configuration, $plugin_id, $plugin_definition): static {
    return new static(
      $configuration,
      $plugin_id,
      $plugin_definition,
      $container->get('state'),
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function createPaymentLink(PaymentInterface $payment, array $requests, array $options = []): GatewayLinkResult {
    $txId = 'FAKE-' . $payment->getGatewayReference();
    $checkoutUrl = Url::fromRoute('rtm_core.fake_gateway_checkout', [
      'payment' => $payment->id(),
    ], ['absolute' => TRUE])->toString();

    $response = [
      'simulated' => TRUE,
      'transaction_id' => $txId,
      'checkout_url' => $checkoutUrl,
    ];

    $this->entityTypeManager->getStorage('payment_transaction')->create([
      'payment_id' => $payment->id(),
      'operation' => PaymentTransactionInterface::OP_CREATE,
      'request_payload' => json_encode([
        'amount' => $payment->getTotalAmount(),
        'reference1' => $payment->getGatewayReference(),
      ], JSON_THROW_ON_ERROR),
      'response_payload' => json_encode($response, JSON_THROW_ON_ERROR),
      'gateway_status' => 'created',
      'http_code' => 200,
    ])->save();

    return new GatewayLinkResult(
      paymentUrl: $checkoutUrl,
      transactionId: $txId,
      gatewayReference: $payment->getGatewayReference(),
      rawResponse: $response,
      httpCode: 200,
    );
  }

  /**
   * {@inheritdoc}
   */
  public function queryStatus(PaymentInterface $payment): GatewayStatusResult {
    $configured = (string) $this->state->get(self::STATE_OUTCOME_KEY, PaymentInterface::STATUS_APROBADO);
    $mapped = in_array($configured, [
      PaymentInterface::STATUS_APROBADO,
      PaymentInterface::STATUS_RECHAZADO,
      PaymentInterface::STATUS_EXPIRADO,
      PaymentInterface::STATUS_EN_REVISION,
      PaymentInterface::STATUS_EN_PROCESO,
    ], TRUE) ? $configured : PaymentInterface::STATUS_APROBADO;

    $total = (float) $payment->getTotalAmount();
    $realAmount = $mapped === PaymentInterface::STATUS_EN_REVISION
      ? number_format(max(0.0, $total - 1000.0), 2, '.', '')
      : number_format($total, 2, '.', '');
    $cost = $mapped === PaymentInterface::STATUS_APROBADO ? '1500.00' : '0.00';
    $net = $mapped === PaymentInterface::STATUS_APROBADO
      ? number_format(max(0.0, $total - 1500.0), 2, '.', '')
      : '0.00';

    $payload = [
      'simulated' => TRUE,
      'status' => $mapped,
      'realAmount' => $realAmount,
      'cost' => $cost,
    ];

    $this->entityTypeManager->getStorage('payment_transaction')->create([
      'payment_id' => $payment->id(),
      'operation' => PaymentTransactionInterface::OP_QUERY,
      'request_payload' => json_encode(['reference' => $payment->getGatewayReference()], JSON_THROW_ON_ERROR),
      'response_payload' => json_encode($payload, JSON_THROW_ON_ERROR),
      'gateway_status' => $mapped,
      'http_code' => 200,
    ])->save();

    return new GatewayStatusResult(
      mappedStatus: $mapped,
      gatewayStatus: $mapped,
      transactionId: $payment->getGatewayTransactionId() ?: 'FAKE-' . $payment->getGatewayReference(),
      realAmount: $realAmount,
      gatewayCost: $cost,
      netAmount: $net,
      rawResponse: $payload,
      httpCode: 200,
    );
  }

}
