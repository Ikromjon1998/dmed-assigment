<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Random\Engine\Mt19937;
use Random\Randomizer;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| Feature tests run against a fresh database and a fake storage disk, so
| nothing is ever written to the real image storage.
|
*/

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(fn () => Storage::fake(config('uploads.disk')))
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Helpers
|--------------------------------------------------------------------------
*/

/**
 * A real upload built from raw bytes.
 *
 * Laravel's UploadedFile::fake() reports the MIME type from the file name.
 * These tests need the type to be detected from the content, exactly as in
 * production, so they use a genuine UploadedFile in test mode.
 */
function uploadedFile(string $name, string $contents): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'upload');
    file_put_contents($path, $contents);

    return new UploadedFile($path, $name, null, null, true);
}

/**
 * Bytes of a photo-like JPEG: smooth gradients with soft shapes on top.
 * The same seed always produces the same bytes.
 */
function jpegPhoto(int $seed = 1, int $width = 320, int $height = 240): string
{
    return encodeImage(drawTestImage($seed, $width, $height), fn ($image): bool => imagejpeg($image, null, 95));
}

/**
 * Bytes of a PNG with the same kind of content.
 */
function pngGraphic(int $seed = 1, int $width = 320, int $height = 240): string
{
    return encodeImage(drawTestImage($seed, $width, $height), fn ($image): bool => imagepng($image));
}

function drawTestImage(int $seed, int $width, int $height): GdImage
{
    $random = new Randomizer(new Mt19937($seed));
    $image = imagecreatetruecolor($width, $height);

    for ($y = 0; $y < $height; $y++) {
        $shade = (int) (255 * $y / $height);
        imageline($image, 0, $y, $width, $y, imagecolorallocate($image, $shade, 120, 255 - $shade));
    }

    for ($i = 0; $i < 40; $i++) {
        imagefilledellipse(
            $image,
            $random->getInt(0, $width),
            $random->getInt(0, $height),
            $random->getInt(10, 80),
            $random->getInt(10, 80),
            imagecolorallocate($image, $random->getInt(0, 255), $random->getInt(0, 255), $random->getInt(0, 255)),
        );
    }

    return $image;
}

/**
 * @param  callable(GdImage): mixed  $encoder
 */
function encodeImage(GdImage $image, callable $encoder): string
{
    ob_start();
    $encoder($image);

    return (string) ob_get_clean();
}
