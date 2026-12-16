<?php

use App\Contracts\ImageOptimizer;
use App\Data\OptimizedImage;
use App\Http\Responses\ImageFileResponse;
use App\Jobs\OptimizeStoredFile;
use App\Models\Image;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

/**
 * Put a file on the fake disk the way an upload would.
 */
function storeFile(string $contents, string $extension, string $mimeType): StoredFile
{
    $hash = hash('sha256', $contents);
    $path = StoredFile::pathFor($hash, $extension);

    Storage::disk(config('uploads.disk'))->put($path, $contents);

    return StoredFile::factory()->create([
        'hash' => $hash,
        'path' => $path,
        'mime_type' => $mimeType,
        'size' => strlen($contents),
        'original_size' => strlen($contents),
    ]);
}

/**
 * Replace the real optimizer with one that returns a fixed result.
 */
function fakeOptimizer(?OptimizedImage $result): void
{
    app()->instance(ImageOptimizer::class, new readonly class($result) implements ImageOptimizer
    {
        public function __construct(private ?OptimizedImage $result) {}

        public function optimize(string $contents, string $mimeType): ?OptimizedImage
        {
            return $this->result;
        }
    });
}

it('replaces a JPEG with a smaller WebP', function (): void {
    $contents = jpegPhoto();
    $storedFile = storeFile($contents, 'jpg', 'image/jpeg');
    $originalPath = $storedFile->path;

    OptimizeStoredFile::dispatchSync($storedFile);

    $storedFile->refresh();
    $disk = Storage::disk(config('uploads.disk'));

    expect($storedFile->mime_type)->toBe('image/webp')
        ->and($storedFile->path)->toBe(StoredFile::pathFor($storedFile->hash, 'webp'))
        ->and($storedFile->size)->toBeLessThan(strlen($contents))
        ->and($storedFile->size)->toBe($disk->size($storedFile->path))
        ->and($storedFile->original_size)->toBe(strlen($contents))
        ->and($storedFile->isProcessed())->toBeTrue();

    $disk->assertMissing($originalPath);
    expect($disk->allFiles())->toHaveCount(1);
});

it('replaces a PNG with a smaller WebP', function (): void {
    $contents = pngGraphic();
    $storedFile = storeFile($contents, 'png', 'image/png');

    OptimizeStoredFile::dispatchSync($storedFile);

    expect($storedFile->refresh()->mime_type)->toBe('image/webp')
        ->and($storedFile->size)->toBeLessThan(strlen($contents));
});

it('keeps the original when there is no smaller version', function (): void {
    $contents = jpegPhoto();
    $storedFile = storeFile($contents, 'jpg', 'image/jpeg');

    fakeOptimizer(null);

    OptimizeStoredFile::dispatchSync($storedFile);

    expect($storedFile->refresh()->mime_type)->toBe('image/jpeg')
        ->and($storedFile->size)->toBe(strlen($contents))
        ->and($storedFile->isProcessed())->toBeTrue()
        ->and(Storage::disk(config('uploads.disk'))->get($storedFile->path))->toBe($contents);
});

it('does nothing when it runs a second time', function (): void {
    $storedFile = storeFile(jpegPhoto(), 'jpg', 'image/jpeg');

    OptimizeStoredFile::dispatchSync($storedFile);
    $afterFirstRun = $storedFile->refresh()->getAttributes();

    OptimizeStoredFile::dispatchSync($storedFile);

    expect($storedFile->refresh()->getAttributes())->toBe($afterFirstRun);
});

it('is dropped when the file is deleted before a worker picks the job up', function (): void {
    config(['queue.default' => 'database']);
    $storedFile = storeFile(jpegPhoto(), 'jpg', 'image/jpeg');

    OptimizeStoredFile::dispatch($storedFile);
    $storedFile->delete();

    $this->artisan('queue:work', ['--once' => true])->assertSuccessful();

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0);
});

it('writes nothing when the image is deleted while it is being encoded', function (): void {
    $storedFile = storeFile(jpegPhoto(), 'jpg', 'image/jpeg');
    $disk = Storage::disk(config('uploads.disk'));

    $this->mock(ImageOptimizer::class)
        ->shouldReceive('optimize')
        ->andReturnUsing(function () use ($storedFile, $disk): OptimizedImage {
            $storedFile->delete();
            $disk->delete($storedFile->path);

            return new OptimizedImage('smaller', 'image/webp', 'webp');
        });

    OptimizeStoredFile::dispatchSync($storedFile);

    expect(StoredFile::count())->toBe(0)
        ->and($disk->allFiles())->toBeEmpty();
});

it('keeps the file when the smaller version has the same format', function (): void {
    $storedFile = storeFile(jpegPhoto(), 'jpg', 'image/jpeg');

    fakeOptimizer(new OptimizedImage('smaller', 'image/jpeg', 'jpg'));

    OptimizeStoredFile::dispatchSync($storedFile);

    expect(Storage::disk(config('uploads.disk'))->get($storedFile->refresh()->path))->toBe('smaller')
        ->and($storedFile->size)->toBe(7);
});

it('times out before the queue would hand the job to a second worker', function (): void {
    $timeout = (new ReflectionClass(OptimizeStoredFile::class))
        ->getAttributes(Timeout::class)[0]
        ->newInstance()
        ->timeout;

    expect($timeout)->toBeLessThan(config('queue.connections.database.retry_after'));
});

it('serves the optimized version after an upload', function (): void {
    Sanctum::actingAs(User::factory()->create());
    $contents = jpegPhoto();

    // The test queue is synchronous: the job runs right after the upload.
    $id = $this->postJson('/api/images', ['image' => uploadedFile('holiday.jpg', $contents)])
        ->assertCreated()
        ->json('data.id');

    $this->getJson('/api/images')
        ->assertJsonPath('data.0.mime_type', 'image/webp')
        ->assertJsonPath('data.0.processed', true);

    $response = $this->get("/api/images/{$id}")
        ->assertOk()
        ->assertHeader('Content-Type', 'image/webp')
        ->assertHeader('Content-Disposition', 'inline; filename=holiday.webp');

    expect(strlen($response->streamedContent()))->toBeLessThan(strlen($contents));
});

it('still deduplicates after the file was converted', function (): void {
    Sanctum::actingAs(User::factory()->create());
    $contents = jpegPhoto();

    $this->postJson('/api/images', ['image' => uploadedFile('a.jpg', $contents)])->assertCreated();

    Sanctum::actingAs(User::factory()->create());
    $this->postJson('/api/images', ['image' => uploadedFile('b.jpg', $contents)])
        ->assertCreated()
        ->assertJsonPath('data.mime_type', 'image/webp');

    expect(StoredFile::count())->toBe(1)
        ->and(Storage::disk(config('uploads.disk'))->allFiles())->toHaveCount(1);
});

it('serves the new file to a request that loaded the record before the swap', function (): void {
    $storedFile = storeFile(jpegPhoto(), 'jpg', 'image/jpeg');
    $image = Image::factory()->for($storedFile)->create();

    // A download request has already loaded the record...
    $loadedEarlier = Image::with('storedFile')->findOrFail($image->id);

    // ...when the job swaps the file for its WebP version.
    OptimizeStoredFile::dispatchSync($storedFile);

    $response = (new ImageFileResponse($loadedEarlier))->toResponse(request());

    expect($response->getStatusCode())->toBe(200)
        ->and($response->headers->get('Content-Type'))->toBe('image/webp');
});
