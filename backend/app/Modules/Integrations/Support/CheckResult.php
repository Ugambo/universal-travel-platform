<?php

namespace App\Modules\Integrations\Support;

final class CheckResult
{
    public function __construct(public readonly bool $ok, public readonly string $message) {}
}
