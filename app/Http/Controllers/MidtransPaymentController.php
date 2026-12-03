<?php

namespace App\Http\Controllers;

use App\Contracts\MidtransGateway;
use App\Models\Reservation;
use App\Services\MidtransPaymentStatusUpdater;
use App\Services\ReservationConfirmationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class MidtransPaymentController
{
    private const MINIMUM_TRANSACTION_EXPIRY_MINUTES = 5;

    private const DEFAULT_TRANSACTION_EXPIRY_MINUTES = 30;

    public function finish(Request $request): RedirectResponse
    {
        $orderId = $request->query('order_id');
        if (! is_string($orderId) || $orderId === '') {
            return redirect()->route('reservations.index')
                ->with('warning', __('Pesanan tidak ditemukan.'));
        }

        $reservation = $request->user()->reservations()
            ->where('midtrans_order_id', $orderId)
            ->first();

        if (! $reservation) {
            return redirect()->route('reservations.index')
                ->with('warning', __('Pesanan tidak ditemukan.'));
        }

        return redirect()->route('reservations.show', [
            'reservation' => $reservation,
            'order_id' => $orderId,
        ]);
    }

    public function token(Request $request, Reservation $reservation, MidtransGateway $gateway): JsonResponse
    {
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

        return DB::transaction(function () use ($request, $reservation, $gateway): JsonResponse {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            $this->authorizeOwner($request, $locked);

            if (! $locked->isMidtrans()) {
                abort(422, __('Pembayaran Midtrans tidak tersedia untuk reservasi ini.'));
            }

            if ($locked->expires_at?->isPast()) {
                abort(422, __('Batas waktu pembayaran telah berakhir. Silakan buat reservasi baru.'));
            }

            $retryableFailure = $locked->hasFailedMidtransPayment()
                && $locked->cancelled_at === null
                && $locked->status !== 'confirmed'
                && $locked->payment_status !== 'paid';
            if ($retryableFailure) {
                $locked->update([
                    'status' => 'pending',
                    'payment_status' => 'pending',
                ]);
            }

            if ($locked->status !== 'pending' || $locked->payment_status !== 'pending') {
                abort(422, __('Reservasi ini tidak lagi menunggu pembayaran.'));
            }

            if (filled($locked->snap_token)
                && filled($locked->midtrans_order_id)
                && ! $locked->hasFailedMidtransPayment()) {
                return $this->tokenResponse($locked);
            }

            $params = $this->buildParams($locked);
            $orderId = $params['transaction_details']['order_id'];

            try {
                $response = $gateway->createSnapTransaction($params);
            } catch (Throwable $exception) {
                Log::error('Midtrans Snap token creation failed.', [
                    'reservation_id' => $locked->id,
                    'order_id' => $orderId,
                    'error' => $exception->getMessage(),
                ]);

                return $this->gatewayError($exception->getMessage());
            }

            $token = $response->token ?? null;
            if (! is_string($token) || $token === '') {
                $detail = 'Midtrans did not return a Snap token.';
                Log::error('Midtrans Snap response did not include a token.', [
                    'reservation_id' => $locked->id,
                    'order_id' => $orderId,
                    'error' => $detail,
                ]);

                return $this->gatewayError($detail);
            }

            $locked->update([
                'payment_gateway' => 'midtrans',
                'snap_token' => $token,
                'snap_payment_channel' => null,
                'midtrans_order_id' => $orderId,
                'transaction_status' => 'pending',
                'payment_type' => null,
            ]);

            return $this->tokenResponse($locked);
        });
    }

    public function status(
        Request $request,
        Reservation $reservation,
        MidtransGateway $gateway,
        MidtransPaymentStatusUpdater $statusUpdater,
        ReservationConfirmationService $confirmation,
    ): JsonResponse {
        $this->authorizeOwner($request, $reservation);

        if (! $reservation->isMidtrans() || blank($reservation->midtrans_order_id)) {
            abort(422, __('Pembayaran Midtrans tidak tersedia untuk reservasi ini.'));
        }

        if ($reservation->payment_status === 'paid' || $reservation->status === 'confirmed') {
            return response()->json([
                'status' => 'confirmed',
                'payment_status' => $reservation->payment_status,
                'reservation_status' => $reservation->status,
                'transaction_status' => $reservation->transaction_status,
                'payment_type' => $reservation->payment_type,
            ]);
        }

        if (blank(config('services.midtrans.server_key'))) {
            Log::error('Midtrans server key is not configured for status sync.', [
                'reservation_id' => $reservation->id,
            ]);

            return response()->json([
                'message' => __('Status pembayaran tidak dapat diperiksa. Coba lagi nanti.'),
            ], 500);
        }

        try {
            $status = $gateway->getTransactionStatus($reservation->midtrans_order_id);
        } catch (Throwable $exception) {
            Log::error('Midtrans transaction status check failed.', [
                'reservation_id' => $reservation->id,
                'order_id' => $reservation->midtrans_order_id,
                'error' => $exception->getMessage(),
            ]);

            return $this->gatewayError(
                $exception->getMessage(),
                __('Status pembayaran tidak dapat diperiksa. Coba lagi nanti.'),
            );
        }

        if (($status->order_id ?? null) !== $reservation->midtrans_order_id) {
            Log::warning('Midtrans status response order ID does not match reservation.', [
                'reservation_id' => $reservation->id,
                'order_id' => $reservation->midtrans_order_id,
            ]);

            return response()->json([
                'message' => __('Status transaksi tidak cocok dengan pesanan ini.'),
            ], 502);
        }

        if ((int) round((float) ($status->gross_amount ?? 0)) !== (int) round((float) $reservation->total_price)) {
            Log::warning('Midtrans status response amount does not match reservation.', [
                'reservation_id' => $reservation->id,
                'order_id' => $reservation->midtrans_order_id,
            ]);

            return response()->json([
                'message' => __('Nominal transaksi tidak cocok dengan pesanan ini.'),
            ], 502);
        }

        $result = $statusUpdater->update(
            $reservation,
            $reservation->midtrans_order_id,
            (string) ($status->transaction_status ?? ''),
            isset($status->payment_type) ? (string) $status->payment_type : null,
            isset($status->fraud_status) ? (string) $status->fraud_status : null,
            $confirmation,
        );

        $reservation->refresh();

        return response()->json([
            ...$result,
            'payment_status' => $reservation->payment_status,
            'reservation_status' => $reservation->status,
            'transaction_status' => $reservation->transaction_status,
            'payment_type' => $reservation->payment_type,
        ]);
    }

    private function buildParams(Reservation $reservation): array
    {
        $grossAmount = (int) round((float) $reservation->total_price);
        $startTime = now('Asia/Jakarta');
        $minutes = self::DEFAULT_TRANSACTION_EXPIRY_MINUTES;
        $reservationExpiry = $reservation->expires_at?->copy()->setTimezone('Asia/Jakarta');

        if ($reservationExpiry) {
            $remainingSeconds = $reservationExpiry->getTimestamp() - $startTime->getTimestamp();
            $minutes = max(
                self::MINIMUM_TRANSACTION_EXPIRY_MINUTES,
                (int) ceil(max(0, $remainingSeconds) / 60),
            );

            $gatewayExpiry = $startTime->copy()->addMinutes($minutes);
            if ($reservationExpiry->lessThan($gatewayExpiry)) {
                $reservation->update(['expires_at' => $gatewayExpiry]);
            }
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
            'callbacks' => [
                'finish' => route('midtrans.finish', [], true),
            ],
            'item_details' => [[
                'id' => 'reservation-'.$reservation->id,
                'name' => Str::limit('Reservasi '.$reservation->room->name, 40, ''),
                'price' => $grossAmount,
                'quantity' => 1,
            ]],
            'customer_details' => $customer,
            'expiry' => [
                'start_time' => $startTime->format('Y-m-d H:i:s O'),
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
            'expires_at' => $reservation->expires_at?->toIso8601String(),
            'expires_at_label' => $reservation->expires_at?->copy()->setTimezone('Asia/Jakarta')->format('d M Y, H:i'),
        ]);
    }

    private function gatewayError(string $detail, ?string $message = null): JsonResponse
    {
        return response()->json([
            'message' => $message ?? __('Pembayaran Midtrans gagal disiapkan. Silakan coba lagi.'),
            ...((bool) config('app.debug') ? ['detail' => $detail] : []),
        ], 502);
    }

    private function authorizeOwner(Request $request, Reservation $reservation): void
    {
        abort_unless((int) $reservation->user_id === (int) $request->user()->id, 403);
    }
}
