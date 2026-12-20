<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

trait ApiResponse
{
    protected function ok(mixed $data = null, string $message = 'ok', array $meta = []): JsonResponse
    {
        $payload = [
            'code' => 0,
            'message' => $message,
            'data' => $data,
        ];

        if ($meta !== []) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload);
    }

    protected function paginated(LengthAwarePaginator $paginator, mixed $items = null, string $message = 'ok'): JsonResponse
    {
        return response()->json([
            'code' => 0,
            'message' => $message,
            'data' => $items ?? $paginator->items(),
            'meta' => [
                'page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'last_page' => $paginator->lastPage(),
            ],
        ]);
    }

    protected function fail(string $message, int $code = 422, mixed $data = null): JsonResponse
    {
        $httpStatus = ($code >= 400 && $code <= 599) ? $code : 422;

        return response()->json([
            'code' => $code,
            'message' => $message,
            'data' => $data,
        ], $httpStatus);
    }
}
