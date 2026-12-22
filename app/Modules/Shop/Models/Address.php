<?php

namespace App\Modules\Shop\Models;

use App\Modules\Core\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One of a user's delivery addresses. Each user has at most one default address. */
class Address extends Model
{
    protected $table = 'addresses';

    protected $guarded = ['id'];

    /** What an order keeps, so deleting or editing the address later does not change it. */
    public function snapshot(): array
    {
        return [
            'label' => $this->label,
            'city' => $this->city,
            'address_line' => $this->address_line,
            'phone' => $this->phone,
        ];
    }

    protected function casts(): array
    {
        return [
            'is_default' => 'boolean',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
