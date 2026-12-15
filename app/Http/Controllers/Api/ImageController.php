<?php

namespace App\Http\Controllers\Api;

use App\Actions\Images\DeleteImage;
use App\Actions\Images\UploadImage;
use App\Http\Controllers\Controller;
use App\Http\Requests\Images\IndexImagesRequest;
use App\Http\Requests\Images\StoreImageRequest;
use App\Http\Resources\ImageResource;
use App\Http\Responses\ImageFileResponse;
use App\Models\Image;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

class ImageController extends Controller
{
    /**
     * List the current user's images, newest first.
     */
    public function index(IndexImagesRequest $request): AnonymousResourceCollection
    {
        $images = $request->user()
            ->images()
            ->with('storedFile')
            ->orderByDesc('id')
            ->cursorPaginate($request->perPage());

        return ImageResource::collection($images);
    }

    /**
     * Upload an image.
     *
     * The resource answers 201 for a new record and 200 when the user has
     * already uploaded exactly the same file (Laravel derives the status
     * from the model's `wasRecentlyCreated` flag).
     */
    public function store(StoreImageRequest $request, UploadImage $uploadImage): ImageResource
    {
        return ImageResource::make($uploadImage->handle($request->user(), $request->upload()));
    }

    /**
     * Return the image file itself.
     */
    public function show(Image $image): ImageFileResponse
    {
        Gate::authorize('view', $image);

        return new ImageFileResponse($image);
    }

    public function destroy(Image $image, DeleteImage $deleteImage): Response
    {
        Gate::authorize('delete', $image);

        $deleteImage->handle($image);

        return response()->noContent();
    }
}
