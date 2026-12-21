<?php

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Tenancy\TenantResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Answers the TLS terminator's question "may I obtain a certificate for this
 * host?" (Caddy's on-demand TLS `ask` endpoint). Only hosts this deployment
 * actually serves are allowed: central domains and verified agency domains.
 * Without this check anyone pointing a domain at the server could make it
 * request certificates for that domain and exhaust the CA's rate limits.
 *
 * 2xx means allowed; anything else means refused. The answer reveals nothing
 * that connecting to the host would not reveal.
 */
class CertificateCheckController extends Controller
{
    public function __invoke(Request $request, TenantResolver $resolver): JsonResponse
    {
        $domain = TenantResolver::normalizeHost((string) $request->query('domain', ''));

        $allowed = TenantResolver::isValidHostname($domain) && $resolver->servesHost($domain);

        return response()->json(['domain' => $domain, 'allowed' => $allowed], $allowed ? 200 : 404);
    }
}
