<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Services\AccessControl;
use App\Modules\Support\Http\SupportPresenter;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PlatformSupportController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly SupportService $support, private readonly AccessControl $access) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'status' => ['nullable', 'in:active,open,in_progress,waiting_on_agency,resolved,closed,all'],
            'priority' => ['nullable', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'category' => ['nullable', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'assigned' => ['nullable', 'string', 'max:20'], // me | none | user id
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);
        $page = $this->context->withoutTenancy(function () use ($data, $request) {
            $q = SupportTicket::query()->with(['agency:id,uuid,name,slug,status', 'opener:id,name', 'assignee:id,name'])
                ->orderByRaw("case priority when 'urgent' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")
                ->orderByDesc('last_activity_at');
            $status = $data['status'] ?? 'active';
            if ($status === 'active') {
                $q->whereIn('status', SupportTicket::ACTIVE);
            } elseif ($status !== 'all') {
                $q->where('status', $status);
            }
            foreach (['priority', 'category'] as $f) {
                if (! empty($data[$f])) {
                    $q->where($f, $data[$f]);
                }
            }
            match ($data['assigned'] ?? null) {
                null, '' => null,
                'me' => $q->where('assigned_to', $request->user()->getKey()),
                'none' => $q->whereNull('assigned_to'),
                default => $q->where('assigned_to', (int) $data['assigned']),
            };
            if (! empty($data['search'])) {
                $term = '%'.addcslashes($data['search'], '%_\\').'%';
                $q->where(fn ($w) => $w->where('reference', 'like', $term)->orWhere('subject', 'like', $term)->orWhereHas('agency', fn ($a) => $a->where('name', 'like', $term)));
            }

            return $q->paginate($data['per_page'] ?? 25);
        });

        return response()->json([
            'data' => collect($page->items())->map(fn ($t) => SupportPresenter::ticket($t, true))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'assignees' => $this->assignees()] + SupportPresenter::meta(),
        ]);
    }

    public function show(string $reference): JsonResponse
    {
        return response()->json(['data' => $this->full($reference), 'meta' => ['assignees' => $this->assignees()] + SupportPresenter::meta()]);
    }

    public function reply(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate([
            'body' => ['required', 'string', 'max:10000'],
            'internal' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'nullable', 'in:in_progress,waiting_on_agency,resolved'],
        ]);
        $this->support->platformReply($this->find($reference), $request->user(), $data);

        return response()->json(['message' => ($data['internal'] ?? false) ? 'Note added.' : 'Reply sent to the agency.', 'data' => $this->full($reference)]);
    }

    public function update(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate([
            'status' => ['sometimes', Rule::in(SupportTicket::STATUSES)],
            'priority' => ['sometimes', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
        ]);
        $this->support->platformUpdate($this->find($reference), $request->user(), $data);

        return response()->json(['message' => 'Saved.', 'data' => $this->full($reference)]);
    }

    private function find(string $reference): SupportTicket
    {
        return $this->context->withoutTenancy(fn () => SupportTicket::query()->with('agency')->where('reference', $reference)->first())
            ?? throw ApiException::notFound('Support request not found.');
    }

    private function full(string $reference): array
    {
        return $this->context->withoutTenancy(fn () => SupportPresenter::ticket(
            $this->find($reference)->load(['opener:id,name', 'assignee:id,name', 'messages.author:id,name']), true, true));
    }

    /** @return list<array{id: int, name: string}> */
    private function assignees(): array
    {
        return User::query()->where('type', User::TYPE_PLATFORM)->where('status', User::STATUS_ACTIVE)->with('platformRole.permissions')->orderBy('name')->get()
            ->filter(fn (User $u) => $this->access->platformCan($u, 'platform.support.manage'))
            ->map(fn (User $u) => ['id' => $u->id, 'name' => $u->name])->values()->all();
    }
}
