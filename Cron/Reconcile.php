<?php
declare(strict_types=1);

namespace VexPay\Payment\Cron;

use VexPay\Payment\Model\Reconciler;

/**
 * Cron job vexpay_reconcile (every 10 minutes): re-checks quiet pending VEX Pay orders.
 */
class Reconcile
{
    /**
     * @param Reconciler $reconciler
     */
    public function __construct(private readonly Reconciler $reconciler)
    {
    }

    /**
     * Run the job.
     *
     * @return void
     */
    public function execute(): void
    {
        $this->reconciler->run();
    }
}
