<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Support\CheckResult;

/** An external inventory provider an agency can connect with its own account. */
interface IntegrationProvider
{
    public function key(): string;

    public function label(): string;

    /** flights | hotels | insurance | messaging */
    public function category(): string;

    /** One line shown to agencies: what the provider does and what account they need. */
    public function description(): string;

    /**
     * Credential fields the agency fills in.
     *
     * @return array<string, array{label: string, secret: bool, required: bool, hint?: string, options?: array<string, string>}>
     */
    public function credentialFields(): array;

    /** A format problem with the credentials for this mode, or null when they look right. */
    public function credentialProblem(array $credentials, string $mode): ?string;

    /** Calls the provider with the stored credentials. */
    public function checkCredentials(IntegrationConnection $connection): CheckResult;
}
