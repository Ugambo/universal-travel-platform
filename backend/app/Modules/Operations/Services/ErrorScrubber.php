<?php

namespace App\Modules\Operations\Services;

use App\Modules\Tenancy\TenantContext;
use Illuminate\Support\Facades\Context;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\UserDataBag;

/**
 * Strips personal data from error reports before they leave the server
 * (Sentry's before_send / before_breadcrumb hooks, and browser reports).
 *
 * What is removed: request bodies, cookies, query strings, every header except
 * a short safe list, function arguments in stack frames, the user's details
 * except the numeric id, SQL text (it carries the bound values), e-mail
 * addresses and long digit runs (card-like numbers). What is added: the
 * request id (to find the matching log lines) and the agency's public uuid.
 */
final class ErrorScrubber
{
    /** Headers that never carry credentials or personal data. */
    private const SAFE_HEADERS = ['accept', 'content-type', 'content-length', 'user-agent', 'host', 'x-request-id'];

    public static function beforeSend(Event $event, ?EventHint $hint = null): Event
    {
        $request = $event->getRequest();
        if ($request !== []) {
            $headers = array_change_key_case((array) ($request['headers'] ?? []), CASE_LOWER);
            $event->setRequest(array_filter([
                'method' => $request['method'] ?? null,
                'url' => isset($request['url']) ? self::stripQuery((string) $request['url']) : null,
                'headers' => array_intersect_key($headers, array_flip(self::SAFE_HEADERS)),
            ]));
        }

        $user = $event->getUser();
        $event->setUser($user?->getId() !== null ? UserDataBag::createFromUserIdentifier($user->getId()) : null);

        foreach ($event->getExceptions() as $exception) {
            $exception->setValue(self::scrubText($exception->getValue()));
            foreach ($exception->getStacktrace()?->getFrames() ?? [] as $frame) {
                $frame->setVars([]);
            }
        }
        if ($event->getMessage() !== null) {
            $event->setMessage(self::scrubText($event->getMessage()));
        }
        $event->setExtra(self::scrubArray($event->getExtra()));
        $event->setBreadcrumb(array_map(fn (Breadcrumb $b) => self::beforeBreadcrumb($b), $event->getBreadcrumbs()));

        $requestId = Context::get('request_id');
        if (is_string($requestId) && $requestId !== '') {
            $event->setTag('request_id', $requestId);
        }
        $agency = app(TenantContext::class)->agency();
        if ($agency !== null) {
            $event->setTag('agency', (string) $agency->uuid);
        }

        return $event;
    }

    public static function beforeBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        if ($breadcrumb->getMessage() !== null) {
            $breadcrumb = $breadcrumb->withMessage(self::scrubText($breadcrumb->getMessage()));
        }
        foreach ($breadcrumb->getMetadata() as $key => $value) {
            $breadcrumb = in_array(strtolower((string) $key), ['bindings', 'data', 'body', 'headers', 'cookies'], true)
                ? $breadcrumb->withoutMetadata((string) $key)
                : $breadcrumb->withMetadata((string) $key, is_string($value) ? self::scrubText($value) : $value);
        }

        return $breadcrumb;
    }

    /** Removes values that identify people from free text. */
    public static function scrubText(string $text): string
    {
        // Laravel's QueryException appends "(Connection: …, SQL: select … 'value' …)" with the bound values.
        $text = (string) preg_replace('/\s*\(Connection: [^,]*,(?: Host: [^,]*,)?(?: Port: [^,]*,)?(?: Database: [^,]*,)? SQL: .*\)\s*$/s', ' (SQL removed)', $text);
        $text = (string) preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[email]', $text);
        $text = (string) preg_replace('/\b(?:Bearer|Basic)\s+[A-Za-z0-9._~+\/=\-]+/i', '[credential]', $text);
        $text = (string) preg_replace('/\d[\d \-]{10,}\d/', '[number]', $text);

        return mb_substr($text, 0, 2000);
    }

    /** "https://x.test/reset-password?token=…#x" → "https://x.test/reset-password". */
    public static function stripQuery(string $url): string
    {
        return mb_substr((string) preg_replace('/[?#].*$/s', '', $url), 0, 500);
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private static function scrubArray(array $data): array
    {
        foreach ($data as $key => $value) {
            if (preg_match('/pass|secret|token|key|card|cvv|passport|authorization|cookie/i', (string) $key)) {
                $data[$key] = '[removed]';
            } elseif (is_string($value)) {
                $data[$key] = self::scrubText($value);
            } elseif (is_array($value)) {
                $data[$key] = self::scrubArray($value);
            }
        }

        return $data;
    }
}
