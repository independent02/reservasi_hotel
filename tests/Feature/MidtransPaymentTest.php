<?php

namespace Tests\Feature;

use App\Contracts\MidtransGateway;
use App\Models\Hotel;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Hotel $hotel;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('supabase');
        $this->seed();
        $this->user = User::create([
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
            'password' => 'safe-password-123',
        ]);
        $this->hotel = Hotel::where('slug', 'aksara-ubud-resort-spa')->firstOrFail();

        config([
            'services.midtrans.server_key' => 'test-server-key',
            'services.midtrans.client_key' => 'test-client-key',
            'services.midtrans.is_production' => false,
            'services.midtrans.is_sanitized' => true,
            'services.midtrans.is_3ds' => true,
            'services.midtrans.snap_js_url' => 'https://app.sandbox.midtrans.com/snap/snap.js',
        ]);
    }

    public function test_midtrans_config_exposes_sandbox_snap_url(): void
    {
        $this->assertSame('test-server-key', config('services.midtrans.server_key'));
        $this->assertSame('test-client-key', config('services.midtrans.client_key'));
        $this->assertSame('https://app.sandbox.midtrans.com/snap/snap.js', config('services.midtrans.snap_js_url'));
        $this->assertSame(3, config('services.midtrans.connect_timeout'));
        $this->assertSame(8, config('services.midtrans.timeout'));
    }

    public function test_owner_can_create_snap_token_and_reuse_it(): void
    {
        $reservation = $this->makeMidtransReservation(['snap_token' => null]);
        $captured = null;
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldReceive('createSnapTransaction')
            ->once()
            ->andReturnUsing(function (array $params) use (&$captured): object {
                $captured = $params;

                return (object) ['token' => 'snap-token-abc'];
            });
        $this->app->instance(MidtransGateway::class, $gateway);

        $response = $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertOk()
            ->assertJsonPath('token', 'snap-token-abc')
            ->assertJsonPath('client_key', 'test-client-key')
            ->assertJsonPath('snap_js_url', 'https://app.sandbox.midtrans.com/snap/snap.js')
            ->assertJsonMissing(['server_key' => 'test-server-key']);

        $orderId = $response->json('order_id');
        $this->assertStringStartsWith('STV-'.$reservation->id.'-', $orderId);
        $this->assertSame($orderId, $captured['transaction_details']['order_id']);
        $this->assertSame(route('midtrans.finish', [], true), $captured['callbacks']['finish']);

        $reservation->refresh();
        $this->assertSame('snap-token-abc', $reservation->snap_token);
        $this->assertSame($orderId, $reservation->midtrans_order_id);
        $this->assertSame('midtrans', $reservation->payment_gateway);
        $this->assertSame('pending', $reservation->transaction_status);

        $this->assertSame(100000, $captured['transaction_details']['gross_amount']);
        $this->assertSame(1, $captured['item_details'][0]['quantity']);
        $this->assertSame(100000, $captured['item_details'][0]['price']);
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2} \+0700$/',
            $captured['expiry']['start_time'],
        );
        $this->assertSame('minute', $captured['expiry']['unit']);
        $this->assertGreaterThanOrEqual(5, $captured['expiry']['duration']);
        $this->assertSame('ayu@example.com', $captured['customer_details']['email']);
        $this->assertArrayNotHasKey('enabled_payments', $captured);

        $this->postJson(route('reservations.payment.token', $reservation))
            ->assertOk()
            ->assertJsonPath('token', 'snap-token-abc');
    }

    public function test_midtrans_finish_redirects_to_the_matching_reservation(): void
    {
        $reservation = $this->makeMidtransReservation();

        $this->actingAs($this->user)
            ->get(route('midtrans.finish', [
                'order_id' => $reservation->midtrans_order_id,
                'status_code' => '200',
            ]))
            ->assertRedirect(route('reservations.show', [
                'reservation' => $reservation,
                'order_id' => $reservation->midtrans_order_id,
            ]));
    }

    public function test_midtrans_finish_does_not_expose_another_users_reservation(): void
    {
        $otherUser = User::create([
            'name' => 'Other Guest',
            'email' => 'other@example.com',
            'password' => 'safe-password-123',
        ]);
        $reservation = $this->makeMidtransReservation(['user_id' => $otherUser->id]);

        $this->actingAs($this->user)
            ->get(route('midtrans.finish', ['order_id' => $reservation->midtrans_order_id]))
            ->assertRedirect(route('reservations.index'))
            ->assertSessionHas('warning', 'Pesanan tidak ditemukan.');
    }

    public function test_gateway_failure_statuses_keep_reservations_retryable_until_the_deadline(): void
    {
        foreach (['cancel', 'expire', 'deny', 'failure'] as $transactionStatus) {
            $reservation = $this->makeMidtransReservation();

            $this->postJson(route('midtrans.notification'), $this->notificationPayload(
                $reservation,
                ['transaction_status' => $transactionStatus],
            ))
                ->assertOk()
                ->assertJsonPath('status', 'processed');

            $reservation->refresh();
            $this->assertSame('pending', $reservation->status);
            $this->assertSame('pending', $reservation->payment_status);
            $this->assertSame($transactionStatus, $reservation->transaction_status);
            $this->assertTrue($reservation->hasFailedMidtransPayment());
            $this->assertNull($reservation->payment_type);

            $this->postJson(route('midtrans.notification'), $this->notificationPayload(
                $reservation,
                ['transaction_status' => 'pending'],
            ))
                ->assertOk()
                ->assertJsonPath('status', 'duplicate');
            $this->assertSame($transactionStatus, $reservation->fresh()->transaction_status);
        }
    }

    public function test_failed_snap_transactions_receive_a_fresh_order_and_token_when_retried(): void
    {
        $failedStatuses = [
            'cancel' => 'cancelled',
            'expire' => 'expired',
            'deny' => 'cancelled',
            'failure' => 'cancelled',
        ];
        $createdOrderIds = [];
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldReceive('createSnapTransaction')
            ->times(count($failedStatuses))
            ->andReturnUsing(function (array $params) use (&$createdOrderIds): object {
                $createdOrderIds[] = $params['transaction_details']['order_id'];

                return (object) ['token' => 'fresh-snap-token'];
            });
        $this->app->instance(MidtransGateway::class, $gateway);

        foreach ($failedStatuses as $transactionStatus => $reservationStatus) {
            $reservation = $this->makeMidtransReservation([
                'status' => $reservationStatus,
                'payment_status' => 'cancelled',
                'transaction_status' => $transactionStatus,
                'payment_type' => 'bank_transfer',
                'snap_token' => 'stale-snap-token',
                'midtrans_order_id' => 'STV-FAILED-'.$transactionStatus,
            ]);

            $this->actingAs($this->user)
                ->postJson(route('reservations.payment.token', $reservation))
                ->assertOk()
                ->assertJsonPath('token', 'fresh-snap-token')
                ->assertJsonMissing(['order_id' => 'STV-FAILED-'.$transactionStatus]);

            $reservation->refresh();
            $this->assertSame('pending', $reservation->status);
            $this->assertSame('pending', $reservation->payment_status);
            $this->assertSame('pending', $reservation->transaction_status);
            $this->assertSame('fresh-snap-token', $reservation->snap_token);
            $this->assertNotSame('STV-FAILED-'.$transactionStatus, $reservation->midtrans_order_id);
            $this->assertNull($reservation->payment_type);
        }

        $this->assertCount(count($failedStatuses), array_unique($createdOrderIds));
    }

    public function test_user_cancelled_reservation_cannot_be_reopened_for_snap_retry(): void
    {
        $reservation = $this->makeMidtransReservation([
            'status' => 'cancelled',
            'payment_status' => 'cancelled',
            'transaction_status' => 'cancel',
            'cancelled_at' => now(),
        ]);
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldNotReceive('createSnapTransaction');
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertStatus(422);
    }

    public function test_failed_snap_transaction_cannot_be_retried_after_the_reservation_deadline(): void
    {
        $reservation = $this->makeMidtransReservation([
            'status' => 'cancelled',
            'payment_status' => 'cancelled',
            'transaction_status' => 'cancel',
            'expires_at' => now()->subMinute(),
        ]);
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldNotReceive('createSnapTransaction');
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertStatus(422);

        $this->assertSame('cancelled', $reservation->fresh()->status);
        $this->assertSame('cancelled', $reservation->fresh()->payment_status);
    }

    public function test_snap_expiry_keeps_a_minimum_payment_window_for_near_expiry_reservations(): void
    {
        $reservation = $this->makeMidtransReservation([
            'snap_token' => null,
            'expires_at' => now()->addMinutes(2),
        ]);
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldReceive('createSnapTransaction')
            ->once()
            ->andReturnUsing(function (array $params): object {
                $this->assertSame(5, $params['expiry']['duration']);
                $this->assertStringEndsWith('+0700', $params['expiry']['start_time']);

                return (object) ['token' => 'snap-token-minimum-window'];
            });
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertOk()
            ->assertJsonPath('token', 'snap-token-minimum-window');

        $this->assertTrue($reservation->fresh()->expires_at->isFuture());
        $this->assertGreaterThanOrEqual(
            now()->addMinutes(4)->timestamp,
            $reservation->fresh()->expires_at->timestamp,
        );
    }

    public function test_midtrans_checkout_renders_snap_popup_and_status_controls_in_both_locales(): void
    {
        $reservation = $this->makeMidtransReservation();

        $this->actingAs($this->user)
            ->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('data-snap-js-url="https://app.sandbox.midtrans.com/snap/snap.js"', false)
            ->assertSee('data-order-id="'.$reservation->midtrans_order_id.'"', false)
            ->assertDontSee('<script id="midtrans-snap-js"', false)
            ->assertSee('data-skeleton-layout="detail"', false)
            ->assertSee('data-client-key="test-client-key"', false)
            ->assertSee('Lanjutkan Pembayaran')
            ->assertSee('data-message-confirming=', false)
            ->assertSee('data-snap-feedback', false)
            ->assertSee('data-alert-type="info"', false)
            ->assertSee('data-snap-feedback-message', false)
            ->assertSee('data-dismiss-alert', false)
            ->assertSee('Cek status pesanan');

        app()->setLocale('en');
        $this->get(route('reservations.show', $reservation))
            ->assertOk()
            ->assertSee('Continue payment')
            ->assertSee('Check booking status');
    }

    public function test_midtrans_status_endpoint_fetches_and_applies_latest_gateway_status(): void
    {
        $reservation = $this->makeMidtransReservation(['snap_token' => null]);
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldReceive('getTransactionStatus')
            ->once()
            ->with($reservation->midtrans_order_id)
            ->andReturn((object) [
                'order_id' => $reservation->midtrans_order_id,
                'gross_amount' => '100000.00',
                'transaction_status' => 'settlement',
                'payment_type' => 'bank_transfer',
                'fraud_status' => 'accept',
            ]);
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.status', $reservation))
            ->assertOk()
            ->assertJsonPath('payment_status', 'paid')
            ->assertJsonPath('reservation_status', 'confirmed')
            ->assertJsonPath('transaction_status', 'settlement')
            ->assertJsonPath('payment_type', 'bank_transfer');

        $this->assertNotNull($reservation->fresh()->paid_at);
        $this->assertNotEmpty($reservation->fresh()->voucher_code);
    }

    public function test_midtrans_status_endpoint_returns_a_retryable_response_for_gateway_errors(): void
    {
        $reservation = $this->makeMidtransReservation();
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldReceive('getTransactionStatus')
            ->once()
            ->with($reservation->midtrans_order_id)
            ->andThrow(new \RuntimeException('Temporary Midtrans network error.'));
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.status', $reservation))
            ->assertStatus(502)
            ->assertJsonPath('message', 'Status pembayaran tidak dapat diperiksa. Coba lagi nanti.');
    }

    public function test_paid_webhook_status_is_available_without_another_gateway_request(): void
    {
        $reservation = $this->makeMidtransReservation();
        $this->postJson(route('midtrans.notification'), $this->notificationPayload($reservation, [
            'transaction_status' => 'settlement',
            'payment_type' => 'gopay',
        ]))->assertOk()->assertJsonPath('status', 'processed');

        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldNotReceive('getTransactionStatus');
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.status', $reservation))
            ->assertOk()
            ->assertJsonPath('payment_status', 'paid')
            ->assertJsonPath('reservation_status', 'confirmed')
            ->assertJsonPath('transaction_status', 'settlement')
            ->assertJsonPath('payment_type', 'gopay');
    }

    public function test_midtrans_status_endpoint_is_owner_only(): void
    {
        $reservation = $this->makeMidtransReservation();
        $other = User::create([
            'name' => 'Pengguna lain',
            'email' => 'other@example.com',
            'password' => 'safe-password-123',
        ]);
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldNotReceive('getTransactionStatus');
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($other)
            ->postJson(route('reservations.payment.status', $reservation))
            ->assertForbidden();
    }

    public function test_empty_webhook_and_endpoint_probe_return_json_ok(): void
    {
        $this->getJson('/api/midtrans/notification')
            ->assertOk()
            ->assertJsonPath('status', 'ok');
        $this->call('HEAD', '/api/midtrans/notification')->assertOk();
        $this->call('POST', '/api/midtrans/notification')->assertOk()
            ->assertJsonPath('status', 'ok');
        $this->postJson('/api/midtrans/notification', [])
            ->assertOk()
            ->assertJsonPath('status', 'ok');
    }

    public function test_token_failure_in_debug_mode_returns_diagnostic_detail(): void
    {
        config(['app.debug' => true]);
        $reservation = $this->makeMidtransReservation(['snap_token' => null]);
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldReceive('createSnapTransaction')
            ->once()
            ->andThrow(new \RuntimeException('Midtrans credential rejected.'));
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertStatus(502)
            ->assertJsonPath('detail', 'Midtrans credential rejected.');
    }

    public function test_token_endpoint_is_owner_only_and_rejects_legacy_manual_reservations(): void
    {
        $reservation = $this->makeMidtransReservation();
        $other = User::create([
            'name' => 'Pengguna lain',
            'email' => 'other@example.com',
            'password' => 'safe-password-123',
        ]);
        $this->actingAs($other)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertForbidden();

        $legacy = $this->makeReservation(['payment_gateway' => 'manual']);
        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $legacy))
            ->assertUnprocessable();
    }

    public function test_expired_midtrans_reservation_is_marked_expired_before_token_creation(): void
    {
        $reservation = $this->makeMidtransReservation(['expires_at' => now()->subMinute()]);
        $gateway = Mockery::mock(MidtransGateway::class);
        $gateway->shouldNotReceive('createSnapTransaction');
        $this->app->instance(MidtransGateway::class, $gateway);

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertUnprocessable();

        $reservation->refresh();
        $this->assertSame('expired', $reservation->status);
        $this->assertSame('cancelled', $reservation->payment_status);
        $this->assertSame('expire', $reservation->transaction_status);
    }

    public function test_token_endpoint_fails_safely_when_keys_are_missing(): void
    {
        config(['services.midtrans.server_key' => null]);
        $reservation = $this->makeMidtransReservation();

        $this->actingAs($this->user)
            ->postJson(route('reservations.payment.token', $reservation))
            ->assertStatus(500)
            ->assertJsonPath('message', 'Pembayaran Midtrans belum dikonfigurasi.');
    }

    public function test_valid_settlement_notification_confirms_reservation_and_is_idempotent(): void
    {
        $reservation = $this->makeMidtransReservation();
        $payload = $this->notificationPayload($reservation, [
            'transaction_status' => 'settlement',
            'payment_type' => 'bank_transfer',
        ]);

        $this->postJson(route('midtrans.notification'), $payload)
            ->assertOk()
            ->assertJsonPath('status', 'processed');

        $reservation->refresh();
        $this->assertSame('confirmed', $reservation->status);
        $this->assertSame('paid', $reservation->payment_status);
        $this->assertNotNull($reservation->paid_at);
        $this->assertNotEmpty($reservation->voucher_code);
        $this->assertNull($reservation->expires_at);
        $this->assertSame('bank_transfer', $reservation->payment_type);
        $this->assertSame('settlement', $reservation->transaction_status);

        $this->postJson(route('midtrans.notification'), $payload)
            ->assertOk()
            ->assertJsonPath('status', 'duplicate');
        $this->assertSame(1, Reservation::count());
    }

    public function test_late_pending_notification_cannot_downgrade_paid_reservation(): void
    {
        $reservation = $this->makeMidtransReservation();

        $this->postJson(route('midtrans.notification'), $this->notificationPayload($reservation, [
            'transaction_status' => 'settlement',
            'payment_type' => 'gopay',
        ]))->assertOk()->assertJsonPath('status', 'processed');

        $this->postJson(route('midtrans.notification'), $this->notificationPayload($reservation, [
            'transaction_status' => 'pending',
            'payment_type' => 'gopay',
        ]))->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame('paid', $reservation->fresh()->payment_status);
    }

    public function test_webhook_rejects_invalid_signature_amount_and_unknown_order(): void
    {
        $reservation = $this->makeMidtransReservation();

        $invalidSignature = $this->notificationPayload($reservation);
        $invalidSignature['signature_key'] = str_repeat('0', 128);
        $this->postJson(route('midtrans.notification'), $invalidSignature)
            ->assertStatus(400)
            ->assertJsonPath('message', 'Tanda tangan notifikasi tidak valid.');

        $wrongAmount = $this->notificationPayload($reservation, ['gross_amount' => '999999']);
        $this->postJson(route('midtrans.notification'), $wrongAmount)
            ->assertStatus(400)
            ->assertJsonPath('message', 'Nominal pembayaran tidak sesuai.');

        $unknownOrder = $this->notificationPayload($reservation, [
            'order_id' => 'STV-999999-260101000000-ABCDEF12',
        ]);
        $this->postJson(route('midtrans.notification'), $unknownOrder)
            ->assertStatus(404)
            ->assertJsonPath('message', 'Pesanan tidak ditemukan.');

        $this->assertSame('pending', $reservation->fresh()->payment_status);
    }

    public function test_webhook_fails_safely_without_server_key(): void
    {
        $reservation = $this->makeMidtransReservation();
        $payload = $this->notificationPayload($reservation);
        config(['services.midtrans.server_key' => '']);

        $this->postJson(route('midtrans.notification'), $payload)
            ->assertStatus(500)
            ->assertJsonPath('message', 'Notifikasi Midtrans belum dikonfigurasi.');
    }

    public function test_user_cancellation_is_terminal_for_late_midtrans_settlement(): void
    {
        $reservation = $this->makeMidtransReservation();

        $this->actingAs($this->user)
            ->delete(route('bookings.cancel', $reservation), [
                'reason' => 'Rencana perjalanan berubah',
                'ack' => 'yes',
            ])
            ->assertRedirect(route('reservations.index', ['tab' => 'cancelled']));

        $reservation->refresh();
        $this->assertSame('cancelled', $reservation->status);
        $this->assertSame('cancel', $reservation->transaction_status);
        $this->assertNotNull($reservation->cancelled_at);

        $this->postJson(route('midtrans.notification'), $this->notificationPayload($reservation, [
            'transaction_status' => 'settlement',
        ]))->assertOk()->assertJsonPath('status', 'duplicate');

        $this->assertSame('cancelled', $reservation->fresh()->payment_status);
    }

    public function test_midtrans_reservation_rejects_manual_proof_and_admin_approval(): void
    {
        $reservation = $this->makeMidtransReservation();

        $this->actingAs($this->user)
            ->from(route('reservations.show', $reservation))
            ->post(route('reservations.payment.proof', $reservation), [
                'payment_method' => 'bca_va',
                'manual_verification_consent' => '1',
                'account_name' => 'Ayu Putri',
                'bank_name' => 'BCA',
                'payment_proof' => $this->fakePngProof(),
            ])
            ->assertSessionHasErrors('payment_proof');
        $this->assertNull($reservation->fresh()->payment_proof);

        $reservation->forceFill([
            'payment_status' => 'waiting_confirmation',
            'payment_proof' => 'proofs/midtrans.jpg',
        ])->save();
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'safe-password-123',
            'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->patch(route('admin.payment-reviews.review', $reservation), ['decision' => 'approve'])
            ->assertSessionHasErrors('decision');
        $this->assertSame('waiting_confirmation', $reservation->fresh()->payment_status);
    }

    public function test_admin_can_filter_midtrans_pending_reservations(): void
    {
        $midtrans = $this->makeMidtransReservation(['guest_name' => 'Tamu Midtrans']);
        $legacy = $this->makeReservation(['guest_name' => 'Tamu Manual']);
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'safe-password-123',
            'role' => 'admin',
        ]);

        $this->actingAs($admin)
            ->get(route('admin.payment-reviews.index', ['status' => 'pending']))
            ->assertOk()
            ->assertSee('Tamu Midtrans')
            ->assertDontSee('Tamu Manual')
            ->assertSee('Midtrans', false);

        $this->assertSame('pending', $midtrans->fresh()->payment_status);
        $this->assertSame('manual', $legacy->fresh()->payment_gateway);
    }

    public function test_admin_payment_table_shows_delete_action_for_every_booking_and_disables_active_midtrans(): void
    {
        $manual = $this->makeReservation(['guest_name' => 'Tamu Manual']);
        $midtrans = $this->makeMidtransReservation([
            'guest_name' => 'Tamu Midtrans',
            'transaction_status' => 'pending',
        ]);
        $admin = User::create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'safe-password-123',
            'role' => 'admin',
        ]);

        $html = $this->actingAs($admin)
            ->get(route('admin.payment-reviews.index'))
            ->assertOk()
            ->assertSee(route('admin.payment-reviews.destroy', $manual), false)
            ->assertSee('data-delete-booking', false)
            ->assertSee('title="Pesanan Midtrans hanya dapat dihapus setelah pembayaran gagal atau dibatalkan."', false)
            ->assertSee('>Hapus</button>', false)
            ->getContent();

        $this->assertSame(2, substr_count($html, 'class="payments-action payments-action-delete"'));

        app()->setLocale('en');
        $this->get(route('admin.payment-reviews.index'))
            ->assertOk()
            ->assertSee('Midtrans bookings can only be deleted after the payment fails or is cancelled.');

        $this->delete(route('admin.payment-reviews.destroy', $midtrans))
            ->assertSessionHasErrors('decision');
        $this->assertDatabaseHas('reservations', ['id' => $midtrans->id]);
    }

    private function makeReservation(array $attributes = []): Reservation
    {
        $room = $this->hotel->rooms()->firstOrFail();

        return Reservation::create(array_merge([
            'hotel_id' => $this->hotel->id,
            'room_id' => $room->id,
            'user_id' => $this->user->id,
            'guest_name' => $this->user->name,
            'guest_email' => $this->user->email,
            'guest_phone' => '081234567890',
            'check_in' => now()->addDays(2)->toDateString(),
            'check_out' => now()->addDays(4)->toDateString(),
            'guest_count' => 2,
            'room_count' => 1,
            'room_numbers' => [1],
            'total_price' => 100000,
            'status' => 'pending',
            'payment_status' => 'pending',
            'expires_at' => now()->addDay(),
            'payment_gateway' => 'manual',
        ], $attributes));
    }

    private function makeMidtransReservation(array $attributes = []): Reservation
    {
        $reservation = $this->makeReservation(array_merge([
            'payment_gateway' => 'midtrans',
            'snap_token' => 'snap-token-initial',
        ], $attributes));

        if (blank($reservation->midtrans_order_id)) {
            $reservation->update([
                'midtrans_order_id' => sprintf('STV-%d-260101000000-ABCDEF12', $reservation->id),
                'transaction_status' => $reservation->transaction_status ?? 'pending',
            ]);
        }

        return $reservation->refresh();
    }

    private function notificationPayload(Reservation $reservation, array $overrides = []): array
    {
        $payload = array_merge([
            'order_id' => $reservation->midtrans_order_id,
            'status_code' => '200',
            'gross_amount' => (string) (int) round((float) $reservation->total_price),
            'transaction_status' => 'settlement',
            'payment_type' => 'bank_transfer',
            'fraud_status' => 'accept',
        ], $overrides);

        $payload['signature_key'] = hash(
            'sha512',
            $payload['order_id'].$payload['status_code'].$payload['gross_amount'].config('services.midtrans.server_key'),
        );

        return $payload;
    }

    private function fakePngProof(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'transfer.png',
            base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j/l8AAAAASUVORK5CYII='),
        );
    }
}
