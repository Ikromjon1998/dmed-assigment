<?php

namespace App\Actions\Images;

use App\Enums\ImageType;
use App\Jobs\OptimizeStoredFile;
use App\Models\Image;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

final class UploadImage
{
    /**
     * The file content is identified by its SHA-256 hash. Content that is
     * already stored is never written again - the user just gets a record
     * that points to it. Uploading the same image twice returns the existing
     * record (check `wasRecentlyCreated` on the result).
     */
    public function handle(User $user, UploadedFile $file): Image
    {
        $hash = hash_file('sha256', $file->getRealPath());

        if ($hash === false) {
            throw new RuntimeException('Could not read the uploaded file.');
        }

        // Under the lock, "does it exist? - then create it" cannot race with
        // another upload, a delete or the optimization job for this content.
        $image = StoredFile::withLock($hash, fn (): Image => $this->createRecords($user, $file, $hash));

        // Queued only for new content, after the transaction is committed and
        // the lock is released (the job takes the same lock).
        if ($image->storedFile->wasRecentlyCreated && config()->boolean('uploads.optimization.enabled')) {
            OptimizeStoredFile::dispatch($image->storedFile);
        }

        return $image;
    }

    private function createRecords(User $user, UploadedFile $file, string $hash): Image
    {
        return DB::transaction(function () use ($user, $file, $hash): Image {
            $storedFile = StoredFile::firstWhere('hash', $hash) ?? $this->store($file, $hash);

            return $user->images()
                ->firstOrCreate(
                    ['stored_file_id' => $storedFile->id],
                    ['original_name' => $file->getClientOriginalName()],
                )
                ->setRelation('storedFile', $storedFile);
        });
    }

    private function store(UploadedFile $file, string $hash): StoredFile
    {
        $diskName = config()->string('uploads.disk');
        $size = (int) $file->getSize();

        // Type and extension come from the detected content, never from the
        // client-supplied file name or Content-Type header.
        $mimeType = (string) $file->getMimeType();
        $type = ImageType::tryFrom($mimeType)
            ?? throw new InvalidArgumentException("Unsupported image type [{$mimeType}].");

        $path = StoredFile::pathFor($hash, $type->extension());

        // The row is created first and the file is written inside the same
        // transaction: if the write fails, the row is rolled back with it.
        $storedFile = StoredFile::create([
            'hash' => $hash,
            'disk' => $diskName,
            'path' => $path,
            'mime_type' => $type->value,
            'size' => $size,
            'original_size' => $size,
        ]);

        if (Storage::disk($diskName)->putFileAs(dirname($path), $file, basename($path)) === false) {
            throw new RuntimeException("Could not store the uploaded file [{$path}].");
        }

        return $storedFile;
    }
}
