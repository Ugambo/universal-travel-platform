<?php

namespace App\Modules\Tenancy\Exceptions;

use RuntimeException;

class CrossTenantWriteAttempt extends RuntimeException {}
