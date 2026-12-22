<?php

namespace App\Modules\Shop\Http\Resources;

use App\Modules\Shop\Models\Category;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin Category */
class CategoryResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'active' => $this->active];
    }
}
