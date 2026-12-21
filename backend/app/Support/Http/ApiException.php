<?php

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * A domain error that renders as {"message": ..., "code": ...} with an HTTP status.
 * Throw from services; controllers stay thin.
 */
class ApiException extends RuntimeException
{
    /** @param array<string, mixed> $details */
    public function __construct(string $message, public readonly string $errorCode, public readonly int $status = 422, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public static function forbidden(string $message = 'This action is not allowed.', string $code = 'forbidden', array $details = []): self
    {
        return new self($message, $code, 403, $details);
    }

    public static function notFound(string $message = 'Resource not found.', string $code = 'not_found'): self
    {
        return new self($message, $code, 404);
    }

    public static function conflict(string $message, string $code = 'conflict'): self
    {
        return new self($message, $code, 409);
    }

    public function render(): JsonResponse
    {
        return response()->json(array_filter([
            'message' => $this->getMessage(),
            'code' => $this->errorCode,
            'details' => $this->details ?: null,
        ]), $this->status);
    }
}
