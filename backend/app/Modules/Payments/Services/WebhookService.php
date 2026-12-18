<?php

namespace App\Modules\Payments\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Payments\Gateways\GatewayRegistry;
use App\Modules\Payments\Gateways\InvalidWebhookSignature;
use App\Modules\Payments\Gateways\WebhookEvent;
use App\Modules\Payments\Models\Payment;
use App\Modules\Payments\Models\PaymentEvent;
use App\Modules\Payments\Models\PaymentGateway;
use App\Modules\Payments\Models\Refund;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Gateway webhooks. The agency in the URL is not trusted on its own: the
 * delivery must carry a valid signature made with THAT agency's secret.
 * The body is then used only to find which payment or refund to re-check
 * through the gateway's API; amounts and statuses in the body are ignored.
 * Each event is processed once (unique key); failed processing can be retried.
 */
class WebhookService
{
    public function __construct(
        private readonly TenantContext $context,
        private readonly GatewayRegistry $gateways,
        private readonly PaymentService $payments,
        private readonly RefundService $refunds,
    ) {}

    /** @return array{status: string, outcome?: string} */
    public function handle(string $gateway, Agency $agency, Request $request): array
    {
        return $this->context->runAs($agency, function () use ($gateway, $agency, $request) {
            $adapter = $this->gateways->get($gateway);
            $config = PaymentGateway::query()->where('gateway', $gateway)->first()
                ?? throw ApiException::notFound('Unknown webhook endpoint.');
            try {
                $event = $adapter->parseWebhook($config, $request);
            } catch (InvalidWebhookSignature $e) {
                Log::warning('payments.webhook.invalid_signature', ['gateway' => $gateway, 'agency' => $agency->getKey(), 'ip' => $request->ip()]);
                throw new ApiException('Invalid webhook signature.', 'invalid_signature', 401);
            }

            $record = PaymentEvent::query()->where('gateway', $gateway)->where('event_key', $event->key)->first();
            if ($record && $record->outcome !== 'failed') {
                return ['status' => 'duplicate'];
            }
            try {
                $record ??= tap((new PaymentEvent)->forceFill([
                    'gateway' => $gateway, 'event_key' => Str::limit($event->key, 191, ''), 'event_type' => Str::limit($event->type, 100, ''), 'outcome' => 'received',
                ]))->save();
            } catch (UniqueConstraintViolationException) {
                return ['status' => 'duplicate']; // a concurrent delivery of the same event
            }

            try {
                [$outcome, $subject] = $this->process($event);
            } catch (\Throwable $e) {
                $record->forceFill(['outcome' => 'failed'])->save();
                report($e);
                throw new ApiException('The event could not be processed yet. Please retry.', 'webhook_processing_failed', 503);
            }
            $record->forceFill(['outcome' => $outcome, 'subject' => $subject])->save();

            return ['status' => 'processed', 'outcome' => $outcome];
        });
    }

    /** @return array{0: string, 1: ?string} outcome and the reference concerned */
    private function process(WebhookEvent $event): array
    {
        if ($event->refundId !== null) {
            $refund = Refund::query()->where('gateway_refund_id', $event->refundId)->first();
            if ($refund) {
                return ['refund_'.$this->refunds->refresh($refund)->status, $refund->reference];
            }
        }

        $payment = null;
        if ($event->paymentReference !== null) {
            $payment = Payment::query()->where('reference', $event->paymentReference)->first();
        } elseif ($event->transactionId !== null) {
            $payment = Payment::query()->where('gateway_transaction_id', $event->transactionId)->first();
        }
        if (! $payment) {
            return [$event->paymentReference || $event->transactionId || $event->refundId ? 'unknown_subject' : 'ignored', null];
        }

        $payment = $this->payments->verify($payment);
        foreach ($payment->refunds()->where('status', Refund::PROCESSING)->whereNotNull('gateway_refund_id')->get() as $refund) {
            $this->refunds->refresh($refund);
        }

        return ['payment_'.$payment->status, $payment->reference];
    }
}
