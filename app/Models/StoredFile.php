<?php

namespace App\Models;

use App\Data\OptimizedImage;
use Database\Factories\StoredFileFactory;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * A unique file content on disk, shared by every image record that uploaded it.
 *
 * @property int $id
 * @property string $hash
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property int $size
 * @property int $original_size
 * @property Carbon|null $optimized_at
 */
#[Fillable(['hash', 'disk', 'path', 'mime_type', 'size', 'original_size', 'optimized_at'])]
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use HasFactory;

    /**
     * How long a per-content lock may be held before it expires on its own.
     */
    private const int LOCK_SECONDS = 30;

    /**
     * @return HasMany<Image, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(Image::class);
    }

    /**
     * Content-addressed location of a file.
     *
     * Two directory levels (256 x 256) keep every directory small even with
     * millions of files.
     */
    public static function pathFor(string $hash, string $extension): string
    {
        return sprintf('images/%s/%s/%s.%s', substr($hash, 0, 2), substr($hash, 2, 2), $hash, $extension);
    }

    /**
     * Mutex for everything that creates, replaces or removes the file with
     * this content hash, so uploads, deletes and optimization never interleave.
     */
    public static function lockFor(string $hash): Lock
    {
        return Cache::lock("stored-file:{$hash}", self::LOCK_SECONDS);
    }

    public function isOptimized(): bool
    {
        return $this->optimized_at !== null;
    }

    public function markAsOptimized(): void
    {
        $this->update(['optimized_at' => now()]);
    }

    /**
     * The bytes on disk, or null when the file is gone.
     */
    public function contents(): ?string
    {
        return Storage::disk($this->disk)->get($this->path);
    }

    /**
     * Switch to an optimized version of the same image.
     *
     * The order keeps the image safe: write the new file, point the record to
     * it, then remove the old file. A crash in between can leave a spare file
     * behind, but never a record without a file.
     */
    public function replaceWith(OptimizedImage $optimized): void
    {
        $disk = Storage::disk($this->disk);
        $oldPath = $this->path;
        $newPath = self::pathFor($this->hash, $optimized->extension);

        if (! $disk->put($newPath, $optimized->contents)) {
            throw new RuntimeException("Could not write optimized image [{$newPath}].");
        }

        $this->update([
            'path' => $newPath,
            'mime_type' => $optimized->mimeType,
            'size' => $optimized->size(),
            'optimized_at' => now(),
        ]);

        if ($oldPath !== $newPath) {
            $disk->delete($oldPath);
        }
    }

    /**
     * Path of the file as it exists right now, or null when it is gone.
     *
     * The optimization job may swap the file for its WebP version between the
     * moment this record was loaded and the moment the bytes are read, so a
     * missing file is looked up once more with fresh data.
     */
    public function existingPath(): ?string
    {
        $disk = Storage::disk($this->disk);

        if ($disk->exists($this->path)) {
            return $this->path;
        }

        $this->refresh();

        return $disk->exists($this->path) ? $this->path : null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'original_size' => 'integer',
            'optimized_at' => 'datetime',
        ];
    }
}
