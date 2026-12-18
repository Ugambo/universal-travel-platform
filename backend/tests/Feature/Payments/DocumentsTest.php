<?php

namespace Tests\Feature\Payments;

class DocumentsTest extends PaymentsTestCase
{
    private function recordPayment(string $reference, string $amount): string
    {
        return $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/payments", [
            'amount' => $amount, 'method' => 'bank_transfer', 'paid_at' => now()->toDateString(),
        ])->assertCreated()->json('data.reference');
    }

    private function assertPdf($response, string $filenamePart): void
    {
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString($filenamePart, (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringStartsWith('%PDF-', $response->getContent());
    }

    public function test_invoices_and_receipts_are_numbered_sequentially_per_agency(): void
    {
        [$first, $customer] = $this->acceptedBooking();
        [$second] = $this->acceptedBooking($this->verifiedCustomer('second@example.com'));
        $year = now()->year;

        $this->assertPdf($this->staff()->get("/api/v1/agency/bookings/{$first}/invoice"), "INV-{$year}-000001");
        // Downloading again keeps the number; a second booking gets the next one.
        $this->assertPdf($this->staff()->get("/api/v1/agency/bookings/{$first}/invoice"), "INV-{$year}-000001");
        $this->assertPdf($this->staff()->get("/api/v1/agency/bookings/{$second}/invoice"), "INV-{$year}-000002");
        $this->assertSame("INV-{$year}-000001", $this->booking($first)->invoice_number);
        $this->assertDatabaseHas('audit_logs', ['action' => 'invoice.issued']);

        $pay1 = $this->recordPayment($first, '100.00');
        $pay2 = $this->recordPayment($first, '960.58');
        $this->assertSame("RCT-{$year}-000001", $this->payment($pay1)->receipt_number);
        $this->assertSame("RCT-{$year}-000002", $this->payment($pay2)->receipt_number);
        $this->assertPdf($this->staff()->get("/api/v1/agency/payments/{$pay2}/receipt"), "RCT-{$year}-000002");

        // The customer downloads their own documents.
        $this->assertPdf($this->as($customer)->get($this->onAgency($this->agency, "customer/bookings/{$first}/invoice")), "INV-{$year}-000001");
        $this->assertPdf($this->as($customer)->get($this->onAgency($this->agency, "customer/bookings/{$first}/payments/{$pay1}/receipt")), "RCT-{$year}-000001");
        $quotation = $this->booking($first)->accepted_quotation_id;
        $this->assertPdf($this->as($customer)->get($this->onAgency($this->agency, "customer/bookings/{$first}/quotations/{$quotation}/pdf")), $first);
        $this->assertPdf($this->staff()->get("/api/v1/agency/quotations/{$quotation}/pdf"), $first);
    }

    public function test_documents_are_unavailable_until_earned_and_drafts_stay_private(): void
    {
        $customer = $this->verifiedCustomer();
        $reference = $this->as($customer)->postJson($this->onAgency($this->agency, 'bookings'), [
            'package_slug' => 'dubai-city-break', 'adults' => 1, 'first_name' => 'Amina', 'last_name' => 'Bello', 'email' => $customer->email,
        ])->assertCreated()->json('data.reference');
        $draft = $this->staff()->postJson("/api/v1/agency/bookings/{$reference}/quotations", [
            'items' => [['description' => 'Package', 'quantity' => 1, 'unit_price' => '900']],
            'valid_until' => now()->addDays(7)->toDateString(),
        ])->assertCreated()->json('data.id');
        $this->reset();

        $this->staff()->getJson("/api/v1/agency/bookings/{$reference}/invoice")->assertConflict()->assertJsonPath('code', 'invoice_not_available');
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/invoice"))->assertConflict();
        // Staff can preview a draft quotation; the customer cannot see it.
        $this->assertPdf($this->staff()->get("/api/v1/agency/quotations/{$draft}/pdf"), $reference);
        $this->as($customer)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/quotations/{$draft}/pdf"))->assertNotFound();

        // An unfinished online payment has no receipt.
        [$accepted, $payer] = $this->acceptedBooking($this->verifiedCustomer('second@example.com'));
        $this->gateway('paystack', self::PAYSTACK_SECRET);
        $this->fakePaystack([$this->paystackVerify('abandoned')]);
        $payRef = $this->as($payer)->postJson($this->onAgency($this->agency, "customer/bookings/{$accepted}/payments"), ['purpose' => 'full', 'gateway' => 'paystack'])
            ->assertCreated()->json('data.reference');
        $this->as($payer)->getJson($this->onAgency($this->agency, "customer/bookings/{$accepted}/payments/{$payRef}/receipt"))
            ->assertConflict()->assertJsonPath('code', 'receipt_not_available');
        $this->staff()->getJson("/api/v1/agency/payments/{$payRef}/receipt")->assertConflict();

        // Permissions: content managers get nothing.
        $this->staff($this->staffWithRole($this->agency, 'content_manager'))->getJson("/api/v1/agency/payments/{$payRef}/receipt")->assertForbidden();
    }

    public function test_documents_do_not_cross_agencies_or_customers(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $payRef = $this->recordPayment($reference, '1060.58');

        $other = $this->createAgency('other-travel');
        $this->staff($this->ownerOf($other), $other)->getJson("/api/v1/agency/bookings/{$reference}/invoice")->assertNotFound();
        $this->staff($this->ownerOf($other), $other)->getJson("/api/v1/agency/payments/{$payRef}/receipt")->assertNotFound();

        $stranger = $this->verifiedCustomer('stranger@example.com');
        $this->as($stranger)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/invoice"))->assertNotFound();
        $this->as($stranger)->getJson($this->onAgency($this->agency, "customer/bookings/{$reference}/payments/{$payRef}/receipt"))->assertNotFound();
        // A payment reference from another booking is not served under this one.
        [$mine] = $this->acceptedBooking($stranger);
        $this->as($stranger)->getJson($this->onAgency($this->agency, "customer/bookings/{$mine}/payments/{$payRef}/receipt"))->assertNotFound();
    }
}
