<?php

namespace App\Modules\Integrations\Contracts;

use App\Modules\Integrations\Models\IntegrationConnection;

/** Sends SMS or WhatsApp messages through the agency's own provider account. */
interface MessagingProvider extends IntegrationProvider
{
    /** sms | whatsapp, from the agency's settings. */
    public function channel(IntegrationConnection $connection): string;

    /**
     * Sends one message to an international number without "+" (e.g. 2348031234567).
     *
     * @return string the provider's message id
     */
    public function deliver(IntegrationConnection $connection, string $to, string $text): string;
}
