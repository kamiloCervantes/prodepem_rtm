<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\field;

use Drupal\Core\Database\Connection;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\PaymentInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders aggregated links to associated service requests with count.
 */
#[ViewsField('rtm_associated_requests')]
final class AssociatedRequestsField extends FieldPluginBase {

  /**
   * Map of payment ID => list of [id, request_number].
   *
   * @var array<int, array<int, array{id: int, number: string}>>
   */
  protected array $requestsByPayment = [];

  /**
   * Constructs an AssociatedRequestsField plugin.
   *
   * @phpstan-param array<string, mixed> $configuration
   */
  public function __construct(
    array $configuration,
    string $plugin_id,
    mixed $plugin_definition,
    protected Connection $database,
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
      $container->get('database'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function query(): void {
    // Loaded in batch inside preRender() to avoid row duplication.
  }

  /**
   * {@inheritdoc}
   *
   * @phpstan-param array<int, \Drupal\views\ResultRow> $values
   */
  public function preRender(&$values): void {
    $this->requestsByPayment = [];
    $paymentIds = [];
    foreach ($values as $row) {
      $entity = $this->getEntity($row);
      if ($entity instanceof PaymentInterface && $entity->id() !== NULL) {
        $paymentIds[] = (int) $entity->id();
      }
    }
    $paymentIds = array_values(array_unique($paymentIds));
    if ($paymentIds === []) {
      return;
    }

    $query = $this->database->select('payment_item', 'pi');
    $query->innerJoin('service_request', 'sr', 'sr.id = pi.service_request_id');
    $query->fields('pi', ['payment_id']);
    $query->fields('sr', ['id', 'request_number']);
    $query->condition('pi.payment_id', $paymentIds, 'IN');
    $query->orderBy('sr.id', 'ASC');

    foreach ($query->execute() as $record) {
      $payId = (int) $record->payment_id;
      $this->requestsByPayment[$payId][] = [
        'id' => (int) $record->id,
        'number' => (string) $record->request_number,
      ];
    }
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>|string
   *   Render array or empty string.
   */
  public function render(ResultRow $values): array|string {
    $entity = $this->getEntity($values);
    if (!$entity instanceof PaymentInterface || $entity->id() === NULL) {
      return '';
    }
    $items = $this->requestsByPayment[(int) $entity->id()] ?? [];
    if ($items === []) {
      return '—';
    }

    $build = [
      'count' => [
        '#markup' => sprintf('(%d) ', count($items)),
      ],
    ];
    foreach ($items as $idx => $item) {
      $build['req_' . $idx] = [
        '#type' => 'link',
        '#title' => $item['number'],
        '#url' => Url::fromRoute('entity.service_request.canonical', ['service_request' => $item['id']]),
        '#suffix' => ' ',
      ];
    }

    return $build;
  }

}
