<?php

/**
 * Orboni for XenForo.
 *
 * @author    Orboni <support@orboni.com>
 * @copyright 2026 Orboni
 * @license   MIT
 */

namespace Orboni\Payment\Cron;

use Orboni\Payment\Entity\Payment;
use Orboni\Payment\Payment\Orboni;
use Orboni\Payment\Repository\PaymentRepository;
use XF\Entity\PaymentProvider;

/**
 * XenForo's cron entry "Orboni: read back open payments", every 15 minutes:
 * purchases whose webhook may have been lost are read back from Orboni, the
 * ones not granted yet and, less often, the granted ones, whose money may
 * have left the chain ({@see PaymentRepository::findPaymentsToRecheck()}).
 * One that fails does not stop the others.
 */
class Recheck
{
    /** Purchases read per run. */
    const BATCH = 50;

    /** Seconds between two reads of the same purchase. */
    const RECHECK_SECONDS = 3000;

    /** The same for one granted or taken back. */
    const SETTLED_SECONDS = 4 * 3600;

    public static function run()
    {
        $provider = \XF::em()->find(PaymentProvider::class, Orboni::PROVIDER_ID);
        $handler = $provider ? $provider->handler : null;
        if (! $handler instanceof Orboni) {
            return;
        }

        /** @var PaymentRepository $payments */
        $payments = \XF::repository(PaymentRepository::class);
        $due = $payments->findPaymentsToRecheck(self::RECHECK_SECONDS, self::SETTLED_SECONDS)->limit(self::BATCH)->fetchColumns('request_key');
        foreach (array_column($due, 'request_key') as $requestKey) {
            $payment = \XF::em()->find(Payment::class, $requestKey);
            if (! $payment) {
                continue;
            }
            $payment->checked_date = \XF::$time;
            $payment->save();
            if (! $handler->recheck($payment)) {
                // Its changes were undone in the database, not in what XenForo has read of it.
                \XF::em()->clearEntityCache();
            }
        }
    }
}
