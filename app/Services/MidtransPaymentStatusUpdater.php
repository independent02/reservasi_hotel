<?php

namespace App\Services;

use App\Models\Reservation;
use Illuminate\Support\Facades\DB;

class MidtransPaymentStatusUpdater
{
    private const RANK_PENDING = 1;

    private const RANK_FAILED = 2;

    private const RANK_PAID = 3;

    private const RANK_CANCELLED = 4;

    public function update(
        Reservation $reservation,
        string $orderId,
        string $transactionStatus,
        ?string $paymentType,
        ?string $fraudStatus,
        ReservationConfirmationService $confirmation,
    ): array {
        return DB::transaction(function () use (
            $reservation,
            $orderId,
            $transactionStatus,
            $paymentType,
            $fraudStatus,
            $confirmation,
        ): array {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! $locked->isMidtrans() || $locked->midtrans_order_id !== $orderId) {
                return ['status' => 'ignored', 'message' => __('Pesanan tidak ditemukan.')];
            }

            $state = $this->desiredState($transactionStatus, $fraudStatus);
            if ($state === null) {
                return ['status' => 'ignored', 'message' => __('Status transaksi tidak didukung.')];
            }

            $desiredRank = $this->rank($state);
            $currentRank = $this->currentRank($locked);

            if ($desiredRank < $currentRank || $currentRank === self::RANK_CANCELLED) {
                return ['status' => 'duplicate', 'message' => __('Notifikasi sudah diproses sebelumnya.')];
            }

            if ($desiredRank === $currentRank) {
                $locked->forceFill([
                    'transaction_status' => $transactionStatus,
                    'payment_type' => $paymentType ?? $locked->payment_type,
                ])->save();

                return ['status' => 'duplicate', 'message' => __('Notifikasi sudah diproses sebelumnya.')];
            }

            if ($state === 'paid') {
                $confirmation->confirmPaid($locked, $paymentType, $transactionStatus);
            } elseif ($state === 'failed') {
                $canRetry = $locked->expires_at === null || $locked->expires_at->isFuture();
                $locked->update([
                    'status' => $canRetry
                        ? 'pending'
                        : ($transactionStatus === 'expire' ? 'expired' : 'cancelled'),
                    'payment_status' => $canRetry ? 'pending' : 'cancelled',
                    'transaction_status' => $transactionStatus,
                    'payment_type' => $canRetry ? null : ($paymentType ?? $locked->payment_type),
                    'snap_payment_channel' => $canRetry ? null : $locked->snap_payment_channel,
                ]);
            } else {
                $locked->update([
                    'status' => 'pending',
                    'payment_status' => 'pending',
                    'transaction_status' => $transactionStatus,
                    'payment_type' => $paymentType ?? $locked->payment_type,
                ]);
            }

            return [
                'status' => 'processed',
                'message' => __('Notifikasi diproses.'),
                'payment_status' => $locked->fresh()->payment_status,
                'transaction_status' => $transactionStatus,
                'payment_type' => $paymentType ?? $locked->payment_type,
            ];
        });
    }

    private function desiredState(string $status, ?string $fraudStatus): ?string
    {
        if ($status === 'settlement' || ($status === 'capture' && $fraudStatus === 'accept')) {
            return 'paid';
        }

        if ($status === 'pending') {
            return 'pending';
        }

        if (in_array($status, ['expire', 'cancel', 'deny', 'failure'], true)) {
            return 'failed';
        }

        return null;
    }

    private function rank(string $state): int
    {
        return match ($state) {
            'paid' => self::RANK_PAID,
            'failed' => self::RANK_FAILED,
            default => self::RANK_PENDING,
        };
    }

    private function currentRank(Reservation $reservation): int
    {
        if ($reservation->cancelled_at !== null && $reservation->payment_status === 'cancelled') {
            return self::RANK_CANCELLED;
        }

        if ($reservation->payment_status === 'paid' || $reservation->status === 'confirmed') {
            return self::RANK_PAID;
        }

        if ($reservation->hasFailedMidtransPayment()) {
            return self::RANK_FAILED;
        }

        if (in_array($reservation->status, ['cancelled', 'expired', 'refunded'], true)
            || $reservation->payment_status === 'cancelled') {
            return self::RANK_FAILED;
        }

        return self::RANK_PENDING;
    }
}
