<?php

namespace App\Modules\Messaging\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Messaging\Models\TextMessage;
use Illuminate\Http\JsonResponse;

/** The agency's SMS / WhatsApp message log: the latest 100, numbers partly hidden. */
class TextMessageController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $messages = TextMessage::query()->latest('id')->limit(100)->get()->map(fn (TextMessage $m) => [
            'id' => $m->id,
            'provider' => $m->provider,
            'channel' => $m->channel,
            'mode' => $m->mode,
            'to' => $m->maskedTo(),
            'event' => $m->event,
            'body' => $m->body,
            'status' => $m->status,
            'error' => $m->error,
            'sent_at' => $m->sent_at?->toIso8601String(),
            'created_at' => $m->created_at?->toIso8601String(),
        ]);

        return response()->json(['data' => $messages]);
    }
}
