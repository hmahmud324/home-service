<?php

namespace App\Services;

use App\Exceptions\BookingException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class SslCommerzGateway
{
    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function createSession(array $data): array
    {
        $response = $this->request()->asForm()->post($this->baseUrl().'/gwprocess/v4/api.php', [
            ...$data,
            'store_id' => $this->storeId(),
            'store_passwd' => $this->storePassword(),
        ]);

        return $this->jsonResponse($response, 'SSLCOMMERZ returned an invalid checkout response.');
    }

    /** @return array<string, mixed> */
    public function validateTransaction(string $validationId): array
    {
        $response = $this->request()->get($this->baseUrl().'/validator/api/validationserverAPI.php', [
            'val_id' => $validationId,
            'store_id' => $this->storeId(),
            'store_passwd' => $this->storePassword(),
            'format' => 'json',
        ]);

        return $this->jsonResponse($response, 'SSLCOMMERZ returned an invalid validation response.');
    }

    /** @return array<string, mixed> */
    public function initiateRefund(string $bankTransactionId, string $amount, string $reason, string $reference): array
    {
        $response = $this->request()->get($this->baseUrl().'/validator/api/merchantTransIDvalidationAPI.php', [
            'bank_tran_id' => $bankTransactionId,
            'refund_amount' => $amount,
            'refund_remarks' => $reason,
            'refe_id' => $reference,
            'store_id' => $this->storeId(),
            'store_passwd' => $this->storePassword(),
            'format' => 'json',
        ]);

        return $this->jsonResponse($response, 'SSLCOMMERZ returned an invalid refund response.');
    }

    /** @return array<string, mixed> */
    public function refundStatus(string $refundReference): array
    {
        $response = $this->request()->get($this->baseUrl().'/validator/api/merchantTransIDvalidationAPI.php', [
            'refund_ref_id' => $refundReference,
            'store_id' => $this->storeId(),
            'store_passwd' => $this->storePassword(),
            'format' => 'json',
        ]);

        return $this->jsonResponse($response, 'SSLCOMMERZ returned an invalid refund-status response.');
    }

    public function isAllowedCheckoutUrl(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);
        $expectedHost = parse_url($this->baseUrl(), PHP_URL_HOST);

        return parse_url($url, PHP_URL_SCHEME) === 'https'
            && is_string($host)
            && $host === $expectedHost;
    }

    /** @param array<string, mixed> $payload */
    public function isValidIpnSignature(array $payload): bool
    {
        $verifyKeys = $payload['verify_key'] ?? null;
        $signature = $payload['verify_sign'] ?? null;

        if (! is_string($verifyKeys) || trim($verifyKeys) === '' || ! is_string($signature) || ! preg_match('/^[a-f0-9]{32}$/i', $signature)) {
            return false;
        }

        $values = [];

        foreach (explode(',', $verifyKeys) as $key) {
            $key = trim($key);

            if ($key === '' || ! preg_match('/^[A-Za-z0-9_]+$/', $key) || ! is_scalar($payload[$key] ?? null)) {
                return false;
            }

            $values[$key] = (string) $payload[$key];
        }

        $values['store_passwd'] = md5($this->storePassword());
        ksort($values, SORT_STRING);
        $hashInput = implode('&', array_map(
            fn (string $key, string $value): string => "{$key}={$value}",
            array_keys($values),
            array_values($values),
        ));

        return hash_equals(strtolower($signature), md5($hashInput));
    }

    public function assertConfigured(): void
    {
        if (! is_string(config('sslcommerz.store_id')) || trim(config('sslcommerz.store_id')) === ''
            || ! is_string(config('sslcommerz.store_password')) || trim(config('sslcommerz.store_password')) === '') {
            throw new BookingException('Online payments are not configured. Choose cash payment or contact support.');
        }

        if (! in_array(config('sslcommerz.mode'), ['sandbox', 'live'], true)) {
            throw new BookingException('Online payments are unavailable because the gateway mode is invalid.');
        }
    }

    public function isConfigured(): bool
    {
        return is_string(config('sslcommerz.store_id'))
            && trim(config('sslcommerz.store_id')) !== ''
            && is_string(config('sslcommerz.store_password'))
            && trim(config('sslcommerz.store_password')) !== ''
            && in_array(config('sslcommerz.mode'), ['sandbox', 'live'], true);
    }

    private function request(): PendingRequest
    {
        $this->assertConfigured();

        return Http::acceptJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    private function baseUrl(): string
    {
        return config('sslcommerz.mode') === 'live'
            ? 'https://securepay.sslcommerz.com'
            : 'https://sandbox.sslcommerz.com';
    }

    private function storeId(): string
    {
        $this->assertConfigured();

        return (string) config('sslcommerz.store_id');
    }

    private function storePassword(): string
    {
        $this->assertConfigured();

        return (string) config('sslcommerz.store_password');
    }

    /** @return array<string, mixed> */
    private function jsonResponse(Response $response, string $message): array
    {
        $response->throw();
        $data = $response->json();

        if (! is_array($data)) {
            throw new UnexpectedValueException($message);
        }

        return $data;
    }
}
