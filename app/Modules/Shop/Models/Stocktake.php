<?php

namespace App\Modules\Shop\Models;

use App\Modules\Shop\Enums\StocktakeStatus;
use App\Modules\Shop\Enums\StocktakeType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Stocktake extends Model
{
    protected $table = 'stocktakes';

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'type' => StocktakeType::class,
            'status' => StocktakeStatus::class,
            'started_at' => 'datetime',
            'posted_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(StocktakeLine::class, 'stocktake_id');
    }
}
