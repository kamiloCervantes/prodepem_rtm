<?php

declare(strict_types=1);

namespace Drupal\Tests\rtm_refacil\Kernel;

use Drupal\Core\DependencyInjection\ContainerBuilder;
use Drupal\Core\Lock\DatabaseLockBackend;
use Drupal\KernelTests\KernelTestBase;
use Drupal\key\Entity\Key;
use Drupal\rtm_refacil\Exception\RefacilApiException;
use Drupal\rtm_refacil\Service\RefacilClient;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\Group;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Verifies Bearer token caching and single-retry renewal on 401 responses.
 */
#[Group('rtm_refacil')]
final class RefacilClientTokenRenewalTest extends KernelTestBase {

  /**
   * {@inheritdoc}
   *
   * @var array<int, string>
   */
  protected static $modules = [
    'system',
    'user',
    'field',
    'text',
    'filter',
    'telephone',
    'link',
    'file',
    'options',
    'taxonomy',
    'datetime',
    'views',
    'key',
    'rtm_core',
    'rtm_refacil',
  ];

  /**
   * {@inheritdoc}
   */
  public function register(ContainerBuilder $container): void {
    parent::register($container);
    $container->register('lock', DatabaseLockBackend::class)
      ->addArgument(new Reference('database'));
  }

  /**
   * {@inheritdoc}
   */
  protected function setUp(): void {
    parent::setUp();

    $this->installEntitySchema('user');
    $this->installConfig(['key', 'rtm_refacil']);

    Key::create([
      'id' => 'refacil_user',
      'label' => 'Refacil User',
      'key_type' => 'authentication',
      'key_provider' => 'config',
      'key_provider_settings' => ['key_value' => 'qa_user'],
    ])->save();

    Key::create([
      'id' => 'refacil_pass',
      'label' => 'Refacil Pass',
      'key_type' => 'authentication',
      'key_provider' => 'config',
      'key_provider_settings' => ['key_value' => 'qa_pass'],
    ])->save();

    $this->config('rtm_refacil.settings')
      ->set('environment', 'qa')
      ->set('username_key', 'refacil_user')
      ->set('password_key', 'refacil_pass')
      ->save();
  }

  /**
   * Tests that a 401 invalidates cache, logs in once, and retries once.
   */
  public function testTokenRenewalOn401RetriesOnce(): void {
    $mock = new MockHandler([
      // 1. Initial call with stale cached token fails with 401.
      new Response(401, [], json_encode(['message' => 'Token expired'], JSON_THROW_ON_ERROR)),
      // 2. Refresh login succeeds.
      new Response(200, [], json_encode(['data' => ['token' => 'fresh-jwt-token']], JSON_THROW_ON_ERROR)),
      // 3. Single retry succeeds.
      new Response(200, [], json_encode(['data' => ['status' => 2]], JSON_THROW_ON_ERROR)),
    ]);

    $client = $this->buildClient($mock);

    $this->container->get('state')->set(RefacilClient::STATE_TOKEN_KEY, [
      'token' => 'stale-jwt-token',
      'expires_at' => $this->container->get('datetime.time')->getRequestTime() + 3600,
    ]);

    $result = $client->queryPaymentStatusByReference('TX-123');
    $this->assertSame(200, $result['http_code']);
    $this->assertSame(2, $result['body']['data']['status']);

    $cached = $this->container->get('state')->get(RefacilClient::STATE_TOKEN_KEY);
    $this->assertSame('fresh-jwt-token', $cached['token']);
  }

  /**
   * Tests that a second 401 after refresh stops and throws RefacilApiException.
   */
  public function testDouble401StopsAfterOneRetry(): void {
    $mock = new MockHandler([
      new Response(401, [], json_encode(['message' => 'Expired'], JSON_THROW_ON_ERROR)),
      new Response(200, [], json_encode(['data' => ['token' => 'fresh-jwt-token']], JSON_THROW_ON_ERROR)),
      new Response(401, [], json_encode(['message' => 'Still unauthorized'], JSON_THROW_ON_ERROR)),
    ]);

    $client = $this->buildClient($mock);
    $this->container->get('state')->set(RefacilClient::STATE_TOKEN_KEY, [
      'token' => 'stale-jwt-token',
      'expires_at' => $this->container->get('datetime.time')->getRequestTime() + 3600,
    ]);

    $this->expectException(RefacilApiException::class);
    $client->queryPaymentStatusByReference('TX-401');
  }

  /**
   * Builds a RefacilClient backed by a Guzzle MockHandler.
   */
  private function buildClient(MockHandler $mock): RefacilClient {
    $httpClient = new Client(['handler' => HandlerStack::create($mock)]);
    return new RefacilClient(
      $httpClient,
      $this->container->get('config.factory'),
      $this->container->get('key.repository'),
      $this->container->get('lock'),
      $this->container->get('state'),
      $this->container->get('datetime.time'),
      $this->container->get('logger.channel.rtm_refacil'),
    );
  }

}
