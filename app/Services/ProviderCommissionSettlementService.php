<?php

namespace App\Services;

use App\Exceptions\BookingException;
use App\Models\Provider;
use App\Models\ProviderWalletTransaction;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ProviderCommissionSettlementService
{
    public function record(
        Provider $provider,
        User $admin,
        int $amountMinor,
        string $method,
        ?string $externalReference,
        string $idempotencyKey,
    ): ProviderWalletTransaction {
        if ($amountMinor <= 0) {
            throw new BookingException('Enter a settlement amount greater than zero.');
        }

        $reference = "settlement:{$provider->id}:{$idempotencyKey}";

        try {
            return DB::transaction(function () use ($provider, $admin, $amountMinor, $method, $externalReference, $reference) {
                $provider = Provider::query()->lockForUpdate()->findOrFail($provider->id);
                $existing = ProviderWalletTransaction::query()->where('reference', $reference)->first();

                if ($existing) {
                    if (
                        (int) $existing->provider_id === (int) $provider->id
                        && (int) $existing->created_by_user_id === (int) $admin->id
                        && $existing->type === 'commission_settlement'
                        && Money::toMinor((string) $existing->amount) === -$amountMinor
                        && $existing->settlement_method === $method
                        && $existing->external_reference === $externalReference
                    ) {
                        return $existing;
                    }

                    throw new BookingException('This settlement reference was already used for a different transaction.');
                }

                $balanceDue = Money::toMinor((string) $provider->wallet_balance);

                if ($amountMinor > $balanceDue) {
                    throw new BookingException("The settlement cannot exceed the provider's outstanding commission.");
                }

                if ($method !== 'cash' && ! $externalReference) {
                    throw new BookingException('Enter the bank or mobile-money transaction reference.');
                }

                return ProviderWalletTransaction::forceCreate([
                    'provider_id' => $provider->id,
                    'order_id' => null,
                    'created_by_user_id' => $admin->id,
                    'type' => 'commission_settlement',
                    'amount' => Money::fromMinor(-$amountMinor),
                    'currency' => config('marketplace.currency'),
                    'reference' => $reference,
                    'settlement_method' => $method,
                    'external_reference' => $externalReference,
                    'description' => 'Provider commission settlement',
                ]);
            });
        } catch (UniqueConstraintViolationException $e) {
            if ($externalReference && ProviderWalletTransaction::query()->where('external_reference', $externalReference)->exists()) {
                throw new BookingException('That external transaction reference has already been recorded.');
            }

            throw $e;
        }
    }
}
