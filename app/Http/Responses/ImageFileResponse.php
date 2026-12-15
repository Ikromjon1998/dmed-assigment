<?php

namespace App\Http\Responses;

use App\Models\Image;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/**
 * The image file itself, with support for conditional requests.
 */
final readonly class ImageFileResponse implements Responsable
{
    public function __construct(private Image $image) {}

    public function toResponse($request): Response
    {
        $storedFile = $this->image->storedFile;
        $path = $storedFile->existingPath() ?? abort(Response::HTTP_NOT_FOUND);

        // The path contains the content hash and the current format, so it
        // is a ready-made validator: it changes exactly when the bytes do.
        $headers = [
            'Content-Type' => $storedFile->mime_type,
            'Cache-Control' => 'private, no-cache',
            'ETag' => '"'.hash('xxh128', $path).'"',
        ];

        if (in_array($headers['ETag'], $request->getETags(), true)) {
            return response('', Response::HTTP_NOT_MODIFIED, $headers);
        }

        return Storage::disk($storedFile->disk)->response($path, $this->image->downloadName(), $headers);
    }
}
