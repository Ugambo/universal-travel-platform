<?php

namespace App\Console\Commands;

use Database\Seeders\InitialAgencySeeder;
use Illuminate\Console\Command;

class CreateInitialAgency extends Command
{
    protected $signature = 'platform:initial-agency {--owner-name= : Agency owner name} {--owner-email= : Agency owner e-mail (receives a set-password invitation)}';

    protected $description = 'Create the initial agency from database/seeders/data/initial_agency.json and invite its owner.';

    public function handle(): int
    {
        $name = $this->option('owner-name') ?: $this->ask('Agency owner name');
        $email = $this->option('owner-email') ?: $this->ask('Agency owner e-mail');
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid owner e-mail is required.');

            return self::FAILURE;
        }

        $agency = (new InitialAgencySeeder)->create($name, $email);
        $this->info("Created agency {$agency->name} ({$agency->slug}). An invitation to set a password was sent to {$email}.");

        return self::SUCCESS;
    }
}
