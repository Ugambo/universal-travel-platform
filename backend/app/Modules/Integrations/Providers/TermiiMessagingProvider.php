<?php

namespace App\Modules\Integrations\Providers;

use App\Modules\Integrations\Contracts\MessagingProvider;
use App\Modules\Integrations\Models\IntegrationConnection;
use App\Modules\Integrations\Support\CheckResult;
use App\Modules\Integrations\Support\ProviderHttp;
use App\Support\Http\ApiException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Termii (https://developers.termii.com): SMS and WhatsApp through the
 * agency's own account, written against the documented "send message" and
 * "balance" endpoints. Termii has no sandbox API, so in sandbox mode the
 * platform never calls it: messages are only written to the message log.
 */
class TermiiMessagingProvider implements MessagingProvider
{
    use ProviderHttp;

    public const DEFAULT_BASE_URL = 'https://api.ng.termii.com';

    public function key(): string
    {
        return 'termii';
    }

    public function label(): string
    {
        return 'Termii';
    }

    public function category(): string
    {
        return 'messaging';
    }

    public function description(): string
    {
        return 'Booking, payment and visa updates by SMS or WhatsApp to customers who opted in, through your own Termii account. In sandbox mode nothing is sent: messages only appear in the message log.';
    }

    public function credentialFields(): array
    {
        return [
            'api_key' => ['label' => 'API key', 'secret' => true, 'required' => true, 'hint' => 'Termii dashboard → API settings.'],
            'sender_id' => ['label' => 'Sender ID', 'secret' => false, 'required' => true, 'hint' => '3–11 letters or digits, approved on your Termii account (e.g. HJSGLOBAL).'],
            'channel' => ['label' => 'Send by', 'secret' => false, 'required' => false, 'options' => ['sms' => 'SMS', 'whatsapp' => 'WhatsApp'],
                'hint' => 'WhatsApp needs a WhatsApp sender set up on your Termii account.'],
            'base_url' => ['label' => 'API base URL', 'secret' => false, 'required' => false, 'hint' => 'Shown on your Termii dashboard. Leave empty for '.self::DEFAULT_BASE_URL.'.'],
        ];
    }

    public function credentialProblem(array $credentials, string $mode): ?string
    {
        $sender = (string) ($credentials['sender_id'] ?? '');
        if ($sender !== '' && ! preg_match('/^[A-Za-z0-9]{3,11}$/', $sender)) {
            return 'The sender ID must be 3 to 11 letters or digits.';
        }
        $channel = (string) ($credentials['channel'] ?? 'sms');
        if (! in_array($channel, ['sms', 'whatsapp'], true)) {
            return 'Choose SMS or WhatsApp.';
        }
        $base = (string) ($credentials['base_url'] ?? '');
        if ($base !== '' && ! $this->allowedBaseUrl($base)) {
            return 'The API base URL must be an https://…termii.com address.';
        }

        return null;
    }

    public function checkCredentials(IntegrationConnection $connection): CheckResult
    {
        // Reads the balance: proves the key works without sending anything.
        try {
            $balance = $this->send(fn () => $this->http($connection)->get('/api/get-balance', ['api_key' => $this->apiKey($connection)]));
        } catch (ApiException $e) {
            return new CheckResult(false, $e->getMessage());
        }

        return new CheckResult(true, sprintf('Connected. Balance: %s %s.', $balance->json('currency') ?? '', $balance->json('balance') ?? '?'));
    }

    public function channel(IntegrationConnection $connection): string
    {
        return $connection->credential('channel') === 'whatsapp' ? 'whatsapp' : 'sms';
    }

    public function deliver(IntegrationConnection $connection, string $to, string $text): string
    {
        $response = $this->send(fn () => $this->http($connection)->post('/api/sms/send', [
            'api_key' => $this->apiKey($connection),
            'to' => $to,
            'from' => $connection->credential('sender_id') ?? throw new ApiException('Termii sender ID is missing.', 'integration_not_configured'),
            'sms' => $text,
            'type' => 'plain',
            // "generic" is Termii's normal SMS route; "whatsapp" sends through the WhatsApp sender.
            'channel' => $this->channel($connection) === 'whatsapp' ? 'whatsapp' : 'generic',
        ]));
        $id = (string) ($response->json('message_id') ?? '');
        if ($id === '') {
            throw new ApiException('Termii did not confirm the message: '.($response->json('message') ?? 'no message id returned'), 'provider_error', 502);
        }

        return $id;
    }

    protected function errorMessage(Response $response): ?string
    {
        return $response->json('message') ?? $response->json('error');
    }

    private function apiKey(IntegrationConnection $connection): string
    {
        return $connection->credential('api_key') ?? throw new ApiException('Termii is not configured for this agency.', 'integration_not_configured', 422);
    }

    private function http(IntegrationConnection $connection): PendingRequest
    {
        $base = $connection->credential('base_url') ?? self::DEFAULT_BASE_URL;
        if (! $this->allowedBaseUrl($base)) {
            throw new ApiException('The Termii API base URL is not valid.', 'integration_not_configured', 422);
        }

        return Http::baseUrl(rtrim($base, '/'))->acceptJson()->asJson()->timeout(20);
    }

    private function allowedBaseUrl(string $url): bool
    {
        $parts = parse_url($url);
        $host = strtolower((string) ($parts['host'] ?? ''));

        return ($parts['scheme'] ?? '') === 'https' && ! isset($parts['user']) && ! isset($parts['port'])
            && ($host === 'termii.com' || str_ends_with($host, '.termii.com'));
    }
}
