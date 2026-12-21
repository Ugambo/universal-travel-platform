<?php

namespace App\Modules\Platform\Models;

use App\Modules\Platform\Support\PlatformSettingCache;
use Illuminate\Database\Eloquent\Model;

class PlatformSetting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    protected function casts(): array
    {
        return ['value' => 'json'];
    }

    /** Read once per request: several services consult the same settings. */
    public static function get(string $key, mixed $default = null): mixed
    {
        $cache = app(PlatformSettingCache::class);
        if (! array_key_exists($key, $cache->values)) {
            $cache->values[$key] = static::query()->find($key)?->value;
        }

        return $cache->values[$key] ?? $default;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        unset(app(PlatformSettingCache::class)->values[$key]);
    }
}
