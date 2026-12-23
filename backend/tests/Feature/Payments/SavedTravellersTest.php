<?php

namespace Tests\Feature\Payments;

use App\Models\User;
use App\Modules\Customers\Models\Customer;
use Illuminate\Support\Facades\DB;

class SavedTravellersTest extends PaymentsTestCase
{
    private function travellers(User $customer): string
    {
        return $this->onAgency($this->agency, 'customer/travellers');
    }

    private function save(User $customer, array $data): array
    {
        return $this->as($customer)->postJson($this->travellers($customer), $data)->assertCreated()->json('data');
    }

    public function test_customers_manage_saved_travellers_and_passports_stay_masked(): void
    {
        $customer = $this->verifiedCustomer();
        $this->as($customer)->postJson($this->travellers($customer), ['first_name' => 'Musa'])->assertUnprocessable()->assertJsonValidationErrors('last_name');

        $musa = $this->save($customer, ['title' => 'Mr', 'first_name' => 'Musa', 'last_name' => 'Bello', 'relationship' => 'Husband', 'date_of_birth' => '1988-01-15',
            'nationality' => 'ng', 'passport_number' => 'b9876543', 'passport_expiry' => '2030-05-01']);
        $this->assertSame(['•••••543', true, 'NG'], [$musa['passport_number'], $musa['has_passport'], $musa['nationality']]);
        $this->assertStringNotContainsString('B9876543', (string) DB::table('travellers')->value('passport_number'), 'encrypted at rest');

        // Updating without a passport number keeps it; clear_passport removes it.
        $this->as($customer)->putJson($this->travellers($customer).'/'.$musa['id'], ['relationship' => 'Spouse'])->assertOk()
            ->assertJsonPath('data.relationship', 'Spouse')->assertJsonPath('data.has_passport', true);
        $this->as($customer)->putJson($this->travellers($customer).'/'.$musa['id'], ['clear_passport' => true])->assertOk()
            ->assertJsonPath('data.has_passport', false)->assertJsonPath('data.passport_expiry', null);

        // Another customer of the same agency cannot see or change them.
        $other = $this->verifiedCustomer('other@example.com');
        $this->as($other)->getJson($this->travellers($other))->assertOk()->assertJsonCount(0, 'data');
        $this->as($other)->putJson($this->travellers($other).'/'.$musa['id'], ['first_name' => 'X'])->assertNotFound();
        $this->as($other)->deleteJson($this->travellers($other).'/'.$musa['id'])->assertNotFound();

        for ($i = 1; $i < 20; $i++) {
            $this->save($customer, ['first_name' => "Child{$i}", 'last_name' => 'Bello']);
        }
        $this->as($customer)->postJson($this->travellers($customer), ['first_name' => 'One', 'last_name' => 'Toomany'])
            ->assertConflict()->assertJsonPath('code', 'too_many_saved_travellers');
        $this->as($customer)->deleteJson($this->travellers($customer).'/'.$musa['id'])->assertOk();
        $this->as($customer)->getJson($this->travellers($customer))->assertOk()->assertJsonCount(19, 'data');
        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.traveller_deleted']);
    }

    public function test_a_booking_is_completed_from_a_saved_traveller_on_the_server(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $musa = $this->save($customer, ['first_name' => 'Musa', 'last_name' => 'Bello', 'date_of_birth' => '1988-01-15', 'nationality' => 'NG', 'passport_number' => 'B9876543', 'passport_expiry' => '2030-05-01']);

        $this->as($customer)->putJson($this->onAgency($this->agency, "customer/bookings/{$reference}/travellers"), ['travellers' => [
            ['traveller_type' => 'adult', 'first_name' => 'Amina', 'last_name' => 'Bello'],
            ['traveller_type' => 'adult', 'first_name' => 'Musa', 'last_name' => 'Bello', 'saved_traveller_id' => $musa['id']],
        ]])->assertOk()->assertJsonPath('data.travellers.0.first_name', 'Amina')->assertJsonPath('data.travellers.0.is_lead', true)
            ->assertJsonPath('data.travellers.1.passport_number', '•••••543')->assertJsonPath('data.travellers.1.date_of_birth', '1988-01-15');

        // Staff allowed to see sensitive data get the real number: it was copied, not typed.
        $this->staff()->getJson("/api/v1/agency/bookings/{$reference}")->assertOk()->assertJsonPath('data.travellers.1.passport_number', 'B9876543');

        // Someone else's saved traveller cannot be used.
        $stranger = $this->verifiedCustomer('stranger@example.com');
        $theirs = $this->save($stranger, ['first_name' => 'Secret', 'last_name' => 'Person', 'passport_number' => 'Z1111111']);
        $this->as($customer)->putJson($this->onAgency($this->agency, "customer/bookings/{$reference}/travellers"), ['travellers' => [
            ['traveller_type' => 'adult', 'first_name' => 'Secret', 'last_name' => 'Person', 'saved_traveller_id' => $theirs['id']],
        ]])->assertNotFound();
        $this->staff()->getJson("/api/v1/agency/bookings/{$reference}")->assertJsonPath('data.travellers.1.passport_number', 'B9876543');
    }

    public function test_booking_travellers_can_be_saved_to_the_profile_without_duplicates(): void
    {
        [$reference, $customer] = $this->acceptedBooking();
        $put = fn (array $rows) => $this->as($customer)->putJson($this->onAgency($this->agency, "customer/bookings/{$reference}/travellers"), ['travellers' => $rows, 'save_to_profile' => true])->assertOk();

        $put([
            ['traveller_type' => 'adult', 'first_name' => 'Amina', 'last_name' => 'Bello', 'date_of_birth' => '1990-04-02', 'passport_number' => 'A1234567'],
            ['traveller_type' => 'adult', 'first_name' => 'Musa', 'last_name' => 'Bello'],
        ]);
        $put([
            ['traveller_type' => 'adult', 'first_name' => 'amina', 'last_name' => 'BELLO', 'date_of_birth' => '1990-04-02', 'nationality' => 'NG'],
            ['traveller_type' => 'adult', 'first_name' => 'Musa', 'last_name' => 'Bello'],
        ]);

        $saved = $this->as($customer)->getJson($this->travellers($customer))->assertOk()->json('data');
        $this->assertCount(2, $saved);
        $amina = collect($saved)->firstWhere('date_of_birth', '1990-04-02');
        $this->assertSame([true, 'NG'], [$amina['has_passport'], $amina['nationality']]);
    }

    public function test_staff_see_a_customers_saved_travellers_within_their_agency_only(): void
    {
        $customer = $this->verifiedCustomer();
        $this->save($customer, ['first_name' => 'Musa', 'last_name' => 'Bello', 'passport_number' => 'B9876543']);
        $id = $this->tenant()->runAs($this->agency, fn () => Customer::query()->where('user_id', $customer->id)->value('id'));

        $this->staff()->getJson("/api/v1/agency/customers/{$id}/travellers")->assertOk()->assertJsonPath('data.0.passport_number', 'B9876543');
        $this->staff($this->staffWithRole($this->agency, 'support_officer'))->getJson("/api/v1/agency/customers/{$id}/travellers")->assertOk()
            ->assertJsonPath('data.0.passport_number', '•••••543');
        $this->staff($this->staffWithRole($this->agency, 'finance_officer'))->getJson("/api/v1/agency/customers/{$id}/travellers")->assertOk();
        $this->staff($this->staffWithRole($this->agency, 'content_manager'))->getJson("/api/v1/agency/customers/{$id}/travellers")->assertForbidden();

        $other = $this->createAgency('beta-tours');
        $this->staff(agency: $other)->getJson("/api/v1/agency/customers/{$id}/travellers")->assertNotFound();
    }
}
