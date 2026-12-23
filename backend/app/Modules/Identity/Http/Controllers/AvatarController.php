<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\Services\AuditLogger;
use App\Modules\Customers\Models\Customer;
use App\Modules\Identity\Services\AvatarService;
use App\Modules\Identity\Services\SessionPayload;
use App\Support\Http\ApiException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Profile pictures: each signed-in user manages their own; agency staff may see their customers'. */
class AvatarController extends Controller
{
    public function __construct(
        private readonly AvatarService $avatars,
        private readonly SessionPayload $payload,
        private readonly AuditLogger $audit,
    ) {}

    public function show(Request $request): StreamedResponse
    {
        return $this->avatars->response($request->user());
    }

    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'photo' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.(int) config('platform.uploads.image_max_kb', 4096), 'dimensions:min_width=64,min_height=64,max_width=8000,max_height=8000'],
        ]);
        $user = $this->avatars->store($request->user(), $request->file('photo'));
        $this->audit->log('profile.photo_changed', $user, agencyId: $user->agency_id, userId: $user->getKey());

        return response()->json(['data' => $this->payload->for($user)]);
    }

    public function destroy(Request $request): JsonResponse
    {
        $user = $this->avatars->remove($request->user());
        $this->audit->log('profile.photo_removed', $user, agencyId: $user->agency_id, userId: $user->getKey());

        return response()->json(['data' => $this->payload->for($user)]);
    }

    /** A customer's picture, for staff of the same agency (the customer route binding is tenant-scoped). */
    public function customer(Customer $customer): StreamedResponse
    {
        $user = $customer->user_id ? User::query()->find($customer->user_id) : null;
        if ($user === null) {
            throw ApiException::notFound('No profile picture.');
        }

        return $this->avatars->response($user);
    }
}
