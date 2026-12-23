<?php

namespace App\Modules\Operations\Services;

use Illuminate\Support\Facades\Log;
use Sentry\Severity;
use Sentry\State\Scope;

use function Sentry\captureMessage;
use function Sentry\withScope;

/**
 * Optional error tracking. Server exceptions reach Sentry through Laravel's
 * exception handler (bootstrap/app.php) when SENTRY_LARAVEL_DSN is set; this
 * class handles errors that browsers report about the website.
 */
final class ErrorTracker
{
    public function enabled(): bool
    {
        return filled(config('sentry.dsn'));
    }

    /**
     * @param  array{message: string, kind: string, url?: string|null, stack?: string|null, component_stack?: string|null, release?: string|null}  $report
     */
    public function browserError(array $report, ?string $userAgent): void
    {
        $message = ErrorScrubber::scrubText($report['message']);
        $context = array_filter([
            'browser_error' => true,
            'kind' => $report['kind'],
            'url' => isset($report['url']) ? ErrorScrubber::stripQuery($report['url']) : null,
            'release' => $report['release'] ?? null,
            'stack' => isset($report['stack']) ? ErrorScrubber::scrubText($report['stack']) : null,
            'component_stack' => isset($report['component_stack']) ? ErrorScrubber::scrubText($report['component_stack']) : null,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 300) : null,
        ], fn ($v) => $v !== null && $v !== '');

        // The request id and agency are already in Laravel's log context.
        Log::warning('Browser error: '.$message, $context);

        if (! $this->enabled()) {
            return;
        }
        withScope(function (Scope $scope) use ($message, $context): void {
            $scope->setTag('source', 'browser');
            $scope->setTag('kind', (string) $context['kind']);
            if (isset($context['release'])) {
                $scope->setTag('website_release', (string) $context['release']);
            }
            $scope->setContext('browser_error', $context);
            captureMessage('Browser: '.$message, Severity::error());
        });
    }
}
