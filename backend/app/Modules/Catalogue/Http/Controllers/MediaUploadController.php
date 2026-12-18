<?php

namespace App\Modules\Catalogue\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Media\Services\MediaService;
use App\Modules\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Generic image upload for catalogue and content editors; returns a same-origin URL. */
class MediaUploadController extends Controller
{
    public function __invoke(Request $request, MediaService $media, TenantContext $context): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'file', 'max:'.config('platform.uploads.image_max_kb'), 'mimes:'.implode(',', config('platform.uploads.image_mimes'))],
        ]);
        $item = $media->store($data['file'], $context->require(), 'catalogue', $request->user());

        return response()->json(['data' => ['id' => $item->id, 'url' => $item->url]], 201);
    }
}
