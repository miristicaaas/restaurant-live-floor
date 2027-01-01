<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/** Permintaan valid secara format, tetapi bertentangan dengan keadaan data saat ini. */
class BusinessRuleException extends RuntimeException
{
    /** @param array<int, array<string, mixed>> $details */
    public function __construct(string $message, public readonly array $details = [])
    {
        parent::__construct($message);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'details' => $this->details], 409);
    }

    public function report(): bool
    {
        return true; // Bukan kerusakan aplikasi, jadi tidak perlu masuk log.
    }
}
