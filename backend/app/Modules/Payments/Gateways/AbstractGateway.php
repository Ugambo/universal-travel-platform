<?php

namespace App\Modules\Payments\Gateways;

use App\Modules\Payments\Models\PaymentGateway;
use App\Support\Http\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

abstract class AbstractGateway implements GatewayAdapter
{
    abstract protected function baseUrl(): string;

    /** The provider's own error text from a failed response. */
    abstract protected function errorMessage(Response $response): ?string;

    protected function http(PaymentGateway $config): PendingRequest
    {
        if (! $config->hasSecret()) {
            throw new ApiException("{$this->label()} is not configured for this agency.", 'gateway_not_configured', 422);
        }

        return Http::baseUrl($this->baseUrl())
            ->withToken($config->secret_key)
            ->acceptJson()
            ->connectTimeout(10)
            ->timeout(25);
    }

    /**
     * Runs a request. Network failures and provider errors become a 502 with the
     * provider's message; the secret key never appears in errors or logs.
     *
     * @param  callable(): Response  $request
     * @param  list<int>  $passStatuses  statuses returned to the caller instead of thrown
     */
    protected function send(callable $request, array $passStatuses = []): Response
    {
        try {
            $response = $request();
        } catch (ConnectionException $e) {
            Log::warning("payments.{$this->key()}.unreachable", ['error' => Str::limit($e->getMessage(), 200)]);
            throw new ApiException("Could not reach {$this->label()}. Please try again shortly.", 'gateway_unreachable', 502);
        }
        if ($response->successful() || in_array($response->status(), $passStatuses, true)) {
            return $response;
        }
        if ($response->status() === 401) {
            throw new ApiException("{$this->label()} rejected the agency's API key. Check the payment gateway settings.", 'gateway_auth_failed', 502);
        }
        $message = Str::limit((string) ($this->errorMessage($response) ?? 'Unknown error'), 200);
        Log::warning("payments.{$this->key()}.error", ['status' => $response->status(), 'message' => $message]);
        throw new ApiException("{$this->label()} returned an error: {$message}", 'gateway_error', 502);
    }

    protected function checkWith(callable $request): CredentialCheck
    {
        try {
            $this->send($request);

            return new CredentialCheck(true, 'Connected: the API key was accepted.');
        } catch (ApiException $e) {
            return new CredentialCheck(false, $e->getMessage());
        }
    }
}
