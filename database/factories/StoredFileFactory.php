<?php

namespace Database\Factories;

use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    /**
     * Describes a stored PNG. The factory does not write anything to disk.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $hash = hash('sha256', fake()->unique()->uuid());
        $size = fake()->numberBetween(10_000, 2_000_000);

        return [
            'hash' => $hash,
            'disk' => config('uploads.disk'),
            'path' => StoredFile::pathFor($hash, 'png'),
            'mime_type' => 'image/png',
            'size' => $size,
            'original_size' => $size,
            'optimized_at' => null,
        ];
    }
}
