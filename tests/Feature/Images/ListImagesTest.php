<?php

use App\Models\Image;
use App\Models\User;
use Laravel\Sanctum\Sanctum;

beforeEach(function (): void {
    $this->user = User::factory()->create();
    Sanctum::actingAs($this->user);
});

it('lists only the images of the current user, newest first', function (): void {
    [$older, $newer] = Image::factory()->count(2)->for($this->user)->create();
    Image::factory()->count(3)->create();

    $this->getJson('/api/images')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.id', $newer->id)
        ->assertJsonPath('data.1.id', $older->id)
        ->assertJsonStructure(['data' => [['id', 'original_name', 'mime_type', 'size', 'processed', 'url', 'created_at']]]);
});

it('returns an empty list for a user without images', function (): void {
    Image::factory()->create();

    $this->getJson('/api/images')->assertOk()->assertJsonCount(0, 'data');
});

it('paginates with a cursor', function (): void {
    $images = Image::factory()->count(5)->for($this->user)->create();

    $firstPage = $this->getJson('/api/images?per_page=2')
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('meta.per_page', 2);

    $secondPage = $this->getJson('/api/images?per_page=2&cursor='.$firstPage->json('meta.next_cursor'))
        ->assertOk()
        ->assertJsonCount(2, 'data');

    $thirdPage = $this->getJson('/api/images?per_page=2&cursor='.$secondPage->json('meta.next_cursor'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('meta.next_cursor', null);

    $listed = collect([$firstPage, $secondPage, $thirdPage])->flatMap(fn ($page) => $page->json('data.*.id'));

    expect($listed->all())->toBe($images->pluck('id')->reverse()->values()->all());
});

it('validates the page size', function (mixed $perPage): void {
    $this->getJson('/api/images?per_page='.$perPage)
        ->assertUnprocessable()
        ->assertJsonValidationErrors('per_page');
})->with([0, 101, 'many']);

it('loads the stored files without a query per image', function (): void {
    Image::factory()->count(10)->for($this->user)->create();

    $this->expectsDatabaseQueryCount(2);

    $this->getJson('/api/images')->assertOk();
});
