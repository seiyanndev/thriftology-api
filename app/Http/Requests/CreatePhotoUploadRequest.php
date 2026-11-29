<?php

namespace App\Http\Requests;

use App\Models\Item;
use App\Models\ItemPhoto;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class CreatePhotoUploadRequest extends FormRequest
{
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
        return [
            'content_type' => ['required', Rule::in(array_keys(ItemPhoto::CONTENT_TYPES))],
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
