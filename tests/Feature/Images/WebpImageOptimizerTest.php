<?php

use App\Contracts\ImageOptimizer;
use App\Services\Images\WebpImageOptimizer;

function optimizer(int $quality = 82): WebpImageOptimizer
{
    return app()->make(WebpImageOptimizer::class, ['quality' => $quality]);
}

/**
 * @return list<int>
 */
function pixels(string $contents): array
{
    $image = imagecreatefromstring($contents);
    $pixels = [];

    for ($x = 0; $x < imagesx($image); $x += 7) {
        for ($y = 0; $y < imagesy($image); $y += 7) {
            $pixels[] = imagecolorat($image, $x, $y);
        }
    }

    return $pixels;
}

/**
 * Add an EXIF block that tells viewers to rotate the picture, the way a
 * phone camera does when it is held upright.
 */
function withExifOrientation(string $jpeg, int $orientation): string
{
    $tiff = "II*\0".pack('V', 8)                             // little-endian TIFF header, first IFD at offset 8
        .pack('v', 1)                                        // one entry
        .pack('vvVV', 0x0112, 3, 1, $orientation)            // Orientation, SHORT, count 1, value
        .pack('V', 0);                                       // no further IFD
    $segment = "Exif\0\0".$tiff;

    // Insert the APP1 segment right after the JPEG start marker.
    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($segment) + 2).$segment.substr($jpeg, 2);
}

it('turns a JPEG into a smaller WebP of the same dimensions', function (): void {
    $jpeg = jpegPhoto(width: 400, height: 300);

    $optimized = optimizer()->optimize($jpeg, 'image/jpeg');

    expect($optimized->mimeType)->toBe('image/webp')
        ->and($optimized->extension)->toBe('webp')
        ->and($optimized->size())->toBeLessThan(strlen($jpeg))
        ->and(getimagesizefromstring($optimized->contents))->toMatchArray([0 => 400, 1 => 300, 'mime' => 'image/webp']);
});

it('keeps every pixel of a PNG', function (): void {
    $png = pngGraphic();

    $optimized = optimizer()->optimize($png, 'image/png');

    expect($optimized->size())->toBeLessThan(strlen($png))
        ->and(pixels($optimized->contents))->toBe(pixels($png));
});

it('uses the configured quality for JPEG sources', function (): void {
    $jpeg = jpegPhoto();

    $high = optimizer(quality: 95)->optimize($jpeg, 'image/jpeg');
    $low = optimizer(quality: 40)->optimize($jpeg, 'image/jpeg');

    expect($low->size())->toBeLessThan($high->size());
});

it('applies the EXIF orientation before the metadata is dropped', function (): void {
    // 400 x 300 pixels, marked "rotate 90 degrees to display" - a portrait
    // photo taken with the phone held upright.
    $jpeg = withExifOrientation(jpegPhoto(width: 400, height: 300), 6);

    expect(exif_read_data('data://image/jpeg;base64,'.base64_encode($jpeg))['Orientation'])->toBe(6);

    $optimized = optimizer()->optimize($jpeg, 'image/jpeg');

    // The pixels themselves are now upright: 300 wide, 400 high.
    expect(getimagesizefromstring($optimized->contents))->toMatchArray([0 => 300, 1 => 400]);
});

it('drops the metadata even when the app is configured for Imagick', function (): void {
    // Imagick would copy the EXIF block into the WebP file.
    config(['images.default' => 'imagick']);

    $optimized = optimizer()->optimize(withExifOrientation(jpegPhoto(width: 400, height: 300), 6), 'image/jpeg');

    expect($optimized)->not->toBeNull()
        ->and($optimized->contents)->not->toContain('EXIF');
});

it('returns null when the WebP version would not be smaller', function (): void {
    $alreadySmall = encodeImage(drawTestImage(1, 320, 240), fn ($image): bool => imagejpeg($image, null, 10));

    expect(optimizer()->optimize($alreadySmall, 'image/jpeg'))->toBeNull();
});

it('returns null for data that is not an image', function (): void {
    expect(optimizer()->optimize('definitely not an image', 'image/jpeg'))->toBeNull();
});

it('is the implementation behind the ImageOptimizer contract', function (): void {
    config(['uploads.optimization.webp_quality' => 55]);

    expect(resolve(ImageOptimizer::class))->toBeInstanceOf(WebpImageOptimizer::class);
});
