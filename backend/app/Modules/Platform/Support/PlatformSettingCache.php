<?php

namespace App\Modules\Platform\Support;

/**
 * Platform settings already read during this request (or queued job). Bound as a
 * scoped instance, so it starts empty for every request and job and never serves a
 * value across them.
 */
final class PlatformSettingCache
{
    /** @var array<string, mixed> key => stored value (null when the key has no row) */
    public array $values = [];
}
