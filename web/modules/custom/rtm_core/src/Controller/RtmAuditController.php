<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Controller;

use Drupal\Core\Controller\ControllerBase;
use Drupal\Core\Database\Connection;
use Drupal\Core\Database\Query\PagerSelectExtender;
use Drupal\Core\Url;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Displays revision audit trail of service_request status changes.
 */
final class RtmAuditController extends ControllerBase {

  public function __construct(
    private readonly Connection $database,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('database'),
    );
  }

  /**
   * Renders paginated audit log from service_request_revision.
   *
   * @return array<string, mixed>
   *   Render array.
   */
  public function index(): array {
    /** @var \Drupal\Core\Database\Query\PagerSelectExtender $query */
    $query = $this->database->select('service_request_revision', 'srr')
      ->extend(PagerSelectExtender::class);
    $query->leftJoin('users_field_data', 'u', 'u.uid = srr.revision_uid');
    $query->fields('srr', [
      'id',
      'vid',
      'request_number',
      'status',
      'revision_timestamp',
      'revision_log',
    ]);
    $query->addField('u', 'name', 'actor_name');
    $query->orderBy('srr.vid', 'DESC');
    $query->limit(50);

    $rows = [];
    foreach ($query->execute() as $record) {
      $status = (string) $record->status;
      $rows[] = [
        [
          'data' => [
            '#type' => 'link',
            '#title' => (string) $record->request_number,
            '#url' => Url::fromRoute('entity.service_request.canonical', ['service_request' => (int) $record->id]),
          ],
        ],
        (int) $record->vid,
        ServiceRequestInterface::STATUS_LABELS[$status] ?? $status,
        (string) ($record->actor_name ?? 'Sistema'),
        $record->revision_timestamp ? date('Y-m-d H:i:s', (int) $record->revision_timestamp) : '—',
        (string) ($record->revision_log ?? ''),
      ];
    }

    return [
      'table' => [
        '#type' => 'table',
        '#header' => [
          $this->t('N.º solicitud'),
          $this->t('Revisión'),
          $this->t('Estado'),
          $this->t('Usuario'),
          $this->t('Fecha'),
          $this->t('Detalle / Nota'),
        ],
        '#rows' => $rows,
        '#empty' => $this->t('No hay registros de auditoría aún.'),
      ],
      'pager' => [
        '#type' => 'pager',
      ],
    ];
  }

}
