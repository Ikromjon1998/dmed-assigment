<?php

namespace App\Actions\Images;

use App\Models\Image;
use App\Models\StoredFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

final class DeleteImage
{
    /**
     * Delete the user's image record. The file itself is removed from disk
     * only when no other record points to the same content any more.
     */
    public function handle(Image $image): void
    {
        $hash = $image->storedFile->hash;

        StoredFile::lockFor($hash)->block(10, function () use ($image): void {
            $orphan = DB::transaction(function () use ($image): ?StoredFile {
                $image->delete();

                // Re-read under the lock: the optimization job may have moved
                // the file to a new path since this request loaded it.
                $storedFile = StoredFile::find($image->stored_file_id);

                if ($storedFile === null || $storedFile->images()->exists()) {
                    return null;
                }

                $storedFile->delete();

                return $storedFile;
            });

            // Remove the bytes only after the database change is committed,
            // so a failed transaction can never leave a record without a file.
            if ($orphan !== null) {
                Storage::disk($orphan->disk)->delete($orphan->path);
            }
        });
    }
}
