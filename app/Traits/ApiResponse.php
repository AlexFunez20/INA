<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;

trait ApiResponse
{
    protected function success($data = null, string $message = 'OK', int $code = 200): JsonResponse
    {
        return response()->json(['ok' => true, 'message' => $message, 'data' => $data], $code);
    }

    protected function error(string $message, int $code = 400, $errors = null): JsonResponse
    {
        return response()->json(['ok' => false, 'message' => $message, 'errors' => $errors], $code);
    }

    protected function paginated(LengthAwarePaginator $paginator, string $resource, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'ok' => true,
            'message' => 'OK',
            'data' => $resource::collection($paginator->getCollection())->resolve(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'per_page' => $paginator->perPage(),
                'last_page' => $paginator->lastPage(),
                'total' => $paginator->total(),
            ],
        ], $extra));
    }
}