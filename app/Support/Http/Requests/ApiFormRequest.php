<?php

namespace App\Support\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base for every API request. Authorization is handled by route middleware and
 * Policies, so requests only validate and shape input.
 */
abstract class ApiFormRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** ?page=&per_page= with a hard ceiling so a client cannot dump whole tables. */
    public function page(): int
    {
        return max(1, (int) $this->query('page', 1));
    }

    public function perPage(): int
    {
        $max = (int) config('api.pagination.max_per_page', 100);
        $default = (int) config('api.pagination.default_per_page', 20);

        return min($max, max(1, (int) $this->query('per_page', $default)));
    }
}
