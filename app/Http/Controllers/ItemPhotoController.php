<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreItemPhotoRequest;
use App\Http\Resources\ItemPhotoResource;
use App\Models\Item;
use App\Models\ItemPhoto;
use App\Storage\SupabaseStorage;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ItemPhotoController extends Controller
{
    /**
     * Record a photo after the browser has uploaded it. Returns 201 with a viewing link.
     */
    public function store(StoreItemPhotoRequest $request, Item $item, SupabaseStorage $storage): ItemPhotoResource
    {
        $path = $request->validated('path');
        $stored = $storage->objectInfo($path);

        if ($stored === null) {
            throw ValidationException::withMessages(['path' => 'No uploaded photo was found at this path. Upload the file first.']);
        }

        $contentType = strtolower(trim(strtok($stored['content_type'], ';')));

        if (! array_key_exists($contentType, ItemPhoto::CONTENT_TYPES)) {
            $storage->delete([$path]);

            throw ValidationException::withMessages(['path' => 'The uploaded file must be a JPEG, PNG or WebP image.']);
        }

        $photo = $item->photos()->create([
            'storage_path' => $path,
            'position' => ($item->photos()->max('position') ?? -1) + 1,
            'content_type' => $contentType,
            'size_bytes' => $stored['size_bytes'],
            'width' => $request->validated('width'),
            'height' => $request->validated('height'),
        ]);

        ItemPhoto::withSignedUrls(collect([$photo]));

        return new ItemPhotoResource($photo);
    }

    /**
     * Delete the photo and its file. A photo of a different item answers 404 (scoped binding).
     */
    public function destroy(Item $item, ItemPhoto $photo, SupabaseStorage $storage): Response
    {
        Gate::authorize('update', $item);

        $storage->delete([$photo->storage_path]);
        $photo->delete();

        return response()->noContent();
    }
}
