<?php

use App\Jobs\OptimizeStoredFile;
use App\Models\Image;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    // Optimization has its own tests; here the job is only recorded.
    Queue::fake();

    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

it('stores a PNG', function (): void {
    $contents = pngGraphic();

    $response = $this->postJson('/api/images', ['image' => uploadedFile('diagram.png', $contents)]);

    $image = Image::sole();
    $path = StoredFile::pathFor(hash('sha256', $contents), 'png');

    $response->assertCreated()->assertJson(['data' => [
        'id' => $image->id,
        'original_name' => 'diagram.png',
        'mime_type' => 'image/png',
        'size' => strlen($contents),
        'optimized' => false,
        'url' => route('api.images.show', $image),
    ]]);

    expect($image->user_id)->toBe($this->user->id)
        ->and($image->storedFile->path)->toBe($path);

    Storage::disk(config('uploads.disk'))->assertExists($path);
});

it('stores a JPEG', function (): void {
    $this->postJson('/api/images', ['image' => uploadedFile('photo.jpeg', jpegPhoto())])
        ->assertCreated()
        ->assertJsonPath('data.mime_type', 'image/jpeg');

    expect(StoredFile::sole()->path)->toEndWith('.jpg');
});

it('rejects every format except PNG and JPEG', function (string $name, string $contents): void {
    $this->postJson('/api/images', ['image' => uploadedFile($name, $contents)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    expect(Image::count())->toBe(0)
        ->and(Storage::disk(config('uploads.disk'))->allFiles())->toBeEmpty();
})->with([
    'gif' => ['animation.gif', fn (): string => encodeImage(drawTestImage(1, 50, 50), fn ($image): bool => imagegif($image))],
    'webp' => ['picture.webp', fn (): string => encodeImage(drawTestImage(1, 50, 50), fn ($image): bool => imagewebp($image))],
    'svg' => ['vector.svg', '<svg xmlns="http://www.w3.org/2000/svg" width="10" height="10"></svg>'],
    'pdf' => ['document.pdf', "%PDF-1.4\n1 0 obj\n<<>>\nendobj\ntrailer\n<<>>\n%%EOF"],
    'text' => ['notes.txt', 'just some text'],
]);

it('detects the type from the content, not from the file name', function (): void {
    $this->postJson('/api/images', ['image' => uploadedFile('script.png', '<?php echo "not an image";')])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');

    $this->postJson('/api/images', ['image' => uploadedFile('animation.png', encodeImage(
        drawTestImage(1, 50, 50),
        fn ($image): bool => imagegif($image),
    ))])->assertUnprocessable()->assertJsonValidationErrors('image');
});

it('rejects a file larger than 5 MB', function (): void {
    // A valid JPEG followed by padding: only the size is wrong.
    $contents = jpegPhoto().str_repeat("\0", 5 * 1024 * 1024);

    $this->postJson('/api/images', ['image' => uploadedFile('huge.jpg', $contents)])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');
});

it('accepts a file just under 5 MB', function (): void {
    $photo = jpegPhoto();
    $contents = $photo.str_repeat("\0", 5 * 1024 * 1024 - strlen($photo));

    $this->postJson('/api/images', ['image' => uploadedFile('large.jpg', $contents)])
        ->assertCreated();
});

it('rejects an image with oversized dimensions', function (): void {
    config(['uploads.max_dimension' => 100]);

    $this->postJson('/api/images', ['image' => uploadedFile('wide.png', pngGraphic(width: 101, height: 50))])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('image');
});

it('requires a file', function (): void {
    $this->postJson('/api/images')->assertUnprocessable()->assertJsonValidationErrors('image');
    $this->postJson('/api/images', ['image' => 'not-a-file'])->assertUnprocessable();
});

describe('deduplication', function (): void {
    it('returns the existing image when the same user uploads the same file again', function (): void {
        $contents = pngGraphic();

        $first = $this->postJson('/api/images', ['image' => uploadedFile('first.png', $contents)])
            ->assertCreated();

        $second = $this->postJson('/api/images', ['image' => uploadedFile('second.png', $contents)])
            ->assertOk();

        expect($second->json('data.id'))->toBe($first->json('data.id'))
            ->and(Image::count())->toBe(1)
            ->and(StoredFile::count())->toBe(1)
            ->and(Storage::disk(config('uploads.disk'))->allFiles())->toHaveCount(1);
    });

    it('stores the bytes once when different users upload the same file', function (): void {
        $contents = jpegPhoto();

        $this->postJson('/api/images', ['image' => uploadedFile('mine.jpg', $contents)])->assertCreated();

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/images', ['image' => uploadedFile('theirs.jpg', $contents)])->assertCreated();

        expect(Image::count())->toBe(2)
            ->and(StoredFile::count())->toBe(1)
            ->and(Storage::disk(config('uploads.disk'))->allFiles())->toHaveCount(1);
    });

    it('stores different files separately', function (): void {
        $this->postJson('/api/images', ['image' => uploadedFile('a.png', pngGraphic(seed: 1))])->assertCreated();
        $this->postJson('/api/images', ['image' => uploadedFile('b.png', pngGraphic(seed: 2))])->assertCreated();

        expect(StoredFile::count())->toBe(2)
            ->and(Storage::disk(config('uploads.disk'))->allFiles())->toHaveCount(2);
    });
});

describe('optimization', function (): void {
    it('is queued once per unique file', function (): void {
        $contents = pngGraphic();

        $this->postJson('/api/images', ['image' => uploadedFile('a.png', $contents)]);
        $this->postJson('/api/images', ['image' => uploadedFile('b.png', $contents)]);

        Sanctum::actingAs(User::factory()->create());
        $this->postJson('/api/images', ['image' => uploadedFile('c.png', $contents)]);

        Queue::assertPushedTimes(OptimizeStoredFile::class, 1);
        Queue::assertPushed(
            OptimizeStoredFile::class,
            fn (OptimizeStoredFile $job): bool => $job->storedFile->is(StoredFile::sole()),
        );
    });

    it('is not queued when it is switched off', function (): void {
        config(['uploads.optimization.enabled' => false]);

        $this->postJson('/api/images', ['image' => uploadedFile('a.png', pngGraphic())])->assertCreated();

        Queue::assertNothingPushed();
    });
});

it('limits the upload rate per user', function (): void {
    config(['uploads.per_minute' => 2]);

    $this->postJson('/api/images', ['image' => uploadedFile('a.png', pngGraphic(seed: 1))])->assertCreated();
    $this->postJson('/api/images', ['image' => uploadedFile('b.png', pngGraphic(seed: 2))])->assertCreated();
    $this->postJson('/api/images', ['image' => uploadedFile('c.png', pngGraphic(seed: 3))])->assertTooManyRequests();
});
