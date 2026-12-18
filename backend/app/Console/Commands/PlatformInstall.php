<?php

namespace App\Console\Commands;

use App\Modules\Platform\Services\InstallationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class PlatformInstall extends Command
{
    protected $signature = 'platform:install
        {--app-name= : Platform display name}
        {--timezone=UTC : Default platform timezone}
        {--admin-name= : Super admin name}
        {--admin-email= : Super admin e-mail}
        {--no-self-registration : Disable public agency sign-up}';

    protected $description = 'Install the platform: permissions, plans and the first super administrator (password is prompted, never defaulted).';

    public function handle(InstallationService $installer): int
    {
        if ($installer->isInstalled()) {
            $this->error('The platform is already installed.');

            return self::FAILURE;
        }

        foreach ($installer->checks() as $check) {
            $this->line(sprintf('  %s %s%s', $check['ok'] ? '<info>✔</info>' : '<comment>!</comment>', $check['label'], ! empty($check['warning']) ? " — {$check['warning']}" : ''));
        }

        $data = [
            'app_name' => $this->option('app-name') ?: $this->ask('Platform name', config('platform.name')),
            'timezone' => $this->option('timezone') ?: 'UTC',
            'admin_name' => $this->option('admin-name') ?: $this->ask('Super admin name'),
            'admin_email' => $this->option('admin-email') ?: $this->ask('Super admin e-mail'),
            'admin_password' => $this->secret('Super admin password (min 12 chars, mixed case, number, symbol)'),
            'allow_agency_self_registration' => ! $this->option('no-self-registration'),
        ];
        $data['admin_password_confirmation'] = $this->secret('Confirm password');

        $validator = Validator::make($data, [
            'app_name' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'timezone:all'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email'],
            'admin_password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $admin = $installer->install($data);
        $this->info("Installed. Super admin: {$admin->email}. The web installer is now disabled.");
        $this->line('Next: php artisan platform:initial-agency --owner-email=... to create the initial agency.');

        return self::SUCCESS;
    }
}
