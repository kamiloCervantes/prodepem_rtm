<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Plugin\Validation\Constraint;

use Drupal\Core\StringTranslation\TranslatableMarkup;
use Drupal\Core\Validation\Attribute\Constraint;
use Symfony\Component\Validator\Constraint as SymfonyConstraint;

/**
 * Requires cda_id for users assigned CDA organization roles.
 */
#[Constraint(
  id: 'RtmCdaRequiredForRole',
  label: new TranslatableMarkup('Organización CDA obligatoria para roles CDA', [], ['context' => 'Validation']),
  type: 'entity:user',
)]
class RtmCdaRequiredForRoleConstraint extends SymfonyConstraint {

  /**
   * Violation message when a CDA user has no organization assigned.
   */
  public string $missingCdaMessage = 'Los usuarios con rol CDA deben tener una organización CDA asignada.';

  /**
   * Violation message when the referenced CDA does not exist.
   */
  public string $invalidCdaMessage = 'La organización CDA seleccionada no existe.';

}
