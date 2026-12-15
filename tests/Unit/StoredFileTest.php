<?php

use App\Models\StoredFile;

it('builds a content-addressed path spread over two directory levels', function (): void {
    $hash = hash('sha256', 'content');

    expect(StoredFile::pathFor($hash, 'webp'))
        ->toBe(sprintf('images/%s/%s/%s.webp', substr($hash, 0, 2), substr($hash, 2, 2), $hash));
});

it('gives the same content the same path', function (): void {
    expect(StoredFile::pathFor(hash('sha256', 'a'), 'png'))
        ->toBe(StoredFile::pathFor(hash('sha256', 'a'), 'png'))
        ->not->toBe(StoredFile::pathFor(hash('sha256', 'b'), 'png'));
});
