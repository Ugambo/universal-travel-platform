<?php

namespace App\Modules\Integrations\Support;

use App\Support\Http\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Error handling shared by provider adapters: network failures and provider
 * errors become a 502 with the provider's own message; credentials never
 * appear in errors or logs.
 */
trait ProviderHttp
{
    /** The provider's own error text from a failed response. */
    abstract protected function errorMessage(Response $response): ?string;

    /**
     * @param  callable(): Response  $request
     * @param  list<int>  $passStatuses
     */
    protected function send(callable $request, array $passStatuses = []): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            Log::warning("integrations.{$this->key()}.unreachable", ['error' => Str::limit($e->getMessage(), 200)]);
            throw new ApiException("Could not reach {$this->label()}. Please try again shortly.", 'provider_unreachable', 502);
        }
        if ($response->successful() || in_array($response->status(), $passStatuses, true)) {
            return $response;
        }
        if (in_array($response->status(), [401, 403], true)) {
            throw new ApiException("{$this->label()} rejected the agency's credentials. Check the integration settings.", 'provider_auth_failed', 502);
        }
        $message = Str::limit((string) ($this->errorMessage($response) ?? 'Unknown error'), 200);
        Log::warning("integrations.{$this->key()}.error", ['status' => $response->status(), 'message' => $message]);
        throw new ApiException("{$this->label()} returned an error: {$message}", 'provider_error', 502);
    }

    protected function checkWith(callable $request): CheckResult
    {
        try {
            $this->send($request);

            return new CheckResult(true, 'Connected: the credentials were accepted.');
        } catch (ApiException $e) {
            return new CheckResult(false, $e->getMessage());
        }
    }
}
