<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Models\AgencyMembership;
use App\Modules\Identity\Services\StaffService;
use App\Modules\Tenancy\TenantContext;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class StaffController extends Controller
{
    public function __construct(private readonly StaffService $staff, private readonly TenantContext $context) {}

    public function index(): JsonResponse
    {
        $members = AgencyMembership::query()
            ->where('agency_id', $this->context->require()->getKey())
            ->with(['user', 'role'])
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $members->map(fn ($m) => $this->present($m))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'role_id' => ['required', 'integer'],
            'job_title' => ['nullable', 'string', 'max:120'],
        ]);
        $membership = $this->staff->invite($this->context->require(), $request->user(), $data);

        return response()->json(['data' => $this->present($membership)], 201);
    }

    public function update(Request $request, int $membership): JsonResponse
    {
        $data = $request->validate([
            'role_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'in:active,disabled'],
            'job_title' => ['nullable', 'string', 'max:120'],
        ]);
        $updated = $this->staff->update($this->context->require(), $request->user(), $this->find($membership), $data);

        return response()->json(['data' => $this->present($updated)]);
    }

    public function destroy(Request $request, int $membership): JsonResponse
    {
        $this->staff->remove($this->context->require(), $request->user(), $this->find($membership));

        return response()->json(['message' => 'Staff member removed.']);
    }

    public function resetTwoFactor(Request $request, int $membership): JsonResponse
    {
        $this->staff->resetTwoFactor($this->context->require(), $request->user(), $this->find($membership));

        return response()->json(['message' => 'Two-step sign-in was turned off. They can set it up again after signing in.']);
    }

    private function find(int $id): AgencyMembership
    {
        return AgencyMembership::query()->where('agency_id', $this->context->require()->getKey())->with(['user', 'role.permissions'])->find($id)
            ?? throw ApiException::notFound();
    }

    private function present(AgencyMembership $m): array
    {
        return [
            'id' => $m->id,
            'user' => ['id' => $m->user->id, 'name' => $m->user->name, 'email' => $m->user->email, 'last_login_at' => $m->user->last_login_at?->toIso8601String(), 'two_factor_enabled' => $m->user->hasTwoFactorEnabled()],
            'role' => ['id' => $m->role->id, 'key' => $m->role->key, 'name' => $m->role->name],
            'status' => $m->status,
            'job_title' => $m->job_title,
            'joined_at' => $m->joined_at?->toIso8601String(),
        ];
    }
}
