<?php

namespace App\Http\Requests;

use App\ItemStatus;
use App\Models\Item;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A partial update: send only the fields that change. Ownership is checked by ItemPolicy.
 */
class UpdateItemRequest extends FormRequest
{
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
            'brand' => ['sometimes', 'required', 'string', 'max:120'],
            'name' => ['sometimes', 'required', 'string', 'max:160'],
            'category' => ['sometimes', 'required', 'string', 'max:60'],
            'color' => ['sometimes', 'nullable', 'string', 'max:60'],
            'size' => ['sometimes', 'nullable', 'string', 'max:30'],
            'bought_price_cents' => ['sometimes', 'required', ...$price],
            'asking_price_cents' => ['sometimes', 'required', ...$price],
            'status' => ['sometimes', Rule::enum(ItemStatus::class)],
            'sold_price_cents' => ['sometimes', 'nullable', ...$price],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
