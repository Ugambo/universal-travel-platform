<?php

namespace App\Modules\Platform\Services;

use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Identity\Services\PermissionRegistrar;
use App\Modules\Platform\Models\PlatformSetting;
use Database\Seeders\SubscriptionPlanSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * First-run installation. Creates the first platform administrator with a
 * password chosen by the installer (no defaults), stores platform settings and
 * then permanently locks the installer.
 */
class InstallationService
{
    public function __construct(private readonly PermissionRegistrar $permissions, private readonly AuditLogger $audit) {}

    public function isInstalled(): bool
    {
        try {
            return PlatformSetting::get('installed_at') !== null;
        } catch (Throwable) {
            return false;
        }
    }

    /** Environment checks shown by the setup wizard (read-only, no secrets). */
    public function checks(): array
    {
        $db = true;
        try {
            DB::connection()->getPdo();
        } catch (Throwable) {
            $db = false;
        }
        $storage = true;
        try {
            Storage::disk(config('platform.media_disk'))->put('.install-check', 'ok');
            Storage::disk(config('platform.media_disk'))->delete('.install-check');
        } catch (Throwable) {
            $storage = false;
        }

        return [
            ['key' => 'database', 'label' => 'Database connection ('.config('database.default').')', 'ok' => $db],
            ['key' => 'storage', 'label' => 'Media storage writable ('.config('platform.media_disk').')', 'ok' => $storage],
            ['key' => 'mail', 'label' => 'Mail transport ('.config('mail.default').')', 'ok' => config('mail.default') !== 'log' && config('mail.default') !== 'array', 'warning' => in_array(config('mail.default'), ['log', 'array'], true) ? 'E-mails are written to the log, not delivered.' : null],
            ['key' => 'queue', 'label' => 'Queue connection ('.config('queue.default').')', 'ok' => config('queue.default') !== 'sync'],
            ['key' => 'app_key', 'label' => 'Application key set', 'ok' => ! empty(config('app.key'))],
            ['key' => 'debug', 'label' => 'Debug mode disabled', 'ok' => ! config('app.debug'), 'warning' => config('app.debug') ? 'Disable APP_DEBUG in production.' : null],
        ];
    }

    /** @param array{app_name: string, timezone: string, admin_name: string, admin_email: string, admin_password: string, allow_agency_self_registration?: bool} $data */
    public function install(array $data): User
    {
        return DB::transaction(function () use ($data) {
            // Lock row to prevent two concurrent installs.
            $existing = PlatformSetting::query()->lockForUpdate()->find('installed_at');
            if ($existing !== null && $existing->value !== null) {
                throw new \RuntimeException('The platform is already installed.');
            }

            $this->permissions->sync();
            (new SubscriptionPlanSeeder)->run();

            $admin = new User(['name' => $data['admin_name'], 'email' => Str::lower($data['admin_email']), 'password' => $data['admin_password']]);
            $admin->type = User::TYPE_PLATFORM;
            $admin->status = User::STATUS_ACTIVE;
            $admin->platform_role_id = $this->permissions->systemRole('platform_super_admin')->getKey();
            $admin->email_verified_at = now();
            $admin->save();

            PlatformSetting::put('app_name', $data['app_name']);
            PlatformSetting::put('default_timezone', $data['timezone']);
            PlatformSetting::put('allow_agency_self_registration', (bool) ($data['allow_agency_self_registration'] ?? true));
            PlatformSetting::put('installed_at', now()->toIso8601String());

            $this->audit->log('platform.installed', $admin, [], ['admin' => $admin->email], userId: $admin->getKey());

            return $admin;
        });
    }
}
