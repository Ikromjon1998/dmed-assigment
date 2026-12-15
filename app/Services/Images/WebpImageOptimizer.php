<?php

namespace App\Services\Images;

use App\Contracts\ImageOptimizer;
use App\Data\OptimizedImage;
use Illuminate\Image\ImageException;
use Illuminate\Image\ImageManager;

final readonly class WebpImageOptimizer implements ImageOptimizer
{
    /**
     * Quality 100 switches the WebP encoder to lossless mode.
     */
    private const int LOSSLESS = 100;

    public function __construct(
        private ImageManager $images,
        private int $quality,
    ) {}

    /**
     * Laravel's image component applies the EXIF orientation to the pixels
     * while decoding and writes the result without metadata, so the image
     * still looks right and carries no private data.
     */
    public function optimize(string $contents, string $mimeType): ?OptimizedImage
    {
        try {
            $webp = $this->images
                ->fromBytes($contents)
                ->optimize(format: 'webp', quality: $this->qualityFor($mimeType))
                ->toBytes();
        } catch (ImageException) {
            return null;
        }

        return strlen($webp) < strlen($contents)
            ? new OptimizedImage($webp, 'image/webp', 'webp')
            : null;
    }

    /**
     * PNG is a lossless format, typically used for screenshots, graphics and
     * transparency, where lossy artefacts are easy to see - so it stays
     * lossless. JPEG is already lossy, so a high-quality lossy WebP is
     * visually the same and much smaller.
     */
    private function qualityFor(string $mimeType): int
    {
        return $mimeType === 'image/png' ? self::LOSSLESS : $this->quality;
    }
}
