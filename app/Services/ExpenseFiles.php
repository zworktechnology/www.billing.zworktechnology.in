<?php

namespace App\Services;

use App\Models\Expense;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** The bills uploaded with expenses. Kept private: only people who may see expenses can open them. */
class ExpenseFiles
{
    public const TYPES = ['pdf', 'jpg', 'jpeg', 'png', 'webp'];

    private const MAX_KB = 5120;

    /** The largest file in KB: 5 MB, or less when the server accepts less. Leaves room for the other fields. */
    public static function maxKb(): int
    {
        return (int) min(self::MAX_KB, UploadedFile::getMaxFilesize() / 1024 - 64);
    }

    /** "5 MB" */
    public static function maxLabel(): string
    {
        return floor(self::maxKb() / 1024 * 10) / 10 .' MB';
    }

    /** @return array{file: string, file_name: string} */
    public function save(UploadedFile $upload): array
    {
        $extension = $upload->extension(); // from its content, not its name
        $file = Str::random(40).'.'.$extension;
        abort_unless($this->disk()->putFileAs('expenses', $upload, $file), 500);

        $name = trim(preg_replace('/[^\pL\pN._()-]+/u', ' ', pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME)) ?? '');

        return ['file' => $file, 'file_name' => (Str::limit($name, 140, '') ?: 'Bill').'.'.$extension];
    }

    public function delete(?string $file): void
    {
        if ($file) {
            $this->disk()->delete("expenses/{$file}");
        }
    }

    public function path(Expense $expense): ?string
    {
        return $expense->file && $this->disk()->exists("expenses/{$expense->file}") ? "expenses/{$expense->file}" : null;
    }

    public function disk(): Filesystem
    {
        return Storage::disk('local');
    }
}
