<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Validates that an organization does not exceed its active user limit.
 */
#[Constraint(
  id: 'OrganizationUserLimit',
  label: new TranslatableMarkup('Límite de usuarios por organización CDA', [], ['context' => 'Validation']),
  type: 'entity:user',
)]
class OrganizationUserLimitConstraint extends SymfonyConstraint {

  /**
   * Violation message when the CDA has reached its active user cap.
   */
  public string $limitReachedMessage = 'La organización @org ya alcanzó el límite máximo de @max usuarios activos.';

}
