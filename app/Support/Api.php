<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class Api
{
    public static function error(Request $request, string $message, string $code, int $status, ?array $errors = null): JsonResponse
    {
        $body = [
            'message' => $message,
            'code' => $code,
            'request_id' => $request->headers->get('X-Request-Id'),
        ];

        if ($errors !== null) {
            $body['errors'] = $errors;
        }

        return response()->json($body, $status);
    }
}
