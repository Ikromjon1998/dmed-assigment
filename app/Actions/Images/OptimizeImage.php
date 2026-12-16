<?php

namespace App\Actions\Images;

use App\Contracts\ImageOptimizer;
use App\Data\OptimizedImage;
use App\Models\StoredFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final readonly class OptimizeImage
{
    public function __construct(private ImageOptimizer $optimizer) {}

    /**
     * Replace a stored file with a smaller version of the same image.
     *
     * The slow encoding runs without the lock. Only saving the result takes
     * it, and that step works on fresh data: the image may have been deleted,
     * or processed by another worker, in the meantime.
     */
    public function handle(StoredFile $storedFile): void
    {
        if ($storedFile->isProcessed()) {
            return;
        }

        $original = Storage::disk($storedFile->disk)->get($storedFile->path);

        if ($original === null) {
            return;
        }

        $smaller = $this->optimizer->optimize($original, $storedFile->mime_type);

        StoredFile::withLock($storedFile->hash, function () use ($storedFile, $smaller): void {
            $this->finish($storedFile->fresh(), $smaller);
        });
    }

    private function finish(?StoredFile $storedFile, ?OptimizedImage $smaller): void
    {
        if ($storedFile === null || $storedFile->isProcessed()) {
            return;
        }

        if ($smaller === null) {
            $storedFile->markAsProcessed();

            return;
        }

        $this->replace($storedFile, $smaller);
    }

    /**
     * Write the new file, point the record to it, then remove the old file.
     * A crash in between can leave a spare file behind, but never a record
     * without a file.
     */
    private function replace(StoredFile $storedFile, OptimizedImage $optimized): void
    {
        $disk = Storage::disk($storedFile->disk);
        $oldPath = $storedFile->path;
        $newPath = StoredFile::pathFor($storedFile->hash, $optimized->extension);

        if (! $disk->put($newPath, $optimized->contents)) {
            throw new RuntimeException("Could not write optimized image [{$newPath}].");
        }

        $storedFile->update([
            'path' => $newPath,
            'mime_type' => $optimized->mimeType,
            'size' => $optimized->size(),
            'processed_at' => now(),
        ]);

        if ($oldPath !== $newPath) {
            $disk->delete($oldPath);
        }
    }
}
