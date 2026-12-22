<?php

namespace App\Modules\Shop\Models;

use Illuminate\Database\Eloquent\Model;

/** The single settings row (shop name, default exchange rate). */
class ShopSetting extends Model
{
    protected $table = 'shop_settings';

    protected $guarded = ['id'];

    public static function current(): self
    {
        return self::query()->firstOrFail();
    }

    protected function casts(): array
    {
        return [
            'default_rate' => 'decimal:2',
        ];
    }
}
