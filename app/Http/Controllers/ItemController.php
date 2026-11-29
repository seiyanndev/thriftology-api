<?php

namespace App\Http\Controllers;

use App\Http\Requests\ListItemsRequest;
use App\Http\Requests\StoreItemRequest;
use App\Http\Requests\UpdateItemRequest;
use App\Http\Resources\ItemResource;
use App\Models\Item;
use App\Models\ItemPhoto;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

/**
 * The signed-in user's inventory. Item responses include their photos with expiring viewing links.
 */
class ItemController extends Controller
{
    public function index(ListItemsRequest $request): AnonymousResourceCollection
    {
        $filters = $request->validated();

        $items = $request->user()->items()
            ->with('photos')
            ->when($filters['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['category'] ?? null, fn ($query, string $category) => $query->where('category', $category))
            ->when($filters['q'] ?? null, fn ($query, string $term) => $query->search($term))
            ->sortedBy($filters['sort'] ?? 'newest')
            ->paginate($filters['per_page'] ?? ListItemsRequest::DEFAULT_PER_PAGE)
            ->withQueryString();

        // One storage request signs every photo on the page.
        ItemPhoto::withSignedUrls($items->getCollection()->flatMap->photos);

        return ItemResource::collection($items);
    }

    /**
     * Returns 201 with the new item, which has no photos yet.
     */
    public function store(StoreItemRequest $request): ItemResource
    {
        $item = $request->user()->items()->create($request->validated());
        $item->setRelation('photos', $item->newCollection());

        return new ItemResource($item);
    }

    public function show(Item $item): ItemResource
    {
        Gate::authorize('view', $item);

        return new ItemResource($this->withPhotos($item));
    }

    public function update(UpdateItemRequest $request, Item $item): ItemResource
    {
        Gate::authorize('update', $item);

        $item->update($request->validated());

        return new ItemResource($this->withPhotos($item));
    }

    /**
     * Soft delete, so a mistaken delete can be undone later. Photos stay until the item is removed for good.
     */
    public function destroy(Item $item): Response
    {
        Gate::authorize('delete', $item);

        $item->delete();

        return response()->noContent();
    }

    private function withPhotos(Item $item): Item
    {
        $item->load('photos');
        ItemPhoto::withSignedUrls($item->photos);

        return $item;
    }
}
