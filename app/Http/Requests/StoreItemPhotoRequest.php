<?php

namespace App\Http\Requests;

use App\Models\Item;
use App\Models\ItemPhoto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Validator;

/**
 * Records a photo the browser has uploaded with a link from /photos/upload-url.
 */
class StoreItemPhotoRequest extends FormRequest
{
    private const UUID_PATTERN = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';

    /**
     * Only the item's owner; anyone else gets a 404 before validation runs.
     */
    public function authorize(): bool
    {
        Gate::authorize('update', $this->item());

        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $item = $this->item();
        $extensions = implode('|', ItemPhoto::CONTENT_TYPES);

        return [
            // Only paths under this user's item, as issued by the upload-url endpoint.
            'path' => [
                'required',
                'string',
                "regex:#^users/{$item->user_id}/items/{$item->id}/".self::UUID_PATTERN."\.({$extensions})$#",
                'unique:item_photos,storage_path',
            ],
            'width' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'height' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'path.regex' => 'The path must be an upload path issued for this item.',
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($this->item()->photos()->count() >= ItemPhoto::MAX_PER_ITEM) {
                    $validator->errors()->add('photos', 'This item already has '.ItemPhoto::MAX_PER_ITEM.' photos. Delete one first.');
                }
            },
        ];
    }

    public function item(): Item
    {
        return $this->route('item');
    }
}
