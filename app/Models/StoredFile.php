<?php

namespace App\Models;

use Closure;
use Database\Factories\StoredFileFactory;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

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
 * @property Carbon|null $processed_at
 */
#[Fillable(['hash', 'disk', 'path', 'mime_type', 'size', 'original_size', 'processed_at'])]
class StoredFile extends Model
{
    /** @use HasFactory<StoredFileFactory> */
    use HasFactory;

    private const int LOCK_TTL_SECONDS = 30;

    private const int LOCK_WAIT_SECONDS = 10;

    /**
     * @return HasMany<Image, $this>
     */
    public function images(): HasMany
    {
        return $this->hasMany(Image::class);
    }

    /**
     * Content-addressed location of a file. Two directory levels (256 x 256)
     * keep every directory small even with millions of files.
     */
    public static function pathFor(string $hash, string $extension): string
    {
        return sprintf('images/%s/%s/%s.%s', substr($hash, 0, 2), substr($hash, 2, 2), $hash, $extension);
    }

    /**
     * Run the callback while holding the lock for this content hash, so that
     * uploads, deletes and the optimization of the same file never interleave.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     *
     * @throws LockTimeoutException
     */
    public static function withLock(string $hash, Closure $callback): mixed
    {
        $lock = Cache::lock("stored-file:{$hash}", self::LOCK_TTL_SECONDS);
        $lock->block(self::LOCK_WAIT_SECONDS);

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    /**
     * Whether the optimization job has finished with this file, whether or
     * not it found a smaller version.
     */
    public function isProcessed(): bool
    {
        return $this->processed_at !== null;
    }

    public function markAsProcessed(): void
    {
        $this->update(['processed_at' => now()]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size' => 'integer',
            'original_size' => 'integer',
            'processed_at' => 'datetime',
        ];
    }
}
