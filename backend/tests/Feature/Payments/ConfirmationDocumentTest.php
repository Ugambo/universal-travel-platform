<?php

namespace Tests\Feature\Payments;

use App\Modules\Bookings\Notifications\BookingMessage;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\View;

class ConfirmationDocumentTest extends PaymentsTestCase
{
    /** Renders the HTML the next PDF is made from, so its wording can be checked. */
    private function captureDocument(): \Closure
    {
        $data = null;
        View::composer('documents.document', function ($view) use (&$data) {
            $data = $view->getData();
        });

        return function () use (&$data): string {
            $this->assertNotNull($data, 'no document was rendered');

            return view('documents.document', $data)->render();
        };
    }

    public function test_a_confirmation_exists_only_once_confirmed_and_shows_what_was_recorded(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $this->as($customer)->putJson($this->onAgency($this->agency, "customer/bookings/{$reference}/travellers"), ['travellers' => [
            ['traveller_type' => 'adult', 'title' => 'Mrs', 'first_name' => 'Amina', 'last_name' => 'Bello', 'passport_number' => 'A1234567', 'nationality' => 'NG', 'date_of_birth' => '1990-04-02'],
            ['traveller_type' => 'adult', 'first_name' => 'Musa', 'last_name' => 'Bello'],
        ]])->assertOk();

        $this->staff()->get("/api/v1/agency/bookings/{$reference}/confirmation")->assertConflict()->assertJsonPath('code', 'confirmation_not_available');
        $this->as($customer)->get($this->onAgency($this->agency, "customer/bookings/{$reference}/confirmation"))->assertConflict();

        // References recorded before confirmation stay hidden from the customer until then.
        $officer = $this->staffWithRole($this->agency, 'booking_officer');
        $this->staff($officer)->putJson("/api/v1/agency/bookings/{$reference}/supplier-references", ['references' => [
            ['label' => 'Emirates flight EK 784', 'reference' => 'XK7Q2B'],
            ['label' => 'Hotel', 'reference' => 'HTL-55821', 'note' => 'Breakfast included'],
        ]])->assertOk()->assertJsonPath('data.supplier_references.0.reference', 'XK7Q2B');
        $this->assertDatabaseHas('audit_logs', ['action' => 'booking.supplier_references_updated']);
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))->assertOk()
            ->assertJsonPath('data.supplier_references', [])->assertJsonPath('data.has_confirmation', false);

        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '1060.58', 'method' => 'bank_transfer', 'paid_at' => now()->toDateString()])->assertCreated();
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'confirmed'])->assertOk()->assertJsonPath('data.status', 'confirmed');
        Notification::assertSentOnDemand(BookingMessage::class, fn ($n) => $n->event === 'booking.confirmed' && in_array('Your booking confirmation (PDF) is ready to download from your booking page.', $n->lines, true));

        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}"))->assertOk()
            ->assertJsonPath('data.has_confirmation', true)->assertJsonPath('data.supplier_references.1.note', 'Breakfast included');

        $html = $this->captureDocument();
        $response = $this->as($customer)->get($this->onAgency($this->agency, "customer/bookings/{$reference}/confirmation"));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString("Confirmation-{$reference}.pdf", (string) $response->headers->get('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());

        $text = $html();
        foreach (['Booking confirmation', 'has confirmed this booking', 'Mrs Amina Bello', 'lead traveller', 'Musa Bello', 'XK7Q2B', 'HTL-55821', 'Breakfast included', 'Balance due', '0.00'] as $expected) {
            $this->assertStringContainsString($expected, $text);
        }
        foreach (['A1234567', '1990-04-02', 'None recorded yet'] as $absent) {
            $this->assertStringNotContainsString($absent, $text);
        }

        $this->staff()->get("/api/v1/agency/bookings/{$reference}/confirmation")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_without_supplier_references_the_document_says_so(): void
    {
        [$reference] = $this->acceptedBooking();
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", ['amount' => '1060.58', 'method' => 'cash', 'paid_at' => now()->toDateString()])->assertCreated();
        $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/status", ['status' => 'confirmed'])->assertOk();

        $html = $this->captureDocument();
        $this->staff()->get("/api/v1/agency/bookings/{$reference}/confirmation")->assertOk();
        $text = $html();
        $this->assertStringContainsString('None recorded yet', $text);
        $this->assertStringContainsString('supplier references have not been added to this booking yet', $text);
        $this->assertStringContainsString('Traveller names have not been added yet', $text);
    }

    public function test_supplier_references_are_validated_and_need_permission(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $this->staff()->putJson("/api/v1/agency/bookings/{$reference}/supplier-references", ['references' => [['label' => '', 'reference' => 'x']]])
            ->assertUnprocessable()->assertJsonValidationErrors('references.0.label');
        $this->staff()->putJson("/api/v1/agency/bookings/{$reference}/supplier-references", ['references' => array_fill(0, 11, ['label' => 'a', 'reference' => 'b'])])
            ->assertUnprocessable()->assertJsonValidationErrors('references');
        $this->staff($this->staffWithRole($this->agency, 'support_officer'))->putJson("/api/v1/agency/bookings/{$reference}/supplier-references", ['references' => []])
            ->assertForbidden();
        // Clearing them works and other agencies cannot touch the booking.
        $this->staff()->putJson("/api/v1/agency/bookings/{$reference}/supplier-references", ['references' => [['label' => 'Hotel', 'reference' => 'H1']]])->assertOk();
        $this->staff()->putJson("/api/v1/agency/bookings/{$reference}/supplier-references", ['references' => []])->assertOk()->assertJsonPath('data.supplier_references', []);
        $other = $this->createAgency('beta-tours');
        $this->staff(agency: $other)->putJson("/api/v1/agency/bookings/{$reference}/supplier-references", ['references' => []])->assertNotFound();
        $this->as($customer)->getJson($this->onAgency($other, "customer/bookings/{$reference}/confirmation"))->assertForbidden(); // not a customer there
    }
}
