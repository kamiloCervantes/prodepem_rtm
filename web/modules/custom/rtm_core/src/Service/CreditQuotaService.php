<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\rtm_core\Entity\RtmCdaInterface;
use Drupal\rtm_core\Entity\ServiceRequestInterface;
use Drupal\rtm_core\Exception\CreditRuleViolationException;

/**
 * Evaluates CDA 7-day credit quota consumption and overdue blocks.
 */
final class CreditQuotaService {

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly ConfigFactoryInterface $configFactory,
  ) {}

  /**
   * Calculates used 7-day credit balance for a CDA organization.
   */
  public function getUsedCredit(int $cdaId): float {
    $storage = $this->entityTypeManager->getStorage('service_request');
    $ids = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('cda_id', $cdaId)
      ->condition('payment_mode', 'pago_7_dias')
      ->condition('status', [
        ServiceRequestInterface::STATUS_POR_PAGAR,
        ServiceRequestInterface::STATUS_VENCIDA,
      ], 'IN')
      ->execute();

    if ($ids === []) {
      return 0.0;
    }

    $used = 0.0;
    /** @var \Drupal\rtm_core\Entity\ServiceRequestInterface[] $requests */
    $requests = $storage->loadMultiple($ids);
    foreach ($requests as $request) {
      $balance = (float) $request->getAmount() - (float) $request->getPaidAmount();
      if ($balance > 0) {
        $used += $balance;
      }
    }

    return round($used, 2);
  }

  /**
   * Calculates remaining available credit for a CDA organization.
   */
  public function getAvailableCredit(RtmCdaInterface $cda): float {
    $limit = (float) $cda->getCreditLimit();
    $used = $this->getUsedCredit((int) $cda->id());
    return round(max(0.0, $limit - $used), 2);
  }

  /**
   * Checks whether a CDA currently has any overdue 7-day requests.
   */
  public function hasOverdueRequests(int $cdaId): bool {
    $count = $this->entityTypeManager->getStorage('service_request')
      ->getQuery()
      ->accessCheck(FALSE)
      ->condition('cda_id', $cdaId)
      ->condition('payment_mode', 'pago_7_dias')
      ->condition('status', ServiceRequestInterface::STATUS_VENCIDA)
      ->count()
      ->execute();

    return (int) $count > 0;
  }

  /**
   * Validates credit enabled, overdue block, and available quota.
   *
   * @throws \Drupal\rtm_core\Exception\CreditRuleViolationException
   */
  public function assertCanUseCredit(RtmCdaInterface $cda, float $requestAmount): void {
    if (!$cda->isCreditEnabled()) {
      throw new CreditRuleViolationException('La organización no tiene habilitado el modo Pago a 7 días. Utiliza Prepago como alternativa.');
    }

    $cdaId = (int) $cda->id();
    $blockOnOverdue = (bool) ($this->configFactory->get('rtm_core.settings')->get('block_on_overdue') ?? TRUE);
    if ($blockOnOverdue && $this->hasOverdueRequests($cdaId)) {
      throw new CreditRuleViolationException('Tu organización tiene solicitudes vencidas pendientes. Debes pagarlas para habilitar crédito a 7 días o usar Prepago.');
    }

    $available = $this->getAvailableCredit($cda);
    if (round($requestAmount, 2) > $available) {
      throw new CreditRuleViolationException(sprintf(
        'Cupo insuficiente de crédito a 7 días: disponible $%s, requerido $%s. Puedes usar Prepago como alternativa.',
        number_format($available, 0, ',', '.'),
        number_format($requestAmount, 0, ',', '.'),
      ));
    }
  }

}
