<?php

namespace App\Modules\Gym\Http\Resources;

use App\Modules\Gym\Models\ProgressPhoto;
use App\Support\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/** @mixin ProgressPhoto */
class PhotoResource extends ApiResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'date' => $this->date($this->date),
            'type' => $this->type->value,
            'note' => $this->note,
            'url' => $this->url(),
            'thumb_url' => $this->thumbUrl(),
        ];
    }
}
