<?php

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;

class TenantContextMissing extends RuntimeException
{
    public function __construct(string $message = 'No agency context is set for a tenant-owned operation.')
    {
        parent::__construct($message);
    }
}
