<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Tenancy\TenantContext;
use App\Support\Query\ListQuery;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuditLogController extends Controller
{
    /** Agency audit trail: only rows of the current agency. */
    public function agency(Request $request, TenantContext $context): JsonResponse
    {
        return $this->respond($request, AuditLog::query()->where('agency_id', $context->require()->getKey()));
    }

    /** Platform audit trail: all rows, optionally filtered by agency uuid. */
    public function platform(Request $request): JsonResponse
    {
        $query = AuditLog::query();
        if ($uuid = $request->query('agency')) {
            $query->whereHas('agency', fn (Builder $q) => $q->where('uuid', $uuid));
        }

        return $this->respond($request, $query);
    }

    private function respond(Request $request, Builder $query): JsonResponse
    {
        if ($action = $request->query('action')) {
            $query->where('action', 'like', addcslashes((string) $action, '%_\\').'%');
        }
        if ($from = $request->date('from')) {
            $query->where('created_at', '>=', $from->startOfDay());
        }
        if ($to = $request->date('to')) {
            $query->where('created_at', '<=', $to->endOfDay());
        }
        $page = ListQuery::paginate($query->with('user:id,name,email'), $request, ['action', 'subject_type'], ['created_at', 'action']);

        return response()->json([
            'data' => collect($page->items())->map(fn (AuditLog $l) => [
                'id' => $l->id,
                'action' => $l->action,
                'subject_type' => $l->subject_type,
                'subject_id' => $l->subject_id,
                'user' => $l->user?->only(['id', 'name', 'email']),
                'old_values' => $l->old_values,
                'new_values' => $l->new_values,
                'context' => $l->context,
                'ip_address' => $l->ip_address,
                'created_at' => $l->created_at?->toIso8601String(),
            ]),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()],
        ]);
    }
}
