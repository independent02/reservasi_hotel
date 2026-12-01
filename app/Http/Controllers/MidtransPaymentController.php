<?php

namespace App\Http\Controllers;

use App\Contracts\MidtransGateway;
use App\Models\Reservation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MidtransPaymentController
{
    public function token(Request $request, Reservation $reservation, MidtransGateway $gateway): JsonResponse
    {
        $validated = $request->validate([
            'payment_channel' => ['sometimes', 'in:va,qris'],
        ]);
        $channel = $validated['payment_channel'] ?? 'va';

        $this->authorizeOwner($request, $reservation);

        if (! $reservation->isMidtrans()) {
            abort(422, __('Pembayaran Midtrans tidak tersedia untuk reservasi ini.'));
        }

        if (blank(config('services.midtrans.server_key')) || blank(config('services.midtrans.client_key'))) {
            Log::error('Midtrans payment keys are not configured.', ['reservation_id' => $reservation->id]);
            abort(500, __('Pembayaran Midtrans belum dikonfigurasi.'));
        }

        if ($reservation->status === 'pending'
            && $reservation->payment_status === 'pending'
            && $reservation->expires_at?->isPast()) {
            $reservation->update([
                'status' => 'expired',
                'payment_status' => 'cancelled',
                'transaction_status' => 'expire',
            ]);
        }

        return DB::transaction(function () use ($request, $reservation, $gateway, $channel): JsonResponse {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $this->authorizeOwner($request, $locked);

            if (! $locked->isMidtrans()) {
                abort(422, __('Pembayaran Midtrans tidak tersedia untuk reservasi ini.'));
            }

            if ($locked->status !== 'pending' || $locked->payment_status !== 'pending') {
                abort(422, __('Reservasi ini tidak lagi menunggu pembayaran.'));
            }

            if ($locked->expires_at?->isPast()) {
                abort(422, __('Batas waktu pembayaran telah berakhir. Silakan buat reservasi baru.'));
            }

            if (filled($locked->snap_token)
                && filled($locked->midtrans_order_id)
                && $locked->snap_payment_channel === $channel) {
                return $this->tokenResponse($locked);
            }

            $params = $this->buildParams($locked, $channel);
            $orderId = $params['transaction_details']['order_id'];

            try {
                $response = $gateway->createSnapTransaction($params);
            } catch (Throwable $exception) {
                Log::error('Midtrans Snap token creation failed.', [
                    'reservation_id' => $locked->id,
                    'order_id' => $orderId,
                    'error' => $exception->getMessage(),
                ]);
                abort(502, __('Pembayaran Midtrans gagal disiapkan. Silakan coba lagi.'));
            }

            $token = $response->token ?? null;
            if (! is_string($token) || $token === '') {
                Log::error('Midtrans Snap response did not include a token.', [
                    'reservation_id' => $locked->id,
                    'order_id' => $orderId,
                ]);
                abort(502, __('Pembayaran Midtrans gagal disiapkan. Silakan coba lagi.'));
            }

            $locked->update([
                'payment_gateway' => 'midtrans',
                'snap_token' => $token,
                'snap_payment_channel' => $channel,
                'midtrans_order_id' => $orderId,
                'transaction_status' => 'pending',
            ]);

            return $this->tokenResponse($locked);
        });
    }

    private function buildParams(Reservation $reservation, string $channel): array
    {
        $grossAmount = (int) round((float) $reservation->total_price);
        $minutes = 30;
        if ($reservation->expires_at) {
            $minutes = max(1, (int) ceil(now()->diffInMinutes($reservation->expires_at, false)));
        }
        $customer = [
            'first_name' => $reservation->guest_name,
            'email' => $reservation->guest_email,
        ];
        if (filled($reservation->guest_phone)) {
            $customer['phone'] = $reservation->guest_phone;
        }

        return [
            'transaction_details' => [
                'order_id' => $this->makeOrderId($reservation),
                'gross_amount' => $grossAmount,
            ],
            'item_details' => [[
                'id' => 'reservation-'.$reservation->id,
                'name' => Str::limit('Reservasi '.$reservation->room->name, 40, ''),
                'price' => $grossAmount,
                'quantity' => 1,
            ]],
            'customer_details' => $customer,
            'enabled_payments' => $channel === 'qris' ? ['other_qris'] : ['bank_transfer'],
            'expiry' => [
                'start_time' => now()->format('Y-m-d H:i:s'),
                'unit' => 'minute',
                'duration' => $minutes,
            ],
        ];
    }

    private function makeOrderId(Reservation $reservation): string
    {
        do {
            $orderId = sprintf(
                'STV-%d-%s-%s',
                $reservation->id,
                now()->format('ymdHis'),
                Str::upper(Str::random(8)),
            );
        } while (Reservation::query()->where('midtrans_order_id', $orderId)->exists());

        return $orderId;
    }

    private function tokenResponse(Reservation $reservation): JsonResponse
    {
        return response()->json([
            'token' => $reservation->snap_token,
            'order_id' => $reservation->midtrans_order_id,
            'client_key' => config('services.midtrans.client_key'),
            'snap_js_url' => config('services.midtrans.snap_js_url'),
            'payment_channel' => $reservation->snap_payment_channel,
        ]);
    }

    private function authorizeOwner(Request $request, Reservation $reservation): void
    {
        abort_unless((int) $reservation->user_id === (int) $request->user()->id, 403);
    }
}
