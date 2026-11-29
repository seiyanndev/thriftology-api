<?php

namespace App\Http\Requests;

use App\ItemStatus;
use App\Models\Item;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreItemRequest extends FormRequest
{
    /**
     * Any signed-in user can add items to their own inventory.
     */
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $price = ['integer', 'min:0', 'max:'.Item::MAX_PRICE_CENTS];

        return [
            'brand' => ['required', 'string', 'max:120'],
            'name' => ['required', 'string', 'max:160'],
            'category' => ['required', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:60'],
            'size' => ['nullable', 'string', 'max:30'],
            'bought_price_cents' => ['required', ...$price],
            'asking_price_cents' => ['required', ...$price],
            'status' => ['sometimes', Rule::enum(ItemStatus::class)],
            // Kept only when the item is sold; defaults to the asking price.
            'sold_price_cents' => ['nullable', ...$price],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
