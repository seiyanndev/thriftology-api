<?php

namespace App\Http\Controllers;

use App\Http\Requests\CreatePhotoUploadRequest;
use App\Models\Item;
use App\Models\ItemPhoto;
use App\Storage\SupabaseStorage;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Str;

/**
 * Step 1 of adding a photo: a one-time link the browser uploads the file to directly.
 * Step 2 is POST /items/{item}/photos with the returned path.
 */
class ItemPhotoUploadController extends Controller
{
    public function __invoke(CreatePhotoUploadRequest $request, Item $item, SupabaseStorage $storage): JsonResponse
    {
        $contentType = $request->validated('content_type');
        $path = ItemPhoto::pathFor($item, (string) Str::uuid(), ItemPhoto::CONTENT_TYPES[$contentType]);

        return response()->json(['data' => [
            'path' => $path,
            'upload_url' => $storage->createUploadUrl($path),
            'method' => 'PUT',
            'content_type' => $contentType,
            'expires_in' => SupabaseStorage::UPLOAD_LINK_SECONDS,
        ]]);
    }
}
