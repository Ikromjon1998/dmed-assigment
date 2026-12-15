<?php

namespace App\Contracts;

use App\Data\OptimizedImage;

interface ImageOptimizer
{
    /**
     * Re-encode an image so it takes less space without a visible loss of quality.
     *
     * Returns null when there is no smaller version: the image cannot be
     * processed, or re-encoding would not save any space.
     */
    public function optimize(string $contents, string $mimeType): ?OptimizedImage;
}
