<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\Validation\Constraint;

use Drupal\Core\DependencyInjection\ContainerInjectionInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\user\UserInterface;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\Validator\Constraint;
use Symfony\Component\Validator\ConstraintValidator;

/**
 * Validates the RtmCdaRequiredForRole constraint on user entities.
 */
final class RtmCdaRequiredForRoleConstraintValidator extends ConstraintValidator implements ContainerInjectionInterface {

  private const CDA_ROLES = ['cda_admin', 'cda_colaborador'];

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
  ) {}

  /**
   * {@inheritdoc}
   */
  public static function create(ContainerInterface $container): static {
    return new static(
      $container->get('entity_type.manager'),
    );
  }

  /**
   * {@inheritdoc}
   */
  public function validate(mixed $value, Constraint $constraint): void {
    if (!$value instanceof UserInterface || !$constraint instanceof RtmCdaRequiredForRoleConstraint) {
      return;
    }

    $hasCdaRole = FALSE;
    foreach (self::CDA_ROLES as $roleId) {
      if ($value->hasRole($roleId)) {
        $hasCdaRole = TRUE;
        break;
      }
    }

    if (!$hasCdaRole) {
      return;
    }

    if (!$value->hasField('cda_id') || $value->get('cda_id')->isEmpty()) {
      $this->context->buildViolation($constraint->missingCdaMessage)
        ->atPath('cda_id')
        ->addViolation();
      return;
    }

    $cdaId = $value->get('cda_id')->target_id;
    $cda = $this->entityTypeManager->getStorage('rtm_cda')->load($cdaId);
    if ($cda === NULL) {
      $this->context->buildViolation($constraint->invalidCdaMessage)
        ->atPath('cda_id')
        ->addViolation();
    }
  }

}
