<?php

declare(strict_types=1);

namespace Drupal\rtm_core;

use Drupal\Core\Entity\EntityInterface;
use Drupal\Core\Entity\EntityListBuilder;
use Drupal\Core\Entity\EntityStorageInterface;
use Drupal\Core\Entity\EntityTypeInterface;
use Drupal\rtm_core\Entity\RtmCdaInterface;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;

/**
 * Provides a list controller for the RTM CDA entity.
 */
final class RtmCdaListBuilder extends EntityListBuilder {

  /**
   * Constructs a new RtmCdaListBuilder.
   */
  public function __construct(
    EntityTypeInterface $entity_type,
    EntityStorageInterface $storage,
    protected OrganizationContextInterface $organizationContext,
  ) {
    parent::__construct($entity_type, $storage);
  }

  /**
   * {@inheritdoc}
   */
  public static function createInstance(ContainerInterface $container, EntityTypeInterface $entity_type): static {
    return new static(
      $entity_type,
      $container->get('entity_type.manager')->getStorage($entity_type->id()),
      $container->get('rtm_core.organization_context'),
    );
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table header cells.
   */
  public function buildHeader(): array {
    $header['id'] = $this->t('ID');
    $header['name'] = $this->t('Organización CDA');
    $header['nit'] = $this->t('NIT');
    $header['city'] = $this->t('Ciudad');
    $header['users'] = $this->t('Usuarios activos');
    $header['credit_limit'] = $this->t('Cupo 7 días (COP)');
    $header['status'] = $this->t('Estado');
    return $header + parent::buildHeader();
  }

  /**
   * {@inheritdoc}
   *
   * @return array<string, mixed>
   *   Table row cells.
   */
  public function buildRow(EntityInterface $entity): array {
    assert($entity instanceof RtmCdaInterface);
    $activeUsers = $this->organizationContext->countActiveUsers((int) $entity->id());
    $row['id'] = $entity->id();
    $row['name'] = $entity->getName();
    $row['nit'] = $entity->getNit();
    $row['city'] = $entity->getCity() ?: '-';
    $row['users'] = $this->t('@count de @max', [
      '@count' => $activeUsers,
      '@max' => $entity->getMaxUsers(),
    ]);
    $row['credit_limit'] = $entity->isCreditEnabled()
      ? '$' . number_format((float) $entity->getCreditLimit(), 0, ',', '.')
      : $this->t('Deshabilitado');
    $row['status'] = $entity->isActive() ? $this->t('Activo') : $this->t('Inactivo');
    return $row + parent::buildRow($entity);
  }

}
