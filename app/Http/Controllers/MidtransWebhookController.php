<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\ReservationConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController
{
    private const RANK_PENDING = 1;

    private const RANK_FAILED = 2;

    private const RANK_PAID = 3;

    private const RANK_CANCELLED = 4;

    public function handle(Request $request, ReservationConfirmationService $confirmation): JsonResponse
    {
        $payload = $request->validate([
            'order_id' => ['required', 'string', 'max:64'],
            'status_code' => ['required', 'string', 'max:8'],
            'gross_amount' => ['required', 'numeric'],
            'signature_key' => ['required', 'string', 'size:128'],
            'transaction_status' => ['required', 'string', 'max:32'],
            'payment_type' => ['sometimes', 'nullable', 'string', 'max:32'],
            'fraud_status' => ['sometimes', 'nullable', 'string', 'max:16'],
        ]);

        $serverKey = (string) config('services.midtrans.server_key');
        if ($serverKey === '') {
            Log::error('Midtrans notification received without a configured server key.', [
                'order_id' => $payload['order_id'],
            ]);

            return response()->json(['message' => __('Notifikasi Midtrans belum dikonfigurasi.')], 500);
        }

        $expectedSignature = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].$serverKey,
        );
        if (! hash_equals($expectedSignature, strtolower($payload['signature_key']))) {
            Log::warning('Invalid Midtrans notification signature.', [
                'order_id' => $payload['order_id'],
                'transaction_status' => $payload['transaction_status'],
            ]);

            return response()->json(['message' => __('Tanda tangan notifikasi tidak valid.')], 400);
        }

        $reservation = Reservation::query()
            ->where('midtrans_order_id', $payload['order_id'])
            ->first();

        if (! $reservation || ! str_starts_with($payload['order_id'], 'STV-'.$reservation->id.'-')) {
            Log::warning('Midtrans notification has no matching reservation.', [
                'order_id' => $payload['order_id'],
            ]);

            return response()->json(['message' => __('Pesanan tidak ditemukan.')], 404);
        }

        if ((int) round((float) $payload['gross_amount']) !== (int) round((float) $reservation->total_price)) {
            Log::warning('Midtrans notification amount does not match the reservation.', [
                'reservation_id' => $reservation->id,
                'order_id' => $payload['order_id'],
            ]);

            return response()->json(['message' => __('Nominal pembayaran tidak sesuai.')], 400);
        }

        $desiredState = $this->desiredState($payload);
        if ($desiredState === null) {
            return response()->json([
                'status' => 'ignored',
                'message' => __('Status transaksi tidak didukung.'),
            ]);
        }

        $result = DB::transaction(function () use ($payload, $reservation, $confirmation, $desiredState): array {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);

            if (! $locked->isMidtrans() || $locked->midtrans_order_id !== $payload['order_id']) {
                return ['status' => 'ignored', 'message' => __('Pesanan tidak ditemukan.')];
            }

            $desiredRank = $this->rank($desiredState);
            if ($desiredRank <= $this->currentRank($locked)) {
                return ['status' => 'duplicate', 'message' => __('Notifikasi sudah diproses sebelumnya.')];
            }

            $paymentType = $payload['payment_type'] ?? null;
            $transactionStatus = $payload['transaction_status'];

            if ($desiredState === 'paid') {
                $confirmation->confirmPaid($locked, $paymentType, $transactionStatus);
            } elseif ($desiredState === 'failed') {
                $locked->update([
                    'status' => $transactionStatus === 'expire' ? 'expired' : 'cancelled',
                    'payment_status' => 'cancelled',
                    'transaction_status' => $transactionStatus,
                    'payment_type' => $paymentType ?? $locked->payment_type,
                ]);
            } else {
                $locked->update([
                    'status' => 'pending',
                    'payment_status' => 'pending',
                    'transaction_status' => $transactionStatus,
                    'payment_type' => $paymentType ?? $locked->payment_type,
                ]);
            }

            Log::info('Midtrans notification applied to reservation.', [
                'reservation_id' => $locked->id,
                'order_id' => $payload['order_id'],
                'transaction_status' => $transactionStatus,
                'state' => $desiredState,
            ]);

            return ['status' => 'processed', 'message' => __('Notifikasi diproses.')];
        });

        return response()->json($result);
    }

    private function desiredState(array $payload): ?string
    {
        $status = $payload['transaction_status'];

        if ($status === 'settlement') {
            return 'paid';
        }

        if ($status === 'capture' && ($payload['fraud_status'] ?? null) === 'accept') {
            return 'paid';
        }

        if ($status === 'pending') {
            return 'pending';
        }

        if (in_array($status, ['expire', 'cancel', 'deny'], true)) {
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

        if (in_array($reservation->status, ['cancelled', 'expired', 'refunded'], true)
            || $reservation->payment_status === 'cancelled') {
            return self::RANK_FAILED;
        }

        return self::RANK_PENDING;
    }
}
