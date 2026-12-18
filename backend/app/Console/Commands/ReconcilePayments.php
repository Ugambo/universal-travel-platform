<?php

namespace App\Console\Commands;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\Refund;
use App\Modules\Payments\Services\PaymentService;
use App\Modules\Payments\Services\RefundService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Console\Command;

/**
 * Safety net for missed or delayed webhooks: re-verifies open online payments
 * and in-flight refunds with each agency's gateway, and closes checkouts that
 * were abandoned long ago (only after one last check with the gateway).
 */
class ReconcilePayments extends Command
{
    protected $signature = 'payments:reconcile {--abandon-after=48 : Hours after which an unpaid pending checkout is closed}';

    protected $description = 'Re-check open payments and refunds with the payment gateways';

    public function handle(TenantContext $context, PaymentService $payments, RefundService $refunds): int
    {
        $abandonAfter = now()->subHours(max(1, (int) $this->option('abandon-after')));
        $checked = $settled = $errors = 0;

        $agencyIds = $context->withoutTenancy(fn () => Payment::query()->whereIn('status', Payment::OPEN)->where('gateway', '!=', Payment::MANUAL)
            ->where('created_at', '<=', now()->subMinutes(5))->distinct()->pluck('agency_id')
            ->merge(Refund::query()->where('status', Refund::PROCESSING)->whereNotNull('gateway_refund_id')->distinct()->pluck('agency_id'))
            ->unique()->values());

        foreach ($agencyIds as $agencyId) {
            $agency = $context->withoutTenancy(fn () => Agency::query()->find($agencyId));
            if (! $agency) {
                continue;
            }
            $context->runAs($agency, function () use ($payments, $refunds, $abandonAfter, &$checked, &$settled, &$errors) {
                $open = Payment::query()->whereIn('status', Payment::OPEN)->where('gateway', '!=', Payment::MANUAL)
                    ->where('created_at', '<=', now()->subMinutes(5))->orderBy('id')->limit(200)->get();
                foreach ($open as $payment) {
                    $checked++;
                    try {
                        $payment = $payments->verify($payment);
                        if ($payment->status === Payment::PENDING && $payment->created_at < $abandonAfter) {
                            $payment->forceFill(['status' => Payment::CANCELLED, 'failure_reason' => 'Checkout was not completed.'])->save();
                        }
                        $settled += $payment->isOpen() ? 0 : 1;
                    } catch (\Throwable $e) {
                        $errors++;
                        report($e);
                    }
                }
                foreach (Refund::query()->where('status', Refund::PROCESSING)->whereNotNull('gateway_refund_id')->with('payment')->limit(200)->get() as $refund) {
                    $checked++;
                    try {
                        $settled += $refunds->refresh($refund)->status !== Refund::PROCESSING ? 1 : 0;
                    } catch (\Throwable $e) {
                        $errors++;
                        report($e);
                    }
                }
            });
        }

        $this->info("Checked {$checked}, settled {$settled}, errors {$errors}.");

        return $errors > 0 ? self::FAILURE : self::SUCCESS;
    }
}
