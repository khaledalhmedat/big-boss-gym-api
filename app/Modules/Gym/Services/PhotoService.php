<?php

namespace App\Modules\Gym\Services;

use App\Modules\Gym\Models\Member;
use App\Modules\Gym\Models\ProgressPhoto;
use App\Modules\Gym\Repositories\PhotoRepository;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * F07 — progress photos on the "public" disk (run `php artisan storage:link` once).
 * A 400px thumbnail is made when PHP's GD extension is available; otherwise thumb_url
 * points to the full image.
 */
class PhotoService
{
    private const THUMB_WIDTH = 400;

    public function __construct(private readonly PhotoRepository $photos) {}

    public function upload(Member $player, UploadedFile $image, array $data): ProgressPhoto
    {
        $name = Str::uuid()->toString();
        $folder = "photos/{$player->id}";
        $path = $image->storeAs($folder, "{$name}.{$image->extension()}", ProgressPhoto::DISK);
        $thumbPath = $this->makeThumbnail($image, "{$folder}/thumbs/{$name}.jpg");

        return $this->photos->create([
            'member_id' => $player->id,
            'date' => $data['date'],
            'type' => $data['type'],
            'note' => $data['note'] ?? null,
            'path' => $path,
            'thumb_path' => $thumbPath,
            'uploaded_by' => auth()->id(),
        ]);
    }

    public function delete(ProgressPhoto $photo): void
    {
        $this->photos->delete($photo);
        Storage::disk(ProgressPhoto::DISK)->delete(array_filter([$photo->path, $photo->thumb_path]));
    }

    private function makeThumbnail(UploadedFile $image, string $path): ?string
    {
        if (! function_exists('imagecreatefromstring')) {
            return null;
        }

        $source = @imagecreatefromstring((string) file_get_contents($image->getRealPath()));

        if ($source === false) {
            return null;
        }

        $width = imagesx($source);
        $height = imagesy($source);
        $thumbWidth = min(self::THUMB_WIDTH, $width);
        $thumbHeight = (int) round($height * $thumbWidth / $width);

        $thumb = imagecreatetruecolor($thumbWidth, $thumbHeight);
        imagecopyresampled($thumb, $source, 0, 0, 0, 0, $thumbWidth, $thumbHeight, $width, $height);

        ob_start();
        imagejpeg($thumb, null, 80);
        Storage::disk(ProgressPhoto::DISK)->put($path, (string) ob_get_clean());

        return $path;
    }
}
