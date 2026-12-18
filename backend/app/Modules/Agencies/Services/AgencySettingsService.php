<?php

namespace App\Modules\Agencies\Services;

use App\Modules\Agencies\Models\Agency;
use App\Modules\Agencies\Models\AgencySetting;
use App\Modules\Agencies\Support\AgencySettingsSchema;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

class AgencySettingsService
{
    public function __construct(private readonly TenantContext $context, private readonly AuditLogger $audit) {}

    /** @return array<string, array<string, mixed>> Defaults overlaid with stored values. */
    public function all(Agency $agency, bool $publicOnly = false): array
    {
        $settings = AgencySettingsSchema::defaults();
        $groups = AgencySettingsSchema::groupNames($publicOnly);

        $rows = $this->context->runAs($agency, fn () => AgencySetting::query()->whereIn('group', $groups)->get());
        foreach ($rows as $row) {
            if (array_key_exists($row->key, $settings[$row->group] ?? [])) {
                $settings[$row->group][$row->key] = $row->value;
            }
        }

        return array_intersect_key($settings, array_flip($groups));
    }

    /** @param array<string, array<string, mixed>> $values validated against AgencySettingsSchema::rules() */
    public function update(Agency $agency, array $values): array
    {
        $before = $this->all($agency);
        $known = AgencySettingsSchema::defaults();

        $this->context->runAs($agency, function () use ($values, $known) {
            DB::transaction(function () use ($values, $known) {
                foreach ($values as $group => $pairs) {
                    foreach ((array) $pairs as $key => $value) {
                        if (! array_key_exists($key, $known[$group] ?? [])) {
                            continue; // schema is the allow-list
                        }
                        AgencySetting::query()->updateOrCreate(['group' => $group, 'key' => $key], ['value' => $value]);
                    }
                }
            });
        });

        $after = $this->all($agency);
        $changedOld = [];
        $changedNew = [];
        foreach ($after as $group => $pairs) {
            foreach ($pairs as $key => $value) {
                if (($before[$group][$key] ?? null) !== $value) {
                    $changedOld["$group.$key"] = $before[$group][$key] ?? null;
                    $changedNew["$group.$key"] = $value;
                }
            }
        }
        if ($changedNew) {
            $this->audit->log('agency.settings.updated', $agency, $changedOld, $changedNew, agencyId: $agency->getKey());
        }

        return $after;
    }
}
