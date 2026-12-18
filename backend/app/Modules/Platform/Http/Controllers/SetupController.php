<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Platform\Services\InstallationService;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rules\Password;

/**
 * Web installer. Disabled unless SETUP_TOKEN is configured (>= 32 chars), and
 * permanently disabled once the platform is installed.
 */
class SetupController extends Controller
{
    public function __construct(private readonly InstallationService $installer) {}

    public function status(): JsonResponse
    {
        $installed = $this->installer->isInstalled();

        return response()->json(['data' => [
            'installed' => $installed,
            'web_installer_enabled' => ! $installed && $this->tokenConfigured(),
            'checks' => $installed ? [] : $this->installer->checks(),
        ]]);
    }

    public function install(Request $request): JsonResponse
    {
        if ($this->installer->isInstalled()) {
            throw new ApiException('The platform is already installed. The installer is disabled.', 'already_installed', 410);
        }
        if (! $this->tokenConfigured()) {
            throw ApiException::forbidden('The web installer is disabled. Set SETUP_TOKEN or run `php artisan platform:install`.', 'installer_disabled');
        }

        $data = $request->validate([
            'setup_token' => ['required', 'string'],
            'app_name' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'timezone:all'],
            'admin_name' => ['required', 'string', 'max:255'],
            'admin_email' => ['required', 'email', 'max:255'],
            'admin_password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()->symbols()],
            'allow_agency_self_registration' => ['sometimes', 'boolean'],
        ]);

        if (! hash_equals((string) config('platform.setup_token'), $data['setup_token'])) {
            throw ApiException::forbidden('Invalid setup token.', 'invalid_setup_token');
        }

        $admin = $this->installer->install($data);

        return response()->json(['message' => 'Installation complete. Sign in to the platform console.', 'data' => ['admin_email' => $admin->email]], 201);
    }

    private function tokenConfigured(): bool
    {
        return strlen((string) config('platform.setup_token')) >= 32;
    }
}
