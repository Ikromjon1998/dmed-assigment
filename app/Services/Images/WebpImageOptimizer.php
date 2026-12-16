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
     * The EXIF orientation is applied to the pixels while decoding, and GD
     * writes no metadata, so the image still looks right and carries no
     * private data such as GPS positions. GD is pinned on purpose: Imagick
     * would copy the EXIF block into the WebP file.
     */
    public function optimize(string $contents, string $mimeType): ?OptimizedImage
    {
        try {
            $webp = $this->images
                ->fromBytes($contents)
                ->usingGd()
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
     * PNGs (screenshots, graphics) show lossy artefacts easily, so they stay
     * lossless. JPEG is already lossy, so a high-quality lossy WebP looks the
     * same and is much smaller.
     */
    private function qualityFor(string $mimeType): int
    {
        return $mimeType === 'image/png' ? self::LOSSLESS : $this->quality;
    }
}
