<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Modules\Identity\Services\TwoFactorService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Last resort when a staff member or administrator has lost both their phone and their
 * recovery codes and nobody in the console can reset it (for example the only owner).
 * Needs access to the server, and is recorded in the audit log.
 */
class ResetTwoFactor extends Command
{
    protected $signature = 'users:reset-two-factor {email : Sign-in e-mail of the staff member or administrator} {--force : Do not ask for confirmation}';

    protected $description = 'Turn off two-step sign-in for a staff or platform account';

    public function handle(TwoFactorService $twoFactor): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::query()->whereNull('agency_id')->whereIn('type', [User::TYPE_STAFF, User::TYPE_PLATFORM])->where('email', $email)->first();
        if (! $user) {
            $this->error('No staff or administrator account uses that e-mail address.');

            return self::FAILURE;
        }
        if (! $user->hasTwoFactorEnabled()) {
            $this->info('Two-step sign-in is already off for this account.');

            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm("Turn off two-step sign-in for {$user->name} <{$user->email}>? Check who is asking first.")) {
            $this->line('Nothing changed.');

            return self::FAILURE;
        }

        $twoFactor->disable($user, reason: 'reset from the server command line');
        $this->info('Two-step sign-in is off. Ask them to sign in and set it up again straight away.');

        return self::SUCCESS;
    }
}
