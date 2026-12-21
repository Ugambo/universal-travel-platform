<?php

namespace App\Modules\Support\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Support\Http\SupportPresenter;
use App\Modules\Support\Models\SupportTicket;
use App\Modules\Support\Services\SupportService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class AgencySupportController extends Controller
{
    public function __construct(private readonly TenantContext $context, private readonly SupportService $support) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['status' => ['nullable', 'in:active,resolved,closed,all'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);
        $q = SupportTicket::query()->with('opener:id,name')->orderByDesc('last_activity_at')->orderByDesc('id');
        match ($data['status'] ?? 'active') {
            'active' => $q->whereIn('status', SupportTicket::ACTIVE),
            'resolved' => $q->where('status', SupportTicket::RESOLVED),
            'closed' => $q->where('status', SupportTicket::CLOSED),
            default => null,
        };
        $page = $q->paginate($data['per_page'] ?? 20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($t) => SupportPresenter::ticket($t))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()] + SupportPresenter::meta(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:160'],
            'category' => ['required', Rule::in(array_keys(SupportTicket::CATEGORIES))],
            'priority' => ['sometimes', Rule::in(array_keys(SupportTicket::PRIORITIES))],
            'message' => ['required', 'string', 'max:10000'],
        ]);
        $ticket = $this->support->open($this->context->require(), $request->user(), $data);

        return response()->json(['message' => "Request {$ticket->reference} sent to the platform.", 'data' => $this->full($ticket->reference)], 201);
    }

    public function show(string $reference): JsonResponse
    {
        return response()->json(['data' => $this->full($reference), 'meta' => SupportPresenter::meta()]);
    }

    public function reply(Request $request, string $reference): JsonResponse
    {
        $data = $request->validate(['body' => ['required', 'string', 'max:10000']]);
        $this->support->agencyReply($this->context->require(), $this->find($reference), $request->user(), $data['body']);

        return response()->json(['message' => 'Reply sent.', 'data' => $this->full($reference)]);
    }

    public function close(Request $request, string $reference): JsonResponse
    {
        $this->support->agencyClose($this->context->require(), $this->find($reference), $request->user());

        return response()->json(['message' => 'Request closed.', 'data' => $this->full($reference)]);
    }

    private function find(string $reference): SupportTicket
    {
        return SupportTicket::query()->where('reference', $reference)->first() ?? throw ApiException::notFound('Support request not found.');
    }

    private function full(string $reference): array
    {
        return SupportPresenter::ticket($this->find($reference)->load(['opener:id,name', 'messages.author:id,name']), false, true);
    }
}
