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
        $disk = Storage::disk($storedFile->disk);

        // The optimization job may have replaced the file since this record
        // was loaded, so a missing file is looked up once more.
        if (! $disk->exists($storedFile->path)) {
            $storedFile->refresh();
        }

        abort_unless($disk->exists($storedFile->path), Response::HTTP_NOT_FOUND);

        // The path contains the content hash and the current format, so it
        // is a ready-made validator: it changes exactly when the bytes do.
        $headers = [
            'Content-Type' => $storedFile->mime_type,
            'Cache-Control' => 'private, no-cache',
            'ETag' => '"'.hash('xxh128', $storedFile->path).'"',
        ];

        if (in_array($headers['ETag'], $request->getETags(), true)) {
            return response('', Response::HTTP_NOT_MODIFIED, $headers);
        }

        return $disk->response($storedFile->path, $this->image->downloadName(), $headers);
    }
}
