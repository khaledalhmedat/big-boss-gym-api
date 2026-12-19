<?php

namespace App\Modules\Gym\Models;

use App\Modules\Gym\Enums\PhotoType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/**
 * @property int $id
 * @property int $member_id
 * @property Carbon $date
 * @property PhotoType $type
 * @property string|null $note
 * @property string $path
 * @property string|null $thumb_path
 */
class ProgressPhoto extends Model
{
    public const DISK = 'public';

    protected $fillable = ['member_id', 'date', 'type', 'note', 'path', 'thumb_path', 'uploaded_by'];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'type' => PhotoType::class,
        ];
    }

    public function url(): string
    {
        return Storage::disk(self::DISK)->url($this->path);
    }

    /** Falls back to the full image when no thumbnail could be made. */
    public function thumbUrl(): string
    {
        return Storage::disk(self::DISK)->url($this->thumb_path ?? $this->path);
    }
}
