<?php

namespace App\Models;

use Database\Factories\ImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An image as one user sees it. The bytes live in the related StoredFile.
 *
 * @property string $id
 * @property int $user_id
 * @property int $stored_file_id
 * @property string $original_name
 * @property Carbon|null $created_at
 * @property-read StoredFile $storedFile
 * @property-read User $user
 */
#[Fillable(['stored_file_id', 'original_name'])]
class Image extends Model
{
    /** @use HasFactory<ImageFactory> */
    use HasFactory, HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<StoredFile, $this>
     */
    public function storedFile(): BelongsTo
    {
        return $this->belongsTo(StoredFile::class);
    }

    /**
     * File name offered to the client: the original name with the extension
     * of the format the file is served in now.
     */
    public function downloadName(): string
    {
        $name = pathinfo($this->original_name, PATHINFO_FILENAME);
        $extension = pathinfo($this->storedFile->path, PATHINFO_EXTENSION);

        return ($name !== '' ? $name : $this->id).'.'.$extension;
    }
}
