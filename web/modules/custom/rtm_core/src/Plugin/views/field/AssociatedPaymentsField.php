<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\views\field;

use Drupal\Core\Database\Connection;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\views\Attribute\ViewsField;
use Drupal\views\Plugin\views\field\FieldPluginBase;
use Drupal\views\ResultRow;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Renders aggregated links to associated payments without duplicating rows.
 */
#[ViewsField('rtm_associated_payments')]
final class AssociatedPaymentsField extends FieldPluginBase {

  /**
   * Map of service_request ID => list of [id, payment_number].
   *
   * @var array<int, array<int, array{id: int, number: string}>>
   */
  protected array $paymentsByRequest = [];

  /**
   * Constructs an AssociatedPaymentsField plugin.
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
    $this->paymentsByRequest = [];
    $requestIds = [];
    foreach ($values as $row) {
      $entity = $this->getEntity($row);
      if ($entity instanceof ServiceRequestInterface && $entity->id() !== NULL) {
        $requestIds[] = (int) $entity->id();
      }
    }
    $requestIds = array_values(array_unique($requestIds));
    if ($requestIds === []) {
      return;
    }

    $query = $this->database->select('payment_item', 'pi');
    $query->innerJoin('payment', 'p', 'p.id = pi.payment_id');
    $query->fields('pi', ['service_request_id']);
    $query->fields('p', ['id', 'payment_number']);
    $query->condition('pi.service_request_id', $requestIds, 'IN');
    $query->orderBy('p.id', 'DESC');

    foreach ($query->execute() as $record) {
      $reqId = (int) $record->service_request_id;
      $this->paymentsByRequest[$reqId][] = [
        'id' => (int) $record->id,
        'number' => (string) $record->payment_number,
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
    if (!$entity instanceof ServiceRequestInterface || $entity->id() === NULL) {
      return '';
    }
    $items = $this->paymentsByRequest[(int) $entity->id()] ?? [];
    if ($items === []) {
      return '—';
    }

    $links = [];
    foreach ($items as $idx => $item) {
      $links['pay_' . $idx] = [
        '#type' => 'link',
        '#title' => $item['number'],
        '#url' => Url::fromRoute('entity.payment.canonical', ['payment' => $item['id']]),
        '#suffix' => ' ',
      ];
    }

    return $links;
  }

}
