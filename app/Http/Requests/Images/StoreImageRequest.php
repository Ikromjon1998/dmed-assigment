<?php

namespace App\Http\Requests\Images;

use App\Enums\ImageType;
use App\Http\Requests\AuthenticatedRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use LogicException;

class StoreImageRequest extends AuthenticatedRequest
{
    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $maxDimension = config()->integer('uploads.max_dimension');

        return [
            'image' => [
                'required',
                File::types(ImageType::mimeTypes())->max(config()->integer('uploads.max_kilobytes')),
                Rule::dimensions()->maxWidth($maxDimension)->maxHeight($maxDimension),
            ],
        ];
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('image');

        return $file instanceof UploadedFile
            ? $file
            : throw new LogicException('The image has not been validated.');
    }
}
