<?php

namespace App\Modules\Identity\Http\Resources;

use App\Models\User;
use App\Modules\Identity\Services\AvatarService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The signed-in user's own account (session payload only): it carries their date of
 * birth and NIN, so never use it to list other people.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type,
            'name' => $this->name,
            'email' => $this->email,
            'phone' => $this->phone,
            'avatar_url' => AvatarService::url($this->resource),
            'date_of_birth' => $this->date_of_birth?->toDateString(),
            'nin' => $this->nin,
            'status' => $this->status,
            'email_verified' => $this->email_verified_at !== null,
            'last_login_at' => $this->last_login_at?->toIso8601String(),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
