<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Exception;

/**
 * Exception thrown when no applicable rate is found for the requested service.
 */
class NoRateFoundException extends \RuntimeException {
}
