<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Support\Str;

class ReservationConfirmationService
{
    public function confirmPaid(
        Reservation $reservation,
        ?string $paymentType = null,
        ?string $transactionStatus = null,
    ): void {
        $reservation->forceFill([
            'status' => 'confirmed',
            'payment_status' => 'paid',
            'paid_at' => $reservation->paid_at ?? now(),
            'voucher_code' => $reservation->voucher_code ?: Str::upper(Str::random(12)),
            'expires_at' => null,
            'payment_type' => $paymentType ?? $reservation->payment_type,
            'transaction_status' => $transactionStatus ?? $reservation->transaction_status,
        ])->save();
    }
}
