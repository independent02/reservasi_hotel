<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\MidtransPaymentStatusUpdater;
use App\Services\ReservationConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class MidtransWebhookController
{
    public function probe(): JsonResponse
    {
        return response()->json(['status' => 'ok'], 200);
    }

    public function handle(
        Request $request,
        MidtransPaymentStatusUpdater $statusUpdater,
        ReservationConfirmationService $confirmation,
    ): JsonResponse
    {
        if (in_array(trim($request->getContent()), ['', '{}', '[]'], true) && $request->all() === []) {
            return response()->json(['status' => 'ok'], 200);
        }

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

        $result = $statusUpdater->update(
            $reservation,
            $payload['order_id'],
            $payload['transaction_status'],
            $payload['payment_type'] ?? null,
            $payload['fraud_status'] ?? null,
            $confirmation,
        );

        if ($result['status'] === 'processed') {
            Log::info('Midtrans notification applied to reservation.', [
                'reservation_id' => $reservation->id,
                'order_id' => $payload['order_id'],
                'transaction_status' => $payload['transaction_status'],
            ]);
        }

        return response()->json($result);
    }
}
