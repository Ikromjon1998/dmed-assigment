<?php

namespace App\Enums;

/**
 * The image formats accepted for upload, by the MIME type detected from the
 * file content.
 */
enum ImageType: string
{
    case Png = 'image/png';
    case Jpeg = 'image/jpeg';

    /**
     * @return list<string>
     */
    public static function mimeTypes(): array
    {
        return array_map(fn (self $type): string => $type->value, self::cases());
    }

    public function extension(): string
    {
        return match ($this) {
            self::Png => 'png',
            self::Jpeg => 'jpg',
        };
    }
}
