<?php

namespace App\Modules\Support\Services;

use App\Models\User;
use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Services\AgencyUrlService;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Platform\Notifications\PlatformMessage;
use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Support requests between agencies and the platform operator. Agency staff see
 * their agency's requests and every non-internal message; platform staff also
 * see internal notes and who handled what.
 */
class SupportService
{
    public const AUTO_CLOSE_DAYS = 14;

    public function __construct(
        private readonly TenantContext $context,
        private readonly AuditLogger $audit,
        private readonly AgencyUrlService $urls,
        private readonly AccessControl $access,
    ) {}

    /** @param array{subject: string, category: string, priority?: string, message: string} $data */
    public function open(Agency $agency, User $user, array $data): SupportTicket
    {
        $ticket = DB::transaction(function () use ($user, $data) {
            $ticket = new SupportTicket(['subject' => $data['subject'], 'category' => $data['category'], 'priority' => $data['priority'] ?? 'normal']);
            $ticket->reference = $this->nextReference();
            $ticket->status = SupportTicket::OPEN;
            $ticket->opened_by = $user->getKey();
            $ticket->last_activity_at = now();
            $ticket->last_reply_by = 'agency';
            $ticket->save();
            $this->addMessage($ticket, $user, 'agency', $data['message']);

            return $ticket;
        });

        $this->audit->log('support.request.opened', $ticket, [], ['reference' => $ticket->reference, 'subject' => $ticket->subject], agencyId: $agency->getKey(), userId: $user->getKey());
        $this->notifyPlatform($ticket, $agency, "New support request {$ticket->reference}: {$ticket->subject}",
            ["{$agency->name} opened a support request ({$this->label($ticket)}, priority {$ticket->priority})."], $data['message']);

        return $ticket;
    }

    public function agencyReply(Agency $agency, SupportTicket $ticket, User $user, string $body): SupportTicket
    {
        $this->assertNotClosed($ticket);
        DB::transaction(function () use ($ticket, $user, $body) {
            $this->addMessage($ticket, $user, 'agency', $body);
            // A reply to a resolved request, or one waiting for the agency, puts it back with the platform.
            if (in_array($ticket->status, [SupportTicket::WAITING_ON_AGENCY, SupportTicket::RESOLVED], true)) {
                $ticket->status = $ticket->assigned_to ? SupportTicket::IN_PROGRESS : SupportTicket::OPEN;
                $ticket->resolved_at = null;
            }
            $ticket->last_activity_at = now();
            $ticket->last_reply_by = 'agency';
            $ticket->save();
        });
        $this->notifyPlatform($ticket, $agency, "Reply on {$ticket->reference}: {$ticket->subject}", ["{$user->name} ({$agency->name}) replied."], $body);

        return $ticket;
    }

    public function agencyClose(Agency $agency, SupportTicket $ticket, User $user): SupportTicket
    {
        $this->assertNotClosed($ticket);
        $ticket->status = SupportTicket::CLOSED;
        $ticket->closed_at = now();
        $ticket->save();
        $this->audit->log('support.request.closed', $ticket, [], ['reference' => $ticket->reference], agencyId: $agency->getKey(), userId: $user->getKey());

        return $ticket;
    }

    /** @param array{body: string, internal?: bool, status?: ?string} $data */
    public function platformReply(SupportTicket $ticket, User $admin, array $data): SupportTicket
    {
        $this->assertNotClosed($ticket);
        $internal = (bool) ($data['internal'] ?? false);
        $agency = $ticket->agency;

        $this->context->runAs($agency, function () use ($ticket, $admin, $data, $internal) {
            DB::transaction(function () use ($ticket, $admin, $data, $internal) {
                $this->addMessage($ticket, $admin, 'platform', $data['body'], $internal);
                if (! $internal) {
                    $status = $data['status'] ?? SupportTicket::WAITING_ON_AGENCY;
                    $this->applyStatus($ticket, $status);
                    $ticket->last_reply_by = 'platform';
                    $ticket->last_activity_at = now();
                }
                $ticket->assigned_to ??= $admin->getKey();
                $ticket->save();
            });
        });

        if (! $internal) {
            $lines = ["The {$this->platformTeam()} replied to \"{$ticket->subject}\"."];
            if ($ticket->status === SupportTicket::RESOLVED) {
                $lines[] = 'The request is marked as resolved. Reply if you still need help; it closes automatically after '.self::AUTO_CLOSE_DAYS.' days.';
            }
            $this->notifyAgency($ticket, $agency, "Reply to your support request {$ticket->reference}", $lines, $data['body']);
        }

        return $ticket;
    }

    /** @param array{status?: string, priority?: string, assigned_to?: ?int} $data */
    public function platformUpdate(SupportTicket $ticket, User $admin, array $data): SupportTicket
    {
        if (array_key_exists('assigned_to', $data) && $data['assigned_to'] !== null) {
            $assignee = User::query()->where('type', User::TYPE_PLATFORM)->where('status', User::STATUS_ACTIVE)->find($data['assigned_to']);
            if (! $assignee || ! $this->access->platformCan($assignee, 'platform.support.manage')) {
                throw new ApiException('Choose an administrator who handles support.', 'invalid_assignee', 422, ['field' => 'assigned_to']);
            }
        }
        $before = $ticket->only(['status', 'priority', 'assigned_to']);
        $this->context->runAs($ticket->agency, function () use ($ticket, $data) {
            if (isset($data['status'])) {
                $this->applyStatus($ticket, $data['status']);
            }
            if (isset($data['priority'])) {
                $ticket->priority = $data['priority'];
            }
            if (array_key_exists('assigned_to', $data)) {
                $ticket->assigned_to = $data['assigned_to'];
            }
            $ticket->save();
        });
        $after = $ticket->only(['status', 'priority', 'assigned_to']);
        if ($before !== $after) {
            $this->audit->log('platform.support.updated', $ticket, array_diff_assoc($before, $after), array_diff_assoc($after, $before), agencyId: $ticket->agency_id, userId: $admin->getKey());
        }
        if (($before['status'] ?? null) !== $ticket->status && in_array($ticket->status, [SupportTicket::RESOLVED, SupportTicket::CLOSED], true)) {
            $this->notifyAgency($ticket, $ticket->agency, "Support request {$ticket->reference} {$ticket->status}", [
                "The {$this->platformTeam()} marked \"{$ticket->subject}\" as {$ticket->status}.",
                $ticket->status === SupportTicket::RESOLVED ? 'Reply if you still need help; it closes automatically after '.self::AUTO_CLOSE_DAYS.' days.' : 'Open a new request if you need more help.',
            ]);
        }

        return $ticket;
    }

    /** Closes requests resolved more than AUTO_CLOSE_DAYS ago. */
    public function closeStale(): int
    {
        return $this->context->withoutTenancy(fn () => SupportTicket::query()->where('status', SupportTicket::RESOLVED)
            ->where('resolved_at', '<', now()->subDays(self::AUTO_CLOSE_DAYS))
            ->update(['status' => SupportTicket::CLOSED, 'closed_at' => now(), 'updated_at' => now()]));
    }

    private function applyStatus(SupportTicket $ticket, string $status): void
    {
        if ($ticket->status === SupportTicket::CLOSED && $status !== SupportTicket::CLOSED) {
            throw ApiException::conflict('Closed requests cannot be reopened. The agency can open a new one.', 'ticket_closed');
        }
        $ticket->status = $status;
        $ticket->resolved_at = $status === SupportTicket::RESOLVED ? ($ticket->resolved_at ?? now()) : null;
        $ticket->closed_at = $status === SupportTicket::CLOSED ? now() : null;
    }

    private function addMessage(SupportTicket $ticket, User $author, string $type, string $body, bool $internal = false): SupportMessage
    {
        $m = new SupportMessage(['body' => $body]);
        $m->support_ticket_id = $ticket->getKey();
        $m->author_id = $author->getKey();
        $m->author_type = $type;
        $m->is_internal = $internal;
        $m->save();

        return $m;
    }

    private function assertNotClosed(SupportTicket $ticket): void
    {
        if ($ticket->status === SupportTicket::CLOSED) {
            throw ApiException::conflict('This request is closed. Open a new one if you need more help.', 'ticket_closed');
        }
    }

    private function notifyPlatform(SupportTicket $ticket, Agency $agency, string $subject, array $lines, string $quote): void
    {
        $to = $ticket->assigned_to ? User::query()->where('status', User::STATUS_ACTIVE)->find($ticket->assigned_to)?->email : null;
        $to ??= PlatformSettings::supportEmail();
        if ($to) {
            Notification::route('mail', $to)->notify(new PlatformMessage('support.platform', $subject, $lines,
                $this->urls->frontendBase(null).'/platform/support/'.$ticket->reference, 'Open the request', $quote));
        }
    }

    private function notifyAgency(SupportTicket $ticket, Agency $agency, string $subject, array $lines, ?string $quote = null): void
    {
        $to = User::query()->where('status', User::STATUS_ACTIVE)->find($ticket->opened_by)?->email ?? $agency->email;
        if ($to) {
            Notification::route('mail', $to)->notify(new PlatformMessage('support.agency', $subject, array_values($lines),
                $this->urls->frontendBase($agency).'/admin/support/'.$ticket->reference, 'Open the request', $quote));
        }
    }

    private function platformTeam(): string
    {
        return PlatformSettings::name().' support team';
    }

    private function label(SupportTicket $t): string
    {
        return SupportTicket::CATEGORIES[$t->category] ?? $t->category;
    }

    private function nextReference(): string
    {
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        do {
            $suffix = '';
            for ($i = 0; $i < 6; $i++) {
                $suffix .= $alphabet[random_int(0, strlen($alphabet) - 1)];
            }
            $reference = 'SR-'.now()->format('ym').'-'.$suffix;
        } while ($this->context->withoutTenancy(fn () => SupportTicket::query()->where('reference', $reference)->exists()));

        return $reference;
    }
}
