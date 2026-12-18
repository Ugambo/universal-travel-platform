<?php

namespace Tests\Feature\Agency;

use App\Modules\Enquiries\Notifications\NewEnquiryReceived;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class ContactEnquiryTest extends TestCase
{
    private function payload(array $o = []): array
    {
        return array_merge(['name' => 'Fatima', 'email' => 'fatima@example.com', 'message' => 'We would like a family trip to Dubai in April.', 'service_key' => 'holiday_packages', 'travellers' => 4], $o);
    }

    public function test_public_enquiry_is_stored_for_the_agency_and_notifies_it(): void
    {
        $agency = $this->createAgency('alpha-travel');

        $ref = $this->postJson($this->onAgency($agency, 'contact'), $this->payload())->assertCreated()->json('data.reference');
        $this->assertStringStartsWith('ENQ-', $ref);

        Notification::assertSentTo(new AnonymousNotifiable, NewEnquiryReceived::class, fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === 'info@alpha-travel.test');

        $this->asStaffOf($this->ownerOf($agency), $agency)->getJson('/api/v1/agency/enquiries')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.reference', $ref)->assertJsonPath('data.0.status', 'new');
    }

    public function test_contact_form_is_only_on_agency_sites_and_rejects_bots(): void
    {
        $agency = $this->createAgency('alpha-travel');
        $this->postJson('/api/v1/contact', $this->payload())->assertNotFound();
        $this->postJson($this->onAgency($agency, 'contact'), $this->payload(['website' => 'http://spam']))->assertUnprocessable()->assertJsonValidationErrors('website');
        $this->postJson($this->onAgency($agency, 'contact'), ['name' => ''])->assertUnprocessable()->assertJsonValidationErrors(['name', 'email', 'message']);
    }

    public function test_enquiries_are_isolated_between_agencies(): void
    {
        $a = $this->createAgency('alpha-travel');
        $b = $this->createAgency('beta-tours');
        $this->postJson($this->onAgency($b, 'contact'), $this->payload(['email' => 'secret@b.example']))->assertCreated();
        $idB = $this->asStaffOf($this->ownerOf($b), $b)->getJson('/api/v1/agency/enquiries')->json('data.0.id');

        $this->asStaffOf($this->ownerOf($a), $a)->getJson('/api/v1/agency/enquiries?search=secret')->assertOk()->assertJsonCount(0, 'data');
        $this->asStaffOf($this->ownerOf($a), $a)->putJson("/api/v1/agency/enquiries/{$idB}", ['status' => 'closed'])->assertNotFound();

        // Cannot assign an enquiry to a user who is not a member of the agency.
        $this->asStaffOf($this->ownerOf($b), $b)->putJson("/api/v1/agency/enquiries/{$idB}", ['assigned_to' => $this->ownerOf($a)->id])->assertUnprocessable();
        $this->asStaffOf($this->ownerOf($b), $b)->putJson("/api/v1/agency/enquiries/{$idB}", ['status' => 'in_progress', 'assigned_to' => $this->ownerOf($b)->id])
            ->assertOk()->assertJsonPath('data.status', 'in_progress');
    }
}
