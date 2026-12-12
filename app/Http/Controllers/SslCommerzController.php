<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Models\PaymentAttempt;
use App\Services\SslCommerzGateway;
use App\Services\SslCommerzPaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class SslCommerzController
{
    public function success(Request $request, SslCommerzPaymentService $payments): RedirectResponse
    {
        $attempt = $this->findAttempt((string) $request->input('tran_id'));

        if (! $attempt) {
            return redirect()->route('home')->with('error', 'The payment response could not be matched to an order.');
        }

        try {
            $payments->confirm($attempt->transaction_id, (string) $request->input('val_id'));
        } catch (BookingException $exception) {
            return redirect()
                ->route('customer.orders.show', $attempt->payment->order->order_number)
                ->with('error', $exception->getMessage());
        }

        return redirect()
            ->route('customer.orders.show', $attempt->payment->order->order_number)
            ->with('success', 'SSLCOMMERZ confirmed your payment.');
    }

    public function fail(Request $request): RedirectResponse
    {
        return $this->returnToOrder((string) $request->input('tran_id'), 'The online checkout did not complete. Your 15-minute payment window is still open.');
    }

    public function cancel(Request $request): RedirectResponse
    {
        return $this->returnToOrder((string) $request->input('tran_id'), 'You cancelled the online checkout. Your 15-minute payment window is still open.');
    }

    public function ipn(Request $request, SslCommerzPaymentService $payments, SslCommerzGateway $gateway): Response
    {
        if (! $gateway->isValidIpnSignature($request->all())) {
            return response('Invalid notification signature.', 403);
        }

        $attempt = $this->findAttempt((string) $request->input('tran_id'));

        if (! $attempt) {
            return response('Unknown transaction.', 404);
        }

        try {
            $payments->confirm($attempt->transaction_id, (string) $request->input('val_id'));
        } catch (BookingException) {
            return response('Payment validation is not complete.', 422);
        }

        return response('Payment verified.', 200);
    }

    private function returnToOrder(string $transactionId, string $message): RedirectResponse
    {
        $attempt = $this->findAttempt($transactionId);

        return $attempt
            ? redirect()->route('customer.orders.show', $attempt->payment->order->order_number)->with('error', $message)
            : redirect()->route('home')->with('error', 'The payment response could not be matched to an order.');
    }

    private function findAttempt(string $transactionId): ?PaymentAttempt
    {
        if ($transactionId === '') {
            return null;
        }

        return PaymentAttempt::query()
            ->where('transaction_id', $transactionId)
            ->with('payment.order')
            ->first();
    }
}
