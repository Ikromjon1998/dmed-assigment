<?php

namespace App\Data;

final readonly class OptimizedImage
{
    public function __construct(
        public string $contents,
        public string $mimeType,
        public string $extension,
    ) {}

    public function size(): int
    {
        return strlen($this->contents);
    }
}
