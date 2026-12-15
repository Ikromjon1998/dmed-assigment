<?php

use App\Models\Image;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    Queue::fake();

    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

it('deletes the image and its file', function (): void {
    $id = $this->postJson('/api/images', ['image' => uploadedFile('diagram.png', pngGraphic())])->json('data.id');

    $this->deleteJson("/api/images/{$id}")->assertNoContent();

    expect(Image::count())->toBe(0)
        ->and(StoredFile::count())->toBe(0)
        ->and(Storage::disk(config('uploads.disk'))->allFiles())->toBeEmpty();

    $this->getJson("/api/images/{$id}")->assertNotFound();
});

it('keeps the file while another user still has the same image', function (): void {
    $contents = jpegPhoto();
    $mine = $this->postJson('/api/images', ['image' => uploadedFile('mine.jpg', $contents)])->json('data.id');

    $otherUser = User::factory()->create();
    Sanctum::actingAs($otherUser);
    $theirs = $this->postJson('/api/images', ['image' => uploadedFile('theirs.jpg', $contents)])->json('data.id');

    $this->deleteJson("/api/images/{$theirs}")->assertNoContent();

    expect(StoredFile::count())->toBe(1)
        ->and(Storage::disk(config('uploads.disk'))->allFiles())->toHaveCount(1);

    Sanctum::actingAs($this->user);
    expect($this->get("/api/images/{$mine}")->assertOk()->streamedContent())->toBe($contents);

    $this->deleteJson("/api/images/{$mine}")->assertNoContent();

    expect(StoredFile::count())->toBe(0)
        ->and(Storage::disk(config('uploads.disk'))->allFiles())->toBeEmpty();
});

it('cannot delete an image that belongs to another user', function (): void {
    $image = Image::factory()->create();

    $this->deleteJson("/api/images/{$image->id}")
        ->assertNotFound()
        ->assertExactJson(['message' => 'Not found.']);

    expect($image->fresh())->not->toBeNull();
});

it('can store the same file again after it was deleted', function (): void {
    $contents = pngGraphic();
    $id = $this->postJson('/api/images', ['image' => uploadedFile('diagram.png', $contents)])->json('data.id');
    $this->deleteJson("/api/images/{$id}")->assertNoContent();

    $newId = $this->postJson('/api/images', ['image' => uploadedFile('diagram.png', $contents)])
        ->assertCreated()
        ->json('data.id');

    expect($newId)->not->toBe($id)
        ->and($this->get("/api/images/{$newId}")->assertOk()->streamedContent())->toBe($contents);
});
