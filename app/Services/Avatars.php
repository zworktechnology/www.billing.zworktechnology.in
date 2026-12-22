<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Profile pictures. An upload is never kept as sent: it is redrawn as a small
 * square JPEG, which drops hidden data such as the photo's location.
 */
class Avatars
{
    public const SIZE = 320;

    /** Bigger pictures would need too much memory to open. */
    public const MAX_PIXELS = 16_000_000;

    /** Returns false when the file can't be read as a picture. */
    public function save(User $user, UploadedFile $file): bool
    {
        $image = @imagecreatefromstring($file->getContent());

        if (! $image) {
            return false;
        }

        $old = $user->avatar;
        $name = Str::random(40).'.jpg';

        if (! $this->disk()->put("avatars/{$name}", $this->jpeg($this->upright($image, $file)))) {
            return false;
        }

        $user->forceFill(['avatar' => $name])->save();
        $this->deleteFile($old);

        return true;
    }

    public function remove(User $user): void
    {
        $old = $user->avatar;
        $user->forceFill(['avatar' => null])->save();
        $this->deleteFile($old);
    }

    public function disk(): Filesystem
    {
        return Storage::disk('local');
    }

    private function deleteFile(?string $name): void
    {
        if ($name) {
            $this->disk()->delete("avatars/{$name}");
        }
    }

    /** The middle square of the picture, on white, as JPEG data. */
    private function jpeg(GdImage $image): string
    {
        $side = min(imagesx($image), imagesy($image));
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled(
            $square, $image, 0, 0,
            intdiv(imagesx($image) - $side, 2), intdiv(imagesy($image) - $side, 2),
            self::SIZE, self::SIZE, $side, $side,
        );

        ob_start();
        imagejpeg($square, null, 88);

        return ob_get_clean();
    }

    /** Phones save photos sideways with a note saying which way is up. */
    private function upright(GdImage $image, UploadedFile $file): GdImage
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $angle = match (@exif_read_data($file->getRealPath())['Orientation'] ?? 1) {
            3 => 180,
            6 => -90,
            8 => 90,
            default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }
}
