<?php

declare(strict_types=1);

namespace Drupal\rtm_core\Service;

use Drupal\Component\Datetime\TimeInterface;
use Drupal\Core\Config\ConfigFactoryInterface;
use Drupal\Core\Entity\EntityTypeManagerInterface;
use Drupal\Core\Session\UserSession;
use Drupal\rtm_core\Entity\PaymentInterface;
use Psr\Log\LoggerInterface;

/**
 * Reconciles stale in-progress gateway payments and expires timed-out links.
 */
final class PaymentReconciliationService {

  private const RECONCILE_AGE_SECONDS = 1800;

  public function __construct(
    private readonly EntityTypeManagerInterface $entityTypeManager,
    private readonly PaymentCheckoutService $paymentCheckout,
    private readonly PaymentStateManager $paymentStateManager,
    private readonly ConfigFactoryInterface $configFactory,
    private readonly TimeInterface $time,
    private readonly LoggerInterface $logger,
  ) {}

  /**
   * Reconciles >30m in_proceso payments and expires links past TTL.
   *
   * @return array{reconciled: int, approved: int, in_revision: int, failed: int, expired: int, errors: int}
   *   Summary counters.
   */
  public function reconcileAndExpire(?\DateTimeInterface $now = NULL): array {
    $nowTs = $now !== NULL ? $now->getTimestamp() : $this->time->getRequestTime();
    $ttlMinutes = (int) ($this->configFactory->get('rtm_core.settings')->get('payment_link_ttl_minutes') ?: 60);
    if ($ttlMinutes < 5) {
      $ttlMinutes = 60;
    }

    $reconcileCutoff = $nowTs - self::RECONCILE_AGE_SECONDS;
    $expireCutoff = $nowTs - ($ttlMinutes * 60);

    $counters = [
      'reconciled' => 0,
      'approved' => 0,
      'in_revision' => 0,
      'failed' => 0,
      'expired' => 0,
      'errors' => 0,
    ];

    $storage = $this->entityTypeManager->getStorage('payment');
    $actor = new UserSession(['uid' => 0, 'name' => 'rtm-cron']);

    $inProgressIds = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('channel', PaymentInterface::CHANNEL_REFACIL)
      ->condition('status', PaymentInterface::STATUS_EN_PROCESO)
      ->condition('created', $reconcileCutoff, '<=')
      ->execute();

    foreach ($storage->loadMultiple($inProgressIds) as $payment) {
      if (!$payment instanceof PaymentInterface) {
        continue;
      }
      try {
        $updated = $this->paymentCheckout->syncPaymentStatus($payment, $actor);
        $counters['reconciled']++;
        match ($updated->getStatus()) {
          PaymentInterface::STATUS_APROBADO => $counters['approved']++,
          PaymentInterface::STATUS_EN_REVISION => $counters['in_revision']++,
          PaymentInterface::STATUS_RECHAZADO, PaymentInterface::STATUS_EXPIRADO => $counters['failed']++,
          default => NULL,
        };
      }
      catch (\Throwable $e) {
        $counters['errors']++;
        $this->logger->error('Error conciliando pago @num: @msg', [
          '@num' => $payment->getPaymentNumber(),
          '@msg' => $e->getMessage(),
        ]);
      }
    }

    $expiredCandidateIds = $storage->getQuery()
      ->accessCheck(FALSE)
      ->condition('channel', PaymentInterface::CHANNEL_REFACIL)
      ->condition('status', [
        PaymentInterface::STATUS_PENDIENTE,
        PaymentInterface::STATUS_EN_PROCESO,
      ], 'IN')
      ->condition('created', $expireCutoff, '<=')
      ->execute();

    if ($expiredCandidateIds !== []) {
      $storage->resetCache($expiredCandidateIds);
      foreach ($storage->loadMultiple($expiredCandidateIds) as $payment) {
        if (!$payment instanceof PaymentInterface) {
          continue;
        }
        if (!in_array($payment->getStatus(), [
          PaymentInterface::STATUS_PENDIENTE,
          PaymentInterface::STATUS_EN_PROCESO,
        ], TRUE)) {
          continue;
        }
        $this->paymentStateManager->markFailed(
          $payment,
          PaymentInterface::STATUS_EXPIRADO,
          'Enlace de pago expirado por tiempo límite.',
        );
        $counters['expired']++;
      }
    }

    $this->logger->info(
      'Conciliación pagos RTM: @reconciled consultados (@approved aprobados, @rev en_revision, @failed fallidos), @expired expirados, @errors errores.',
      [
        '@reconciled' => $counters['reconciled'],
        '@approved' => $counters['approved'],
        '@rev' => $counters['in_revision'],
        '@failed' => $counters['failed'],
        '@expired' => $counters['expired'],
        '@errors' => $counters['errors'],
      ],
    );

    return $counters;
  }

}
