<?php

namespace App\Actions\Images;

use App\Contracts\ImageOptimizer;
use App\Data\OptimizedImage;
use App\Models\StoredFile;

final readonly class OptimizeImage
{
    public function __construct(private ImageOptimizer $optimizer) {}

    /**
     * Replace a stored file with a smaller version of the same image.
     *
     * The slow encoding runs without the lock. Only saving the result takes
     * it, and that step works on fresh data: the image may have been deleted,
     * or optimized by another worker, in the meantime.
     */
    public function handle(StoredFile $storedFile): void
    {
        if ($storedFile->isOptimized()) {
            return;
        }

        $original = $storedFile->contents();

        if ($original === null) {
            return;
        }

        $smaller = $this->optimizer->optimize($original, $storedFile->mime_type);

        StoredFile::lockFor($storedFile->hash)->block(10, function () use ($storedFile, $smaller): void {
            $this->finish($storedFile->fresh(), $smaller);
        });
    }

    private function finish(?StoredFile $storedFile, ?OptimizedImage $smaller): void
    {
        if ($storedFile === null || $storedFile->isOptimized()) {
            return;
        }

        if ($smaller === null) {
            $storedFile->markAsOptimized();

            return;
        }

        $storedFile->replaceWith($smaller);
    }
}
