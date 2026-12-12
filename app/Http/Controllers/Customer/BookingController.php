<?php

namespace App\Http\Controllers\Customer;

use App\Actions\Orders\PlaceBooking;
use App\Exceptions\BookingException;
use App\Exceptions\CouponException;
use App\Http\Controllers\CatalogueController;
use App\Http\Requests\PlaceBookingRequest;
use App\Http\Requests\QuoteRequest;
use App\Models\CustomerAddress;
use App\Models\Service;
use App\Models\TimeSlot;
use App\Services\PricingService;
use App\Services\ProviderEligibility;
use App\Services\SslCommerzPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * @phpstan-import-type BookingData from PlaceBooking
 */
class BookingController
{
    public function create(Request $request, SslCommerzPaymentService $onlinePayments): Response
    {
        $tz = config('marketplace.timezone');
        $today = Carbon::now($tz);

        $addresses = $request->user()->customerAddresses()->with('serviceArea:id,name,is_active')
            ->orderByDesc('is_default')->orderBy('label')->get()
            ->map(fn (CustomerAddress $a) => [
                'id' => $a->id,
                'label' => $a->label,
                'address_line' => $a->address_line,
                'area' => $a->serviceArea?->name,
                'contact_phone' => $a->contact_phone,
                'serviceable' => (bool) $a->serviceArea?->is_active,
                'is_default' => $a->is_default,
            ]);

        $preselected = collect(Arr::wrap($request->query('service')))->flatten()
            ->map(fn ($v) => (int) $v)->filter()->unique()->values()->all();

        return Inertia::render('marketplace/customer/Checkout', [
            'services' => Service::query()->bookable()->with('category:id,name,slug')->orderBy('services.name')->get()
                ->map(fn (Service $s) => CatalogueController::card($s)),
            'addresses' => $addresses,
            'timeSlots' => TimeSlot::query()->active()->orderBy('sort_order')->orderBy('starts_at')->get()
                ->map(fn (TimeSlot $t) => ['id' => $t->id, 'label' => $t->displayLabel()]),
            'preselected' => $preselected,
            'minDate' => $today->toDateString(),
            'maxDate' => $today->copy()->addDays((int) config('marketplace.booking.max_days_ahead'))->toDateString(),
            'idempotencyKey' => (string) Str::uuid(),
            'onlinePaymentAvailable' => $onlinePayments->isAvailable(),
        ]);
    }

    /** Live price preview. The browser never supplies prices; this is the server's calculation. */
    public function quote(QuoteRequest $request, PricingService $pricing, ProviderEligibility $eligibility): JsonResponse
    {
        $user = $request->user();
        $data = $request->validated();
        $couponError = null;

        try {
            $quote = $pricing->quote($data['items'], $data['coupon_code'] ?? null, $user);
        } catch (CouponException $e) {
            $couponError = $e->getMessage();
            $quote = $pricing->quote($data['items'], null, $user);
        }

        $availability = null;

        if (! empty($data['customer_address_id']) && ! empty($data['scheduled_date']) && ! empty($data['time_slot_id'])) {
            $address = $user->customerAddresses()->find((int) $data['customer_address_id']);
            $slot = TimeSlot::query()->active()->find((int) $data['time_slot_id']);

            if ($address && $slot) {
                $ok = $eligibility->slotHasCapacity($quote->serviceIds(), (int) $address->service_area_id, $data['scheduled_date'], (int) $slot->id);
                $availability = [
                    'ok' => $ok,
                    'message' => $ok ? 'A provider is available for this slot.' : 'No provider is free for this area and time. Try another slot or date.',
                ];
            }
        }

        return response()->json([
            'quote' => $quote->toArray(),
            'coupon_error' => $couponError,
            'availability' => $availability,
        ]);
    }

    public function store(
        PlaceBookingRequest $request,
        PlaceBooking $placeBooking,
        SslCommerzPaymentService $onlinePayments,
    ): RedirectResponse {
        /** @var BookingData $data */
        $data = $request->validated();

        if (($data['payment_method'] ?? 'cash') === 'sslcommerz' && ! $onlinePayments->isAvailable()) {
            return back()
                ->withInput()
                ->withErrors(['payment_method' => __('Online payments are not configured yet. Choose cash for now.')]);
        }

        $order = $placeBooking->handle($request->user(), $data);

        if ($order->payment_method === 'sslcommerz') {
            try {
                return redirect()->away($onlinePayments->startCheckout($order, $request->user()));
            } catch (BookingException $exception) {
                return redirect()
                    ->route('customer.orders.show', $order->order_number)
                    ->with('error', $exception->getMessage());
            }
        }

        return redirect()
            ->route('customer.orders.show', $order->order_number)
            ->with('success', 'Booking placed. We will assign a provider and keep this page updated.');
    }
}
