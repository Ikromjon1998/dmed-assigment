<?php

namespace App\Http\Resources;

use App\Models\Image;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Image
 */
class ImageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'original_name' => $this->original_name,
            // Type and size describe the file as it is served right now; both
            // change once the background optimization has converted it.
            'mime_type' => $this->storedFile->mime_type,
            'size' => $this->storedFile->size,
            'optimized' => $this->storedFile->isOptimized(),
            'url' => route('api.images.show', $this->id),
            'created_at' => $this->created_at,
        ];
    }
}
