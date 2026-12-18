<?php

namespace Tests\Feature\Platform;

use App\Models\User;
use App\Modules\Platform\Models\PlatformSetting;
use Tests\TestCase;

class InstallationTest extends TestCase
{
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'setup_token' => str_repeat('t', 40),
            'app_name' => 'TravelCloud', 'timezone' => 'Africa/Lagos',
            'admin_name' => 'Root', 'admin_email' => 'root@platform.test',
            'admin_password' => 'Very-Strong-Passw0rd!', 'admin_password_confirmation' => 'Very-Strong-Passw0rd!',
        ], $overrides);
    }

    public function test_web_installer_is_disabled_without_a_setup_token(): void
    {
        $this->getJson('/api/v1/setup/status')->assertOk()->assertJsonPath('data.installed', false)->assertJsonPath('data.web_installer_enabled', false);
        $this->postJson('/api/v1/setup', $this->payload())->assertForbidden()->assertJsonPath('code', 'installer_disabled');
    }

    public function test_installer_requires_the_correct_token_and_locks_after_success(): void
    {
        config(['platform.setup_token' => str_repeat('t', 40)]);

        $this->postJson('/api/v1/setup', $this->payload(['setup_token' => str_repeat('x', 40)]))->assertForbidden()->assertJsonPath('code', 'invalid_setup_token');
        $this->postJson('/api/v1/setup', $this->payload(['admin_password' => 'weak', 'admin_password_confirmation' => 'weak']))->assertUnprocessable();

        $this->postJson('/api/v1/setup', $this->payload())->assertCreated();
        $admin = User::query()->where('email', 'root@platform.test')->firstOrFail();
        $this->assertTrue($admin->isPlatformUser());
        $this->assertSame('TravelCloud', PlatformSetting::get('app_name'));

        $this->postJson('/api/v1/setup', $this->payload(['admin_email' => 'second@platform.test']))->assertStatus(410);
        $this->getJson('/api/v1/setup/status')->assertJsonPath('data.installed', true)->assertJsonPath('data.web_installer_enabled', false);

        $this->postJson('/api/v1/auth/login', ['email' => 'root@platform.test', 'password' => 'Very-Strong-Passw0rd!', 'portal' => 'staff'])
            ->assertOk()->assertJsonPath('data.user.type', 'platform');
        $this->getJson('/api/v1/admin/overview')->assertOk();
    }
}
