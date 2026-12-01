<?php

namespace App\Http\Controllers;

use App\Models\Reservation;
use App\Services\ReservationConfirmationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ManualPaymentController
{
    public function uploadProof(Request $request, Reservation $reservation): \Illuminate\Http\RedirectResponse
    {
        $this->authorizeOwner($request, $reservation);

        if ($reservation->isMidtrans()) {
            throw ValidationException::withMessages([
                'payment_proof' => __('Metode pembayaran Midtrans dikonfirmasi otomatis dan tidak memerlukan bukti transfer.'),
            ]);
        }

        $methods = array_filter(
            config('payments.methods', []),
            static fn (array $method): bool => $method['enabled'],
        );
        $selectedMethod = $methods[$request->input('payment_method')] ?? null;
        $validated = $request->validate([
            'payment_method' => ['required', 'string', 'in:'.implode(',', array_keys($methods))],
            'manual_verification_consent' => ['required', 'accepted'],
            'bank_name' => ($selectedMethod['category'] ?? null) === 'qris'
                ? ['required', 'string', 'max:80']
                : ['nullable', 'string', 'max:80'],
            'account_name' => ['required', 'string', 'max:100'],
            'payment_proof' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('payments.proof_max_kilobytes', 5120)],
        ]);

        if ($reservation->status !== 'pending' || $reservation->payment_status !== 'pending') {
            throw ValidationException::withMessages([
                'payment_proof' => 'Bukti hanya dapat dikirim untuk reservasi yang menunggu pembayaran.',
            ]);
        }

        if (! $reservation->expires_at || $reservation->expires_at->isPast()) {
            $reservation->update(['status' => 'expired', 'payment_status' => 'cancelled']);
            throw ValidationException::withMessages([
                'payment_proof' => 'Batas waktu pembayaran telah berakhir. Silakan buat reservasi baru.',
            ]);
        }

        $method = $methods[$validated['payment_method']] ?? null;
        abort_unless($method, 422, 'Metode pembayaran tidak tersedia.');

        $disk = Storage::disk(config('payments.proof_disk', 'supabase'));
        $path = $disk->putFile('payment-proofs', $request->file('payment_proof'));
        if (! is_string($path)) {
            throw new \RuntimeException('Could not store the uploaded payment proof.');
        }

        try {
            DB::transaction(function () use ($reservation, $validated, $method, $path): void {
                $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
                if ($locked->status !== 'pending'
                    || $locked->payment_status !== 'pending'
                    || ! $locked->expires_at
                    || $locked->expires_at->isPast()) {
                    throw ValidationException::withMessages([
                        'payment_proof' => 'Reservasi tidak lagi dapat menerima bukti pembayaran.',
                    ]);
                }

                $locked->update([
                    'payment_status' => 'waiting_confirmation',
                    'payment_method' => $validated['payment_method'],
                    'payment_proof' => $path,
                    'destination_bank' => $method['label'],
                    'bank_name' => $method['category'] === 'qris'
                        ? $validated['bank_name']
                        : $method['label'],
                    'account_name' => $validated['account_name'] ?? null,
                    'payment_submitted_at' => now(),
                    'expires_at' => null,
                ]);
            });
        } catch (\Throwable $exception) {
            $disk->delete($path);
            throw $exception;
        }

        return redirect()->route('reservations.show', $reservation)
            ->with('status', 'Bukti transfer diterima. Pesanan menunggu verifikasi admin.')
            ->with('alert_type', 'info');
    }

    public function index(Request $request): View
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', 'in:all,waiting,pending,confirmed,cancelled'],
        ]);
        $search = trim($filters['q'] ?? '');
        $status = $filters['status'] ?? 'all';

        $query = Reservation::query()
            ->select([
                'id',
                'hotel_id',
                'room_id',
                'guest_name',
                'guest_email',
                'guest_phone',
                'identity_type',
                'identity_number',
                'special_request',
                'room_numbers',
                'check_in',
                'check_in_time',
                'check_out',
                'check_out_time',
                'total_price',
                'status',
                'payment_status',
                'payment_gateway',
                'transaction_status',
                'payment_type',
                'midtrans_order_id',
                'payment_method',
                'destination_bank',
                'account_name',
                'bank_name',
                'payment_proof',
                'payment_submitted_at',
                'created_at',
            ])
            ->with([
                'hotel:id,name',
                'room:id,hotel_id,name',
            ]);

        if ($search !== '') {
            $query->where(function (Builder $builder) use ($search): void {
                $orderNumber = ltrim($search, '#');
                if ($orderNumber !== '' && ctype_digit($orderNumber)) {
                    $builder->whereKey((int) $orderNumber);
                }

                $builder->orWhere('guest_name', 'like', '%'.$search.'%')
                    ->orWhere('guest_email', 'like', '%'.$search.'%')
                    ->orWhere('guest_phone', 'like', '%'.$search.'%')
                    ->orWhereHas('room', fn (Builder $room): Builder => $room->where('name', 'like', '%'.$search.'%'))
                    ->orWhereHas('hotel', fn (Builder $hotel): Builder => $hotel->where('name', 'like', '%'.$search.'%'));
            });
        }

        match ($status) {
            'waiting' => $query->where('payment_status', 'waiting_confirmation'),
            'pending' => $query->where('payment_gateway', 'midtrans')
                ->where('payment_status', 'pending')
                ->where('status', 'pending'),
            'confirmed' => $query->where(function (Builder $builder): void {
                $builder->where('status', 'confirmed')->orWhere('payment_status', 'paid');
            }),
            'cancelled' => $query->where(function (Builder $builder): void {
                $builder->whereIn('status', ['cancelled', 'expired', 'refunded'])
                    ->orWhere('payment_status', 'cancelled');
            }),
            default => null,
        };

        $reservations = $query
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate(6)
            ->withQueryString();
        $pendingCount = Reservation::query()->where('payment_status', 'waiting_confirmation')->count();
        $recentPending = Reservation::query()
            ->select(['id', 'room_id', 'guest_name', 'room_numbers', 'total_price', 'payment_submitted_at'])
            ->where('payment_status', 'waiting_confirmation')
            ->with(['room:id,name'])
            ->orderByDesc('payment_submitted_at')
            ->limit(3)
            ->get();

        return view('admin.payments.index', compact(
            'reservations',
            'pendingCount',
            'recentPending',
            'search',
            'status',
        ));
    }

    public function dashboard(): View
    {
        return view('admin.dashboard', [
            'pendingReviews' => Reservation::query()->where('payment_status', 'waiting_confirmation')->count(),
            'pendingMidtrans' => Reservation::query()
                ->where('payment_gateway', 'midtrans')
                ->where('status', 'pending')
                ->where('payment_status', 'pending')
                ->count(),
            'confirmedBookings' => Reservation::query()->where('status', 'confirmed')->count(),
            'customers' => \App\Models\User::query()->whereIn('role', ['customer', 'pemesan'])->count(),
        ]);
    }

    public function proof(Request $request, Reservation $reservation): StreamedResponse
    {
        $this->authorizeAdmin($request);
        abort_unless(filled($reservation->payment_proof), 404);

        $disk = Storage::disk(config('payments.proof_disk', 'supabase'));
        abort_unless($disk->exists($reservation->payment_proof), 404);

        return $disk->response($reservation->payment_proof, 'bukti-transfer-'.$reservation->id, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function review(
        Request $request,
        Reservation $reservation,
        ReservationConfirmationService $confirmation,
    ): \Illuminate\Http\RedirectResponse {
        $this->authorizeAdmin($request);
        $validated = $request->validate(['decision' => ['required', 'in:approve,cancel']]);

        DB::transaction(function () use ($reservation, $validated, $confirmation): void {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($locked->isMidtrans() || filled($locked->midtrans_order_id)) {
                throw ValidationException::withMessages([
                    'decision' => __('Pembayaran Midtrans diverifikasi otomatis oleh gateway dan tidak dapat disetujui manual.'),
                ]);
            }
            if ($locked->payment_status !== 'waiting_confirmation' || blank($locked->payment_proof)) {
                throw ValidationException::withMessages([
                    'decision' => 'Pesanan ini tidak sedang menunggu verifikasi pembayaran.',
                ]);
            }

            if ($validated['decision'] === 'cancel') {
                $locked->update([
                    'status' => 'cancelled',
                    'payment_status' => 'cancelled',
                ]);

                return;
            }

            $overlap = Reservation::query()
                ->where('room_id', $locked->room_id)
                ->where('id', '!=', $locked->id)
                ->whereIn('status', ['pending', 'confirmed'])
                ->whereDate('check_in', '<', $locked->check_out)
                ->whereDate('check_out', '>', $locked->check_in)
                ->where(function (Builder $query): void {
                    $query->where('status', 'confirmed')
                        ->orWhereNull('expires_at')
                        ->orWhere('expires_at', '>', now());
                })
                ->get(['room_numbers'])
                ->flatMap(fn (Reservation $item): array => $item->room_numbers ?? [])
                ->map(fn ($number): int => (int) $number)
                ->intersect(array_map('intval', $locked->room_numbers ?? []))
                ->isNotEmpty();

            if ($overlap) {
                throw ValidationException::withMessages([
                    'decision' => 'Kamar sudah dipesan pihak lain. Batalkan reservasi ini dan hubungi tamu terkait.',
                ]);
            }

            $confirmation->confirmPaid($locked);
        });

        return redirect()->route('admin.payment-reviews.index')
            ->with('status', $validated['decision'] === 'approve'
                ? 'Pembayaran disetujui dan reservasi dikonfirmasi.'
                : 'Reservasi dibatalkan.')
            ->with('alert_type', $validated['decision'] === 'approve' ? 'success' : 'error');
    }

    public function destroy(Request $request, Reservation $reservation): \Illuminate\Http\RedirectResponse
    {
        $this->authorizeAdmin($request);

        $proofPath = DB::transaction(function () use ($reservation): ?string {
            $locked = Reservation::query()->lockForUpdate()->findOrFail($reservation->id);
            if ($locked->isMidtrans()
                && ! $locked->hasFailedMidtransPayment()
                && $locked->payment_status !== 'cancelled') {
                throw ValidationException::withMessages([
                    'decision' => __('Pesanan Midtrans hanya dapat dihapus setelah pembayaran gagal atau dibatalkan.'),
                ]);
            }

            $paymentProof = $locked->payment_proof;
            $locked->delete();

            return $paymentProof;
        });

        if ($proofPath) {
            try {
                $disk = Storage::disk(config('payments.proof_disk', 'supabase'));

                if (! $disk->delete($proofPath)) {
                    Log::warning('Could not remove payment proof for deleted admin reservation.', [
                        'reservation_id' => $reservation->id,
                        'proof_path' => $proofPath,
                    ]);

                    return redirect()->route('admin.payment-reviews.index')
                        ->with('warning', 'Pesanan dihapus, tetapi file bukti pembayaran tidak berhasil dibersihkan.');
                }
            } catch (\Throwable $exception) {
                Log::error('Could not remove payment proof for deleted admin reservation.', [
                    'reservation_id' => $reservation->id,
                    'proof_path' => $proofPath,
                    'exception' => $exception,
                ]);

                return redirect()->route('admin.payment-reviews.index')
                    ->with('warning', 'Pesanan dihapus, tetapi file bukti pembayaran tidak berhasil dibersihkan.');
            }
        }

        return redirect()->route('admin.payment-reviews.index')
            ->with('status', 'Pesanan berhasil dihapus.');
    }

    private function authorizeOwner(Request $request, Reservation $reservation): void
    {
        abort_unless((int) $reservation->user_id === (int) $request->user()->id, 403);
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()?->role === 'admin', 403);
    }
}
