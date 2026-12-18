<?php

namespace App\Modules\Payments\Gateways;

final class CredentialCheck
{
    public function __construct(public readonly bool $ok, public readonly string $message) {}
}
