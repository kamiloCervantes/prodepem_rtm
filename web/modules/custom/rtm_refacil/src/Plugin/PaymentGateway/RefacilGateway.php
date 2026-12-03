<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Plugin\PaymentGateway;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Plugin\ContainerFactoryPluginInterface;
use Drupal\Core\Plugin\PluginBase;
use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Url;
use Drupal\rtm_core\Attribute\PaymentGateway;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\rtm_core\Entity\PaymentTransactionInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\PaymentGateway\GatewayLinkResult;
use Drupal\rtm_core\PaymentGateway\GatewayStatusResult;
use Drupal\rtm_core\PaymentGateway\PaymentGatewayInterface;
use Drupal\rtm_refacil\Exception\RefacilApiException;
use Drupal\rtm_refacil\Service\RefacilClient;
use Drupal\rtm_refacil\Service\RefacilStatusMapper;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Refácil Pay API 2.0 payment gateway plugin.
 */
#[PaymentGateway(
  id: 'refacil',
  label: new TranslatableMarkup('Refácil Pay API 2.0'),
)]
final class RefacilGateway extends PluginBase implements PaymentGatewayInterface, ContainerFactoryPluginInterface {

  /**
   * Constructs a RefacilGateway plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected RefacilClient $refacilClient,
    protected RefacilStatusMapper $statusMapper,
    protected ConfigFactoryInterface $configFactory,
    protected EntityTypeManagerInterface $entityTypeManager,
    protected RequestStack $requestStack,
    protected LoggerInterface $logger,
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
      $container->get('rtm_refacil.client'),
      $container->get('rtm_refacil.status_mapper'),
      $container->get('config.factory'),
      $container->get('entity_type.manager'),
      $container->get('request_stack'),
      $container->get('logger.channel.rtm_refacil'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function createPaymentLink(PaymentInterface $payment, array $requests, array $options = []): GatewayLinkResult {
    $config = $this->configFactory->get('rtm_refacil.settings');
    $reference1 = substr($payment->getGatewayReference(), 0, 36);
    $expiresIn = (int) ($config->get('expires_in') ?: 60);

    $returnUrl = is_string($options['return_url'] ?? NULL) && $options['return_url'] !== ''
      ? $options['return_url']
      : Url::fromRoute('rtm_core.payment_return', ['payment' => $payment->id()], ['absolute' => TRUE])->toString();

    $webhookUrl = is_string($options['webhook_url'] ?? NULL) && $options['webhook_url'] !== ''
      ? $options['webhook_url']
      : Url::fromRoute('rtm_refacil.webhook', [], ['absolute' => TRUE])->toString();

    $httpRequest = $this->requestStack->getCurrentRequest();
    $payerIp = is_string($options['payer_ip'] ?? NULL) && $options['payer_ip'] !== ''
      ? $options['payer_ip']
      : ($httpRequest?->getClientIp() ?: '127.0.0.1');
    $urlCommerce = is_string($options['url_commerce'] ?? NULL) && $options['url_commerce'] !== ''
      ? $options['url_commerce']
      : ($httpRequest?->getSchemeAndHttpHost() ?: 'https://prodepem.com');

    $firstRequest = reset($requests);
    $payerName = 'Cliente PRODEPEM';
    $payerDoc = (string) ($payment->getCdaId() ?? $payment->getOwnerId() ?? '0');
    if ($firstRequest instanceof ServiceRequestInterface) {
      if ($firstRequest->getHolderName() !== '') {
        $payerName = $firstRequest->getHolderName();
      }
      if ($firstRequest->hasField('doc_number') && !$firstRequest->get('doc_number')->isEmpty()) {
        $payerDoc = (string) $firstRequest->get('doc_number')->value;
      }
    }

    $requestCount = count($requests);
    $description = $requestCount === 1 && $firstRequest instanceof ServiceRequestInterface
      ? sprintf('Pago %s (%s)', $payment->getPaymentNumber(), $firstRequest->getRequestNumber())
      : sprintf('Pago %s (%d solicitudes)', $payment->getPaymentNumber(), $requestCount);

    $payload = [
      'amount' => round((float) $payment->getTotalAmount(), 2),
      'reference1' => $reference1,
      'expiresIn' => $expiresIn,
      'returnUrl' => $returnUrl,
      'showSummary' => FALSE,
      'webhookUrl' => $webhookUrl,
      'userMetadata' => [
        'identifier' => (string) ($payment->getCdaId() ?? $payment->getOwnerId() ?? 'rtm'),
        'ip' => $payerIp,
        'urlCommerce' => $urlCommerce,
      ],
      'reference2' => [
        'Label' => [
          'name' => $payerName,
          'document' => $payerDoc,
          'description' => $description,
        ],
      ],
    ];

    $brandId = trim((string) ($config->get('brand_id') ?? ''));
    if ($brandId !== '') {
      $payload['brandId'] = $brandId;
    }

    $response = $this->refacilClient->createPaymentLink($payload);
    $body = $response['body'];
    $data = is_array($body['data'] ?? NULL) ? $body['data'] : $body;

    $paymentUrl = (string) ($data['url'] ?? '');
    $transactionId = (string) ($data['reference'] ?? $data['referenceKey'] ?? $data['referenceId'] ?? '');

    if ($paymentUrl === '') {
      $this->logger->error('Refácil no devolvió URL de pago para @num.', [
        '@num' => $payment->getPaymentNumber(),
      ]);
      throw new RefacilApiException('Refácil no devolvió una URL de pago válida.', $response['http_code']);
    }

    $sanitizedResponse = $this->sanitizePayload($body);
    $this->entityTypeManager->getStorage('payment_transaction')->create([
      'payment_id' => $payment->id(),
      'operation' => PaymentTransactionInterface::OP_CREATE,
      'request_payload' => json_encode($this->sanitizePayload($payload), JSON_THROW_ON_ERROR),
      'response_payload' => json_encode($sanitizedResponse, JSON_THROW_ON_ERROR),
      'gateway_status' => 'created',
      'http_code' => $response['http_code'],
    ])->save();

    return new GatewayLinkResult(
      paymentUrl: $paymentUrl,
      transactionId: $transactionId,
      gatewayReference: $reference1,
      rawResponse: $sanitizedResponse,
      httpCode: $response['http_code'],
    );
  }

  /**
   * {@inheritdoc}
   */
  public function queryStatus(PaymentInterface $payment): GatewayStatusResult {
    $gatewayTxId = $payment->getGatewayTransactionId();
    if ($gatewayTxId !== '') {
      $requestPayload = ['reference' => $gatewayTxId];
      $response = $this->refacilClient->queryPaymentStatusByReference($gatewayTxId);
    }
    else {
      $customerRef = $payment->getGatewayReference();
      $requestPayload = ['customerReference' => $customerRef];
      $response = $this->refacilClient->queryPaymentStatusByCustomerReference($customerRef);
    }

    $body = $response['body'];
    $data = is_array($body['data'] ?? NULL) ? $body['data'] : $body;

    $rawStatus = $data['status'] ?? 1;
    $mappedStatus = $this->statusMapper->map(is_int($rawStatus) || is_string($rawStatus) ? $rawStatus : 1);

    $txId = (string) ($data['reference'] ?? $data['referenceKey'] ?? $data['referenceId'] ?? $gatewayTxId);
    $realAmount = $this->formatDecimal($data['realAmount'] ?? $data['amount'] ?? 0);
    $gatewayCost = $this->formatDecimal($data['cost'] ?? 0);
    $netAmount = $this->formatDecimal($data['amount'] ?? 0);

    $sanitizedResponse = $this->sanitizePayload($body);
    $this->entityTypeManager->getStorage('payment_transaction')->create([
      'payment_id' => $payment->id(),
      'operation' => PaymentTransactionInterface::OP_QUERY,
      'request_payload' => json_encode($requestPayload, JSON_THROW_ON_ERROR),
      'response_payload' => json_encode($sanitizedResponse, JSON_THROW_ON_ERROR),
      'gateway_status' => (string) $rawStatus,
      'http_code' => $response['http_code'],
    ])->save();

    return new GatewayStatusResult(
      mappedStatus: $mappedStatus,
      gatewayStatus: (string) $rawStatus,
      transactionId: $txId,
      realAmount: $realAmount,
      gatewayCost: $gatewayCost,
      netAmount: $netAmount,
      rawResponse: $sanitizedResponse,
      httpCode: $response['http_code'],
    );
  }

  /**
   * Strips sensitive keys from payloads before persisting to database.
   *
   * @param array<string, mixed> $payload
   *   Raw payload array.
   *
   * @return array<string, mixed>
   *   Sanitized payload.
   */
  private function sanitizePayload(array $payload): array {
    unset($payload['token'], $payload['access_token'], $payload['password'], $payload['sign'], $payload['hashKey']);
    return $payload;
  }

  /**
   * Formats a numeric value to 2-decimal string.
   */
  private function formatDecimal(mixed $value): string {
    return is_numeric($value) ? number_format((float) $value, 2, '.', '') : '0.00';
  }

}
