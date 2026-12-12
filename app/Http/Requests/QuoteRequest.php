<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class QuoteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null; // role is enforced by route middleware
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1', 'max:'.config('marketplace.booking.max_items')],
            'items.*.service_id' => ['required', 'integer', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:'.config('marketplace.booking.max_quantity')],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'customer_address_id' => ['nullable', 'integer'],
            'scheduled_date' => ['nullable', 'date_format:Y-m-d'],
            'time_slot_id' => ['nullable', 'integer'],
        ];
    }
}
