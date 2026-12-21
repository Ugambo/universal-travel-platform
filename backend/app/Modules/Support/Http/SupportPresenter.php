<?php

namespace App\Modules\Support\Http;

use App\Modules\Platform\Support\PlatformSettings;
use App\Modules\Support\Models\SupportMessage;
use App\Modules\Support\Models\SupportTicket;

/** Agencies see their own people by name and the platform as its support team; internal notes are platform-only. */
final class SupportPresenter
{
    public static function ticket(SupportTicket $t, bool $platform = false, bool $withMessages = false): array
    {
        $out = [
            'reference' => $t->reference,
            'subject' => $t->subject,
            'category' => $t->category,
            'category_label' => SupportTicket::CATEGORIES[$t->category] ?? $t->category,
            'priority' => $t->priority,
            'status' => $t->status,
            'status_label' => $platform && $t->status === SupportTicket::WAITING_ON_AGENCY ? 'Waiting for the agency' : (SupportTicket::STATUS_LABELS[$t->status] ?? $t->status),
            'opened_by' => $t->opener?->name,
            'last_reply_by' => $t->last_reply_by,
            'last_activity_at' => $t->last_activity_at?->toIso8601String(),
            'resolved_at' => $t->resolved_at?->toIso8601String(),
            'closed_at' => $t->closed_at?->toIso8601String(),
            'created_at' => $t->created_at?->toIso8601String(),
        ];
        if ($platform) {
            $out['agency'] = $t->agency ? $t->agency->only(['uuid', 'name', 'slug', 'status']) : null;
            $out['assigned_to'] = $t->assignee ? ['id' => $t->assignee->id, 'name' => $t->assignee->name] : null;
        }
        if ($withMessages) {
            $messages = $t->messages->filter(fn (SupportMessage $m) => $platform || ! $m->is_internal)->values();
            $out['messages'] = $messages->map(fn (SupportMessage $m) => self::message($m, $platform))->all();
        }

        return $out;
    }

    public static function message(SupportMessage $m, bool $platform): array
    {
        return [
            'id' => $m->id,
            'author_type' => $m->author_type,
            'author' => $m->author_type === 'platform' && ! $platform ? PlatformSettings::name().' support' : ($m->author?->name ?? 'Former user'),
            'body' => $m->body,
            'is_internal' => $platform ? $m->is_internal : false,
            'created_at' => $m->created_at?->toIso8601String(),
        ];
    }

    public static function meta(): array
    {
        return [
            'categories' => SupportTicket::CATEGORIES,
            'priorities' => SupportTicket::PRIORITIES,
            'statuses' => SupportTicket::STATUS_LABELS,
        ];
    }
}
