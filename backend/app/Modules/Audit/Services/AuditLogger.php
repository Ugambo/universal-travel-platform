<?php

namespace App\Modules\Audit\Services;

use App\Modules\Audit\Models\AuditLog;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

class AuditLogger
{
    private const REDACT = ['password', 'remember_token', 'passport_number', 'nin', 'secret', 'secret_key', 'api_key', 'token', 'verification_token'];

    public function __construct(private readonly TenantContext $context, private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $old
     * @param  array<string, mixed>  $new
     * @param  array<string, mixed>  $context
     */
    public function log(string $action, ?Model $subject = null, array $old = [], array $new = [], array $context = [], ?int $agencyId = null, ?int $userId = null): AuditLog
    {
        $request = $this->request ?? request();

        return AuditLog::query()->create([
            'agency_id' => $agencyId ?? $this->context->id() ?? ($subject?->getAttribute('agency_id')),
            'user_id' => $userId ?? $request?->user()?->getKey(),
            'action' => $action,
            'subject_type' => $subject ? class_basename($subject) : null,
            'subject_id' => $subject?->getKey(),
            'old_values' => $old ? $this->redact($old) : null,
            'new_values' => $new ? $this->redact($new) : null,
            'context' => $context ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request ? mb_substr((string) $request->userAgent(), 0, 500) : null,
        ]);
    }

    /** Log only the attributes that changed on a model that was just saved. */
    public function logChanges(string $action, Model $model, array $context = []): ?AuditLog
    {
        $changes = collect($model->getChanges())->except(['updated_at'])->all();
        if ($changes === []) {
            return null;
        }
        $old = collect($model->getOriginal())->only(array_keys($changes))->all();

        return $this->log($action, $model, $old, $changes, $context);
    }

    private function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (in_array($key, self::REDACT, true)) {
                $values[$key] = '[redacted]';
            } elseif (is_array($value)) {
                $values[$key] = $this->redact($value);
            }
        }

        return $values;
    }
}
