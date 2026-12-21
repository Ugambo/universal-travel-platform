<?php

namespace Tests\Feature\Support;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Platform\Models\PlatformSetting;
use App\Modules\Platform\Notifications\PlatformMessage;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportService;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class SupportRequestTest extends TestCase
{
    private function as(User $user, $agency = null): static
    {
        $this->flushHeaders();
        $this->app['auth']->forgetGuards();

        return $agency ? $this->asStaffOf($user, $agency) : $this->actingAs($user);
    }

    /** @return list<array{to: string, subject: string, quote: ?string}> */
    private function mails(): array
    {
        return collect(Notification::sentNotifications()[AnonymousNotifiable::class] ?? [])->flatMap(fn ($c) => $c[PlatformMessage::class] ?? [])
            ->map(fn ($s) => ['to' => $s['notifiable']->routes['mail'], 'subject' => $s['notification']->subject, 'quote' => $s['notification']->quote])->values()->all();
    }

    public function test_agency_and_platform_exchange_messages_with_internal_notes_kept_private(): void
    {
        PlatformSetting::put('support_email', 'help@platform.test');
        PlatformSetting::put('app_name', 'Bridge Cloud');
        $agency = $this->createAgency('alpha-travel');
        $other = $this->createAgency('beta-tours');
        $owner = $this->ownerOf($agency);
        $support = $this->platformAdmin('platform_support');

        $this->as($this->staffWithRole($agency, 'booking_officer'), $agency)->getJson('/api/v1/agency/support-requests')->assertForbidden();
        $this->as($owner, $agency)->postJson('/api/v1/agency/support-requests', ['subject' => 'x', 'category' => 'billing', 'message' => ''])
            ->assertUnprocessable()->assertJsonValidationErrors(['category', 'message']);
        $ref = $this->as($owner, $agency)->postJson('/api/v1/agency/support-requests', [
            'subject' => 'Paystack webhook not arriving', 'category' => 'payments', 'priority' => 'high', 'message' => 'Payments stay processing after the customer pays.',
        ])->assertCreated()->assertJsonPath('data.status', 'open')->assertJsonPath('data.messages.0.author', $owner->name)->json('data.reference');
        $this->assertMatchesRegularExpression('/^SR-\d{4}-[A-Z2-9]{6}$/', $ref);
        $this->assertSame([['to' => 'help@platform.test', 'subject' => "New support request {$ref}: Paystack webhook not arriving", 'quote' => 'Payments stay processing after the customer pays.']], $this->mails());

        // Other agencies cannot see it.
        $this->as($this->ownerOf($other), $other)->getJson("/api/v1/agency/support-requests/{$ref}")->assertNotFound();
        $this->as($this->ownerOf($other), $other)->getJson('/api/v1/agency/support-requests?status=all')->assertOk()->assertJsonCount(0, 'data');
        // Agency staff with the permission share the agency's requests.
        $this->as($this->staffWithRole($agency, 'travel_manager'), $agency)->getJson('/api/v1/agency/support-requests')->assertOk()->assertJsonPath('data.0.reference', $ref);

        $this->as($this->platformAdmin('platform_support'))->getJson('/api/v1/admin/support-requests?priority=high')->assertOk()
            ->assertJsonPath('data.0.reference', $ref)->assertJsonPath('data.0.agency.uuid', $agency->uuid)->assertJsonPath('data.0.assigned_to', null);
        $this->as($this->platformAdmin('platform_support'))->getJson('/api/v1/admin/support-requests?search=beta')->assertOk()->assertJsonCount(0, 'data');

        $this->as($support)->postJson("/api/v1/admin/support-requests/{$ref}/messages", ['body' => 'Checked logs: signature mismatch.', 'internal' => true])->assertOk()
            ->assertJsonPath('data.status', 'open')->assertJsonPath('data.assigned_to.id', $support->id)->assertJsonPath('data.messages.1.is_internal', true);
        $this->as($support)->postJson("/api/v1/admin/support-requests/{$ref}/messages", ['body' => 'Please re-save your webhook secret under Payment settings.'])->assertOk()
            ->assertJsonPath('data.status', 'waiting_on_agency')->assertJsonPath('data.status_label', 'Waiting for the agency')->assertJsonPath('data.messages.2.author', $support->name);

        $seen = $this->as($owner, $agency)->getJson("/api/v1/agency/support-requests/{$ref}")->assertOk()
            ->assertJsonCount(2, 'data.messages')->assertJsonPath('data.status_label', 'Waiting for your reply')
            ->assertJsonPath('data.messages.1.author', 'Bridge Cloud support')->assertJsonMissingPath('data.assigned_to');
        $this->assertStringNotContainsString('signature mismatch', $seen->getContent());
        $this->assertStringNotContainsString($support->name, $seen->getContent());
        $this->assertContains(['to' => $owner->email, 'subject' => "Reply to your support request {$ref}", 'quote' => 'Please re-save your webhook secret under Payment settings.'], $this->mails());

        // The agency's reply goes back to the assigned administrator.
        $this->as($owner, $agency)->postJson("/api/v1/agency/support-requests/{$ref}/messages", ['body' => 'Done, thanks. Working now.'])->assertOk()
            ->assertJsonPath('data.status', 'in_progress');
        $this->assertSame($support->email, collect($this->mails())->last()['to']);
    }

    public function test_assignment_resolution_auto_close_and_closed_requests(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $owner = $this->ownerOf($agency);
        $admin = $this->platformAdmin();
        $support = $this->platformAdmin('platform_support');
        $ref = $this->as($owner, $agency)->postJson('/api/v1/agency/support-requests', ['subject' => 'Domain help', 'category' => 'domains', 'message' => 'How do I add www?'])
            ->assertCreated()->assertJsonPath('data.priority', 'normal')->json('data.reference');
        $this->assertSame([], $this->mails(), 'no support e-mail configured: nothing is sent');

        $this->as($this->platformAdmin('platform_support'))->getJson('/api/v1/admin/support-requests')->assertOk()->assertJsonCount(3, 'meta.assignees');
        $this->as($admin)->patchJson("/api/v1/admin/support-requests/{$ref}", ['assigned_to' => $owner->id])->assertUnprocessable()->assertJsonPath('code', 'invalid_assignee');
        $this->as($admin)->patchJson("/api/v1/admin/support-requests/{$ref}", ['assigned_to' => $support->id, 'priority' => 'urgent', 'status' => 'resolved'])->assertOk()
            ->assertJsonPath('data.assigned_to.id', $support->id)->assertJsonPath('data.status', 'resolved');
        $this->assertSame("Support request {$ref} resolved", collect($this->mails())->last()['subject']);
        $this->assertTrue(AuditLog::query()->where('action', 'platform.support.updated')->where('agency_id', $agency->id)->exists());

        // Replying reopens a resolved request; after two quiet weeks it closes.
        $this->as($owner, $agency)->postJson("/api/v1/agency/support-requests/{$ref}/messages", ['body' => 'One more question.'])->assertOk()->assertJsonPath('data.status', 'in_progress');
        $this->as($support)->postJson("/api/v1/admin/support-requests/{$ref}/messages", ['body' => 'Answered in the guide.', 'status' => 'resolved'])->assertOk()->assertJsonPath('data.status', 'resolved');
        $this->assertSame(0, app(SupportService::class)->closeStale());
        $this->travel(SupportService::AUTO_CLOSE_DAYS + 1)->days();
        $this->assertSame(1, app(SupportService::class)->closeStale());

        $this->as($owner, $agency)->postJson("/api/v1/agency/support-requests/{$ref}/messages", ['body' => 'Hello?'])->assertConflict()->assertJsonPath('code', 'ticket_closed');
        $this->as($support)->postJson("/api/v1/admin/support-requests/{$ref}/messages", ['body' => 'x'])->assertConflict();
        $this->as($support)->patchJson("/api/v1/admin/support-requests/{$ref}", ['status' => 'open'])->assertConflict()->assertJsonPath('code', 'ticket_closed');
        $this->as($owner, $agency)->getJson('/api/v1/agency/support-requests')->assertOk()->assertJsonCount(0, 'data');
        $this->as($owner, $agency)->getJson('/api/v1/agency/support-requests?status=closed')->assertOk()->assertJsonCount(1, 'data');

        // The agency can close a request itself.
        $ref2 = $this->as($owner, $agency)->postJson('/api/v1/agency/support-requests', ['subject' => 'Never mind', 'category' => 'other', 'message' => 'Found it.'])->json('data.reference');
        $this->as($owner, $agency)->postJson("/api/v1/agency/support-requests/{$ref2}/close")->assertOk()->assertJsonPath('data.status', 'closed');
        $this->assertSame(2, SupportTicket::query()->withoutGlobalScopes()->where('status', 'closed')->count());
    }
}
