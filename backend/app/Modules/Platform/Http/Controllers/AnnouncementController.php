<?php

namespace App\Modules\Platform\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Platform\Jobs\SendAnnouncementEmails;
use App\Modules\Platform\Models\PlatformAnnouncement;
use App\Modules\Platform\Models\SubscriptionPlan;
use App\Modules\Platform\Services\SubscriptionService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** System notifications: the platform publishes, agency staff read them in their console (and optionally by e-mail). */
class AnnouncementController extends Controller
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function index(Request $request): JsonResponse
    {
        $page = PlatformAnnouncement::query()->with('author:id,name')->orderByRaw('published_at is null desc')->orderByDesc('published_at')->orderByDesc('id')
            ->paginate((int) $request->integer('per_page', 20) ?: 20);

        return response()->json([
            'data' => collect($page->items())->map(fn ($a) => $this->present($a, true))->all(),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(),
                'plans' => SubscriptionPlan::query()->orderBy('sort_order')->get(['key', 'name'])],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $this->validated($request);
        $a = new PlatformAnnouncement($data);
        $a->created_by = $request->user()->getKey();
        $a->save();
        $this->audit->log('platform.announcement.created', $a, [], ['title' => $a->title], userId: $request->user()->getKey());

        return response()->json(['message' => 'Draft saved.', 'data' => $this->present($a->load('author'), true)], 201);
    }

    public function update(Request $request, PlatformAnnouncement $announcement): JsonResponse
    {
        $data = $this->validated($request, $announcement);
        $announcement->fill($data)->save();
        $this->audit->logChanges('platform.announcement.updated', $announcement);

        return response()->json(['message' => 'Saved.', 'data' => $this->present($announcement->load('author'), true)]);
    }

    public function publish(Request $request, PlatformAnnouncement $announcement): JsonResponse
    {
        $data = $request->validate(['send_email' => ['sometimes', 'boolean']]);
        if ($announcement->published_at !== null) {
            throw ApiException::conflict('This notice is already published.', 'already_published');
        }
        DB::transaction(function () use ($announcement, $data) {
            $announcement->published_at = now();
            $announcement->save();
            if ($data['send_email'] ?? false) {
                SendAnnouncementEmails::dispatch($announcement->getKey());
            }
        });
        $this->audit->log('platform.announcement.published', $announcement, [], ['title' => $announcement->title, 'send_email' => (bool) ($data['send_email'] ?? false)], userId: $request->user()->getKey());

        return response()->json(['message' => ($data['send_email'] ?? false) ? 'Published. E-mails are being sent to agencies.' : 'Published.', 'data' => $this->present($announcement->load('author'), true)]);
    }

    /** Ends the notice now; it stays in the list for the record. */
    public function end(Request $request, PlatformAnnouncement $announcement): JsonResponse
    {
        if ($announcement->published_at === null) {
            throw ApiException::conflict('Drafts can be deleted instead.', 'not_published');
        }
        $announcement->ends_at = now();
        $announcement->save();
        $this->audit->log('platform.announcement.ended', $announcement, [], ['title' => $announcement->title], userId: $request->user()->getKey());

        return response()->json(['message' => 'The notice is no longer shown.', 'data' => $this->present($announcement->load('author'), true)]);
    }

    public function destroy(Request $request, PlatformAnnouncement $announcement): JsonResponse
    {
        if ($announcement->published_at !== null) {
            throw ApiException::conflict('Published notices are kept for the record. End it instead.', 'already_published');
        }
        $announcement->delete();
        $this->audit->log('platform.announcement.deleted', $announcement, ['title' => $announcement->title], userId: $request->user()->getKey());

        return response()->json(['message' => 'Draft deleted.']);
    }

    /** Agency staff: notices showing now for this agency's plan. */
    public function forAgency(TenantContext $context, SubscriptionService $subscriptions): JsonResponse
    {
        $planKey = $subscriptions->current($context->require())?->plan?->key;
        $items = PlatformAnnouncement::query()->showing()->orderByDesc('published_at')->limit(20)->get()
            ->filter(fn (PlatformAnnouncement $a) => $a->targets($planKey))->values();

        return response()->json(['data' => $items->map(fn ($a) => $this->present($a))->all()]);
    }

    private function validated(Request $request, ?PlatformAnnouncement $existing = null): array
    {
        $req = $existing ? 'sometimes' : 'required';

        $data = $request->validate([
            'title' => [$req, 'string', 'max:160'],
            'body' => [$req, 'string', 'max:5000'],
            'level' => [$req, Rule::in(PlatformAnnouncement::LEVELS)],
            'plan_keys' => ['sometimes', 'nullable', 'array'],
            'plan_keys.*' => ['string', Rule::exists('subscription_plans', 'key')],
            'starts_at' => ['sometimes', 'nullable', 'date'],
            'ends_at' => ['sometimes', 'nullable', 'date', 'after:now'],
        ]);
        $starts = array_key_exists('starts_at', $data) ? $data['starts_at'] : $existing?->starts_at;
        $ends = array_key_exists('ends_at', $data) ? $data['ends_at'] : $existing?->ends_at;
        if ($starts && $ends && strtotime((string) $ends) <= strtotime((string) $starts)) {
            throw ValidationException::withMessages(['ends_at' => 'The end must be after the start.']);
        }
        if (array_key_exists('plan_keys', $data)) {
            $data['plan_keys'] = empty($data['plan_keys']) ? null : array_values(array_unique($data['plan_keys']));
        }

        return $data;
    }

    private function present(PlatformAnnouncement $a, bool $platform = false): array
    {
        return [
            'id' => $a->id,
            'title' => $a->title,
            'body' => $a->body,
            'level' => $a->level,
            'starts_at' => $a->starts_at?->toIso8601String(),
            'ends_at' => $a->ends_at?->toIso8601String(),
            'published_at' => $a->published_at?->toIso8601String(),
        ] + ($platform ? [
            'state' => $a->state(),
            'plan_keys' => $a->plan_keys,
            'emailed_at' => $a->emailed_at?->toIso8601String(),
            'emailed_count' => $a->emailed_count,
            'author' => $a->author?->name,
            'created_at' => $a->created_at?->toIso8601String(),
        ] : []);
    }
}
