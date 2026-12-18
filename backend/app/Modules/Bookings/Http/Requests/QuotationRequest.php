<?php

namespace App\Modules\Bookings\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuotationRequest extends FormRequest
{
    public function rules(): array
    {
        $money = ['numeric', 'min:0', 'max:9999999999.99', 'decimal:0,2'];

        return [
            'items' => [$this->isMethod('post') ? 'required' : 'sometimes', 'array', 'min:1', 'max:50'],
            'items.*.description' => ['required', 'string', 'max:255'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:1000'],
            'items.*.unit_price' => ['required', ...$money],
            'taxes' => ['sometimes', 'nullable', ...$money],
            'fees' => ['sometimes', 'nullable', ...$money],
            'discount' => ['sometimes', 'nullable', ...$money],
            'currency' => ['sometimes', 'string', 'size:3', 'alpha'],
            'valid_until' => ['nullable', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:10000'],
            'terms' => ['nullable', 'string', 'max:10000'],
        ];
    }
}
