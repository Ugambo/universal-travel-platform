<?php

namespace App\Modules\Messaging\Jobs;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Integrations\Contracts\MessagingProvider;
use App\Modules\Integrations\IntegrationRegistry;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Messaging\Models\TextMessage;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Str;

/**
 * Sends one queued message. It is claimed first, and never retried, so a
 * customer is not texted twice; a failure is recorded on the message log.
 */
class SendTextMessage implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $agencyId, public readonly int $messageId)
    {
        $this->afterCommit();
    }

    public function handle(TenantContext $context, IntegrationRegistry $registry): void
    {
        $agency = $context->withoutTenancy(fn () => Agency::query()->find($this->agencyId));
        if (! $agency) {
            return;
        }
        $context->runAs($agency, function () use ($registry) {
            $claimed = TextMessage::query()->whereKey($this->messageId)->where('status', TextMessage::QUEUED)->update(['status' => TextMessage::SENDING, 'updated_at' => now()]);
            $message = TextMessage::query()->find($this->messageId);
            if ($claimed === 0 || ! $message) {
                return;
            }
            $connection = IntegrationConnection::query()->where('provider', $message->provider)->where('is_enabled', true)->first();
            $provider = $connection && $registry->has($message->provider) ? $registry->get($message->provider) : null;
            if (! $connection || $connection->isSandbox() || ! $provider instanceof MessagingProvider) {
                $message->forceFill(['status' => TextMessage::FAILED, 'error' => 'The messaging provider was switched off or moved to sandbox before sending.'])->save();

                return;
            }
            try {
                $id = $provider->deliver($connection, $message->to, $message->body);
                $message->forceFill(['status' => TextMessage::SENT, 'provider_message_id' => Str::limit($id, 120, ''), 'sent_at' => now()])->save();
            } catch (ApiException $e) {
                $message->forceFill(['status' => TextMessage::FAILED, 'error' => Str::limit($e->getMessage(), 290)])->save();
            }
        });
    }
}
