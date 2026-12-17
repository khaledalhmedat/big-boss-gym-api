<?php

namespace App\Support\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Paginated lists render as:
 *   { data: [...], meta: { page, per_page, total, last_page } }
 * (no Laravel `links` block, no extra meta keys).
 */
class ApiResourceCollection extends AnonymousResourceCollection
{
    /**
     * @param  array<string, mixed>  $paginated
     * @param  array<string, mixed>  $default
     * @return array<string, mixed>
     */
    public function paginationInformation(Request $request, array $paginated, array $default): array
    {
        return [
            'meta' => [
                'page' => (int) $paginated['current_page'],
                'per_page' => (int) $paginated['per_page'],
                'total' => (int) $paginated['total'],
                'last_page' => (int) $paginated['last_page'],
            ],
        ];
    }
}
