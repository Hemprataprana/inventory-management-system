<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class InsufficientStockException extends RuntimeException
{
    /** Laravel calls this automatically, so the API answers 422 with a clear message */
    public function render($request): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}