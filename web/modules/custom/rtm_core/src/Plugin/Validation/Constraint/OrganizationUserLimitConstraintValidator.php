<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\RtmCdaInterface;
use Drupal\rtm_core\Service\OrganizationContextInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the OrganizationUserLimit constraint on user entities.
 */
final class OrganizationUserLimitConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly OrganizationContextInterface $organizationContext,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
      $container->get('rtm_core.organization_context'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof UserInterface || !$constraint instanceof OrganizationUserLimitConstraint) {
      return;
    }

    if (!$value->hasField('cda_id') || $value->get('cda_id')->isEmpty()) {
      return;
    }

    // Blocked users do not consume an active organization seat.
    if (!(bool) $value->get('status')->value) {
      return;
    }

    $cdaId = (int) $value->get('cda_id')->target_id;
    $cda = $this->entityTypeManager->getStorage('rtm_cda')->load($cdaId);
    if (!$cda instanceof RtmCdaInterface) {
      return;
    }

    $uid = $value->isNew() ? NULL : (int) $value->id();
    if ($uid !== NULL && $uid > 0) {
      $original = $this->entityTypeManager->getStorage('user')->loadUnchanged($uid);
      if ($original instanceof UserInterface) {
        $wasActive = (bool) $original->get('status')->value;
        $originalCdaId = $original->hasField('cda_id') && !$original->get('cda_id')->isEmpty()
          ? (int) $original->get('cda_id')->target_id
          : NULL;
        // Updating an already-active user within the same CDA does not add a
        // new active seat.
        if ($wasActive && $originalCdaId === $cdaId) {
          return;
        }
      }
    }

    $activeOtherUsers = $this->organizationContext->countActiveUsers($cdaId, $uid);
    if ($activeOtherUsers >= $cda->getMaxUsers()) {
      $this->context->buildViolation($constraint->limitReachedMessage, [
        '@org' => $cda->getName(),
        '@max' => (string) $cda->getMaxUsers(),
      ])
        ->atPath('cda_id')
        ->addViolation();
    }
  }

}
