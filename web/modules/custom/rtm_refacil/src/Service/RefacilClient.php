<?php

declare(strict_types=1);

namespace Drupal\rtm_refacil\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Lock\LockBackendInterface;
use Drupal\Core\State\StateInterface;
use Drupal\key\KeyRepositoryInterface;
use Drupal\rtm_refacil\Exception\RefacilApiException;
use GuzzleHttp\ClientInterface;
use GuzzleHttp\Exception\GuzzleException;
use Psr\Log\LoggerInterface;

/**
 * HTTP client for Refácil Pay API 2.0 with locked Bearer token caching.
 */
final class RefacilClient {

  public const BASE_URL_QA = 'https://pay-api.qa.refacil.co';
  public const BASE_URL_PROD = 'https://pay-api.refacil.co';
  public const STATE_TOKEN_KEY = 'rtm_refacil.bearer_token';
  private const AUTH_LOCK_NAME = 'rtm_refacil_auth_login';
  private const DEFAULT_TOKEN_TTL = 6600;

  public function __construct(
    private readonly ClientInterface $httpClient,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly KeyRepositoryInterface $keyRepository,
    private readonly LockBackendInterface $lock,
    private readonly StateInterface $state,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Returns the configured base URL for QA or production.
   */
  public function getBaseUrl(): string {
    $env = (string) ($this->configFactory->get('rtm_refacil.settings')->get('environment') ?: 'qa');
    return $env === 'prod' ? self::BASE_URL_PROD : self::BASE_URL_QA;
  }

  /**
   * Generates a single-use transactional token for payment link creation.
   *
   * @return string
   *   The transactional token for x-transaction-token header.
   */
  public function generateTransactionToken(string $service = '/cash-in/generate/payment-link/token'): string {
    $response = $this->requestWithAuth('POST', '/trx-token/generate', [
      'service' => $service,
    ]);

    $body = $response['body'];
    $token = $body['data']['token'] ?? $body['token'] ?? (is_string($body['data'] ?? NULL) ? $body['data'] : '');
    if (!is_string($token) || $token === '') {
      $this->logger->error('Refácil /trx-token/generate no devolvió un token transaccional válido (HTTP @code).', [
        '@code' => $response['http_code'],
      ]);
      throw new RefacilApiException('Refácil no devolvió un token transaccional válido.', $response['http_code']);
    }

    return $token;
  }

  /**
   * Creates a Refácil payment link using a fresh transactional token.
   *
   * @param array<string, mixed> $payload
   *   Payment link payload.
   *
   * @return array{http_code: int, body: array<string, mixed>}
   *   HTTP code and decoded JSON response.
   */
  public function createPaymentLink(array $payload): array {
    $trxToken = $this->generateTransactionToken('/cash-in/generate/payment-link/token');
    return $this->requestWithAuth(
      'POST',
      '/cash-in/generate/payment-link/token',
      $payload,
      ['x-transaction-token' => $trxToken],
    );
  }

  /**
   * Queries payment status by Refácil reference.
   *
   * @return array{http_code: int, body: array<string, mixed>}
   *   HTTP code and decoded JSON response.
   */
  public function queryPaymentStatusByReference(string $reference): array {
    return $this->requestWithAuth('POST', '/payment/status', [
      'reference' => $reference,
    ]);
  }

  /**
   * Queries payment status by customerReference (reference1 UUID).
   *
   * @return array{http_code: int, body: array<string, mixed>}
   *   HTTP code and decoded JSON response.
   */
  public function queryPaymentStatusByCustomerReference(string $customerReference): array {
    return $this->requestWithAuth('POST', '/payment/customer-reference/status', [
      'customerReference' => $customerReference,
    ]);
  }

  /**
   * Registers the fallback webhook URL in Refácil (/user-webhooks).
   *
   * @return array{http_code: int, body: array<string, mixed>}
   *   HTTP code and decoded JSON response.
   */
  public function registerUserWebhook(string $webhookUrl, int $webhookTypeId = 1): array {
    return $this->requestWithAuth('POST', '/user-webhooks', [
      'url' => $webhookUrl,
      'webhookTypeId' => $webhookTypeId,
    ]);
  }

  /**
   * Retrieves a Key entity secret value by config key name.
   */
  public function getKeySecret(string $configKey): string {
    $keyId = (string) ($this->configFactory->get('rtm_refacil.settings')->get($configKey) ?: '');
    if ($keyId === '') {
      return '';
    }
    $key = $this->keyRepository->getKey($keyId);
    if ($key === NULL) {
      return '';
    }
    $value = $key->getKeyValue();
    return is_string($value) ? $value : '';
  }

  /**
   * Executes an authenticated JSON request with a single 401/403 retry.
   *
   * @param string $method
   *   HTTP method.
   * @param string $path
   *   API path starting with /.
   * @param array<string, mixed> $jsonBody
   *   JSON payload.
   * @param array<string, string> $extraHeaders
   *   Additional request headers.
   *
   * @return array{http_code: int, body: array<string, mixed>}
   *   HTTP status code and decoded JSON body.
   */
  public function requestWithAuth(string $method, string $path, array $jsonBody, array $extraHeaders = []): array {
    $token = $this->getBearerToken(FALSE);
    $result = $this->sendJson($method, $path, $jsonBody, $token, $extraHeaders);

    if ($result['http_code'] === 401 || $result['http_code'] === 403) {
      $this->logger->warning('Refácil respondió @code en @path; renovando token Bearer para un reintento.', [
        '@code' => $result['http_code'],
        '@path' => $path,
      ]);
      $this->state->delete(self::STATE_TOKEN_KEY);
      $token = $this->getBearerToken(TRUE);
      $result = $this->sendJson($method, $path, $jsonBody, $token, $extraHeaders);
    }

    if ($result['http_code'] < 200 || $result['http_code'] >= 300) {
      $errorMsg = $result['body']['message'] ?? $result['body']['error'] ?? 'Error HTTP ' . $result['http_code'];
      if (is_array($errorMsg)) {
        $errorMsg = json_encode($errorMsg, JSON_UNESCAPED_UNICODE) ?: 'Error en pasarela';
      }
      $this->logger->error('Error Refácil en @path (HTTP @code): @msg', [
        '@path' => $path,
        '@code' => $result['http_code'],
        '@msg' => (string) $errorMsg,
      ]);
      throw new RefacilApiException(
        sprintf('Refácil API (%s) devolvió HTTP %d: %s', $path, $result['http_code'], (string) $errorMsg),
        $result['http_code'],
      );
    }

    return $result;
  }

  /**
   * Returns a cached Bearer token or refreshes it under a lock.
   */
  public function getBearerToken(bool $forceRefresh = FALSE): string {
    $now = $this->time->getRequestTime();
    if (!$forceRefresh) {
      $cached = $this->getValidCachedToken($now);
      if ($cached !== NULL) {
        return $cached;
      }
    }

    $acquired = $this->lock->acquire(self::AUTH_LOCK_NAME, 15.0);
    if (!$acquired) {
      $this->lock->wait(self::AUTH_LOCK_NAME, 15);
      $cached = $this->getValidCachedToken($this->time->getRequestTime());
      if ($cached !== NULL) {
        return $cached;
      }
      if (!$this->lock->acquire(self::AUTH_LOCK_NAME, 15.0)) {
        throw new RefacilApiException('No se pudo adquirir el bloqueo para autenticar contra Refácil.');
      }
    }

    try {
      if (!$forceRefresh) {
        $cached = $this->getValidCachedToken($this->time->getRequestTime());
        if ($cached !== NULL) {
          return $cached;
        }
      }

      return $this->performLogin();
    }
    finally {
      $this->lock->release(self::AUTH_LOCK_NAME);
    }
  }

  /**
   * Returns cached Bearer token if present and not expired.
   */
  private function getValidCachedToken(int $now): ?string {
    $cached = $this->state->get(self::STATE_TOKEN_KEY);
    if (is_array($cached)
      && isset($cached['token'], $cached['expires_at'])
      && is_string($cached['token'])
      && $cached['token'] !== ''
      && (int) $cached['expires_at'] > $now) {
      return $cached['token'];
    }
    return NULL;
  }

  /**
   * Calls POST /auth/login and stores the token in State without logging it.
   */
  private function performLogin(): string {
    $username = $this->getKeySecret('username_key');
    $password = $this->getKeySecret('password_key');

    if ($username === '' || $password === '') {
      $this->logger->error('Credenciales de Refácil (username_key / password_key) no configuradas en Key.');
      throw new RefacilApiException('Las credenciales de Refácil no están configuradas en el módulo Key.');
    }

    $result = $this->sendJson('POST', '/auth/login', [
      'username' => $username,
      'password' => $password,
    ]);

    if ($result['http_code'] < 200 || $result['http_code'] >= 300) {
      $this->logger->error('Fallo de autenticación en Refácil /auth/login (HTTP @code).', [
        '@code' => $result['http_code'],
      ]);
      throw new RefacilApiException(
        sprintf('Fallo de autenticación Refácil (HTTP %d).', $result['http_code']),
        $result['http_code'],
      );
    }

    $body = $result['body'];
    $token = $body['data']['token'] ?? $body['token'] ?? $body['access_token'] ?? '';
    if (!is_string($token) || $token === '') {
      $this->logger->error('Refácil /auth/login no devolvió un token Bearer.');
      throw new RefacilApiException('Refácil /auth/login no devolvió un token Bearer.', $result['http_code']);
    }

    $ttl = (int) ($this->configFactory->get('rtm_refacil.settings')->get('token_ttl_seconds') ?: self::DEFAULT_TOKEN_TTL);
    if ($ttl < 60) {
      $ttl = self::DEFAULT_TOKEN_TTL;
    }

    $this->state->set(self::STATE_TOKEN_KEY, [
      'token' => $token,
      'expires_at' => $this->time->getRequestTime() + $ttl,
    ]);

    return $token;
  }

  /**
   * Performs the low-level HTTP JSON request via Guzzle.
   *
   * @param string $method
   *   HTTP method.
   * @param string $path
   *   API path.
   * @param array<string, mixed> $jsonBody
   *   JSON payload.
   * @param string|null $bearerToken
   *   Optional Bearer token.
   * @param array<string, string> $extraHeaders
   *   Additional headers.
   *
   * @return array{http_code: int, body: array<string, mixed>}
   *   Response HTTP code and decoded JSON array.
   */
  private function sendJson(
    string $method,
    string $path,
    array $jsonBody,
    ?string $bearerToken = NULL,
    array $extraHeaders = [],
  ): array {
    $url = rtrim($this->getBaseUrl(), '/') . $path;
    $headers = [
      'Accept' => 'application/json',
      'Content-Type' => 'application/json',
    ] + $extraHeaders;

    if ($bearerToken !== NULL && $bearerToken !== '') {
      $headers['Authorization'] = 'Bearer ' . $bearerToken;
    }

    try {
      $response = $this->httpClient->request($method, $url, [
        'headers' => $headers,
        'json' => $jsonBody,
        'http_errors' => FALSE,
        'timeout' => 30,
      ]);
    }
    catch (GuzzleException $e) {
      $this->logger->error('Error de red comunicando con Refácil en @path: @msg', [
        '@path' => $path,
        '@msg' => $e->getMessage(),
      ]);
      throw new RefacilApiException('Error de conexión con Refácil: ' . $e->getMessage(), 0, $e);
    }

    $httpCode = $response->getStatusCode();
    $rawBody = (string) $response->getBody();
    $decoded = [];
    if ($rawBody !== '') {
      try {
        $json = json_decode($rawBody, TRUE, 512, JSON_THROW_ON_ERROR);
        if (is_array($json)) {
          $decoded = $json;
        }
      }
      catch (\JsonException) {
        $decoded = ['raw' => $rawBody];
      }
    }

    return [
      'http_code' => $httpCode,
      'body' => $decoded,
    ];
  }

}
