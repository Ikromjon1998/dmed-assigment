<?php

use App\Models\Image;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Queue::fake();

    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

it('returns the image file', function (): void {
    $contents = pngGraphic();
    $id = $this->postJson('/api/images', ['image' => uploadedFile('diagram.png', $contents)])->json('data.id');

    $response = $this->get("/api/images/{$id}");

    $response->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('Content-Length', (string) strlen($contents))
        ->assertHeader('Content-Disposition', 'inline; filename=diagram.png');

    expect($response->streamedContent())->toBe($contents);
});

it('answers 304 when the client already has the current version', function (): void {
    $id = $this->postJson('/api/images', ['image' => uploadedFile('diagram.png', pngGraphic())])->json('data.id');

    $etag = $this->get("/api/images/{$id}")->assertOk()->headers->get('ETag');

    $this->get("/api/images/{$id}", ['If-None-Match' => $etag])
        ->assertStatus(304)
        ->assertHeader('ETag', $etag);
});

it('hides images that belong to another user', function (): void {
    $image = Image::factory()->create();

    $this->getJson("/api/images/{$image->id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});

it('answers 404 for an unknown or malformed id', function (string $id): void {
    $this->getJson("/api/images/{$id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
})->with(['01JF0000000000000000000000', '42', 'not-an-id']);

it('lets each owner of a shared file download it', function (): void {
    $contents = jpegPhoto();
    $mine = $this->postJson('/api/images', ['image' => uploadedFile('mine.jpg', $contents)])->json('data.id');

    Sanctum::actingAs(User::factory()->create());
    $theirs = $this->postJson('/api/images', ['image' => uploadedFile('theirs.jpg', $contents)])->json('data.id');

    expect($this->get("/api/images/{$theirs}")->assertOk()->streamedContent())->toBe($contents);

    // Sharing the bytes does not share access to the other user's record.
    $this->getJson("/api/images/{$mine}")->assertNotFound();
});

it('answers 404 when the file is missing from storage', function (): void {
    $image = Image::factory()->for($this->user)->create();

    $this->getJson("/api/images/{$image->id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);
});

it('does not expose stored files through any direct URL', function (): void {
    $this->postJson('/api/images', ['image' => uploadedFile('diagram.png', pngGraphic())])->assertCreated();

    $path = StoredFile::sole()->path;

    // Even with the exact storage path, the API route is the only way in.
    $this->get("/{$path}")->assertNotFound();
    $this->get("/storage/{$path}")->assertNotFound();
});
