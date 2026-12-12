<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PlaceBookingRequest extends FormRequest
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
            'customer_address_id' => ['required', 'integer'],
            'scheduled_date' => ['required', 'date_format:Y-m-d'],
            'time_slot_id' => ['required', 'integer'],
            'coupon_code' => ['nullable', 'string', 'max:40'],
            'customer_notes' => ['nullable', 'string', 'max:500'],
            'payment_method' => ['sometimes', 'in:cash,sslcommerz'],
            'payment_phone' => [
                'required_if:payment_method,sslcommerz',
                'nullable',
                'string',
                'max:30',
                'regex:/^\+?[0-9\s\-]{7,20}$/',
            ],
            'idempotency_key' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Select at least one service.',
            'items.min' => 'Select at least one service.',
            'customer_address_id.required' => 'Choose an address.',
            'scheduled_date.required' => 'Choose a date.',
            'time_slot_id.required' => 'Choose a time slot.',
        ];
    }
}
