<?php

namespace App\Services;

use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pictures of a branch's signature and stamp. Kept private, and put straight into the pages that show them. */
class Signatures
{
    private const WIDTH = 800;

    private const HEIGHT = 400;

    /** Redraws the picture as PNG, so clear backgrounds stay clear. Returns its name, or null if it can't be read. */
    public function save(UploadedFile $file): ?string
    {
        $image = @imagecreatefromstring($file->getContent());

        if (! $image) {
            return null;
        }

        $scale = min(1, self::WIDTH / imagesx($image), self::HEIGHT / imagesy($image));
        [$width, $height] = [max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale))];
        $copy = imagecreatetruecolor($width, $height);
        imagealphablending($copy, false);
        imagesavealpha($copy, true);
        imagecopyresampled($copy, $image, 0, 0, 0, 0, $width, $height, imagesx($image), imagesy($image));

        ob_start();
        imagepng($copy);
        $name = Str::random(40).'.png';

        return $this->disk()->put("signatures/{$name}", ob_get_clean()) ? $name : null;
    }

    public function dataUri(?string $name): ?string
    {
        return $name && $this->disk()->exists("signatures/{$name}")
            ? 'data:image/png;base64,'.base64_encode($this->disk()->get("signatures/{$name}")) : null;
    }

    private function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
