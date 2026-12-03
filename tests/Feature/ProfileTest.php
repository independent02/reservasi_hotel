<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_phone_repair_migration_adds_the_column_when_missing(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('phone');
        });

        $migration = require database_path('migrations/2026_12_03_000001_repair_missing_phone_column_on_users_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasColumn('users', 'phone'));
    }

    public function test_guest_cannot_open_or_update_a_profile(): void
    {
        $this->get(route('profile.edit'))
            ->assertRedirect(route('login'));

        $this->put(route('profile.update'), [
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
        ])->assertRedirect(route('login'));
    }

    public function test_authenticated_user_sees_profile_form_and_account_navigation(): void
    {
        $user = User::create([
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
            'password' => 'safe-password-123',
        ]);

        $this->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('Profil Saya')
            ->assertSee('action="'.route('profile.update').'"', false)
            ->assertSee('name="_method" value="put"', false)
            ->assertSee('name="name"', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="phone"', false)
            ->assertSee('maxlength="30"', false)
            ->assertSee('name="current_password"', false)
            ->assertSee('name="password_confirmation"', false)
            ->assertSee('data-profile-toggle', false)
            ->assertSee('data-profile-menu', false)
            ->assertSee('mobile-profile-card', false)
            ->assertSee('data-menu-close', false)
            ->assertSee(route('reservations.index'), false)
            ->assertSee('data-skeleton-layout="profile"', false);
    }

    public function test_profile_update_normalizes_email_and_updates_name_and_phone(): void
    {
        $user = User::create([
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
            'email_verified_at' => now(),
            'password' => 'safe-password-123',
        ]);

        $response = $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Ayu Pertiwi',
                'email' => '  AYU.PERTIWI@example.com ',
                'phone' => '+62 812-3456-7890',
            ]);

        $response
            ->assertRedirect(route('home'))
            ->assertSessionHas('status', 'Profil berhasil diperbarui.')
            ->assertSessionHas('alert_type', 'success');

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Profil berhasil diperbarui.')
            ->assertSee('data-alert-type="success"', false)
            ->assertSee('data-auto-dismiss="2200"', false);

        $this->assertSame('Ayu Pertiwi', $user->fresh()->name);
        $this->assertSame('ayu.pertiwi@example.com', $user->fresh()->email);
        $this->assertSame('+62 812-3456-7890', $user->fresh()->phone);
        $this->assertNull($user->fresh()->email_verified_at);
        $this->assertTrue(Hash::check('safe-password-123', $user->fresh()->password));
    }

    public function test_profile_update_rejects_an_email_owned_by_another_user(): void
    {
        $user = User::create([
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
            'password' => 'safe-password-123',
        ]);
        User::create([
            'name' => 'Pengguna Lain',
            'email' => 'other@example.com',
            'password' => 'other-safe-password',
        ]);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->put(route('profile.update'), [
                'name' => 'Ayu Putri',
                'email' => 'OTHER@example.com',
                'phone' => '',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('email');

        $this->assertSame('ayu@example.com', $user->fresh()->email);
    }

    public function test_profile_update_rejects_an_invalid_phone_number(): void
    {
        $user = User::create([
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
            'password' => 'safe-password-123',
        ]);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->put(route('profile.update'), [
                'name' => 'Nama baru',
                'email' => $user->email,
                'phone' => 'not-a-phone-number',
            ])
            ->assertRedirect(route('profile.edit'))
            ->assertSessionHasErrors('phone');

        $this->assertSame('Ayu Putri', $user->fresh()->name);
        $this->assertNull($user->fresh()->phone);
    }

    public function test_profile_password_change_requires_the_current_password_and_confirmation(): void
    {
        $user = User::create([
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
            'password' => 'safe-password-123',
        ]);

        $this->actingAs($user)
            ->from(route('profile.edit'))
            ->followingRedirects()
            ->put(route('profile.update'), [
                'name' => 'Ayu Putri',
                'email' => 'ayu@example.com',
                'phone' => '',
                'current_password' => 'incorrect-password',
                'password' => 'new-safe-password-123',
                'password_confirmation' => 'new-safe-password-123',
            ])
            ->assertOk()
            ->assertSee('Profil gagal diperbarui')
            ->assertSee('data-alert-type="error"', false)
            ->assertSee('Kata sandi saat ini tidak sesuai.');

        $this->assertTrue(Hash::check('safe-password-123', $user->fresh()->password));

        $this->actingAs($user)
            ->put(route('profile.update'), [
                'name' => 'Ayu Putri',
                'email' => 'ayu@example.com',
                'phone' => '',
                'current_password' => 'safe-password-123',
                'password' => 'new-safe-password-123',
                'password_confirmation' => 'new-safe-password-123',
            ])
            ->assertRedirect(route('home'))
            ->assertSessionHas('status', 'Profil berhasil diperbarui.')
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check('new-safe-password-123', $user->fresh()->password));

        $this->get(route('home'))
            ->assertOk()
            ->assertSee('Profil berhasil diperbarui.')
            ->assertSee('data-alert-type="success"', false);
    }

    public function test_profile_page_uses_english_translations(): void
    {
        $user = User::create([
            'name' => 'Ayu Putri',
            'email' => 'ayu@example.com',
            'password' => 'safe-password-123',
        ]);

        $this->withSession(['locale' => 'en'])
            ->actingAs($user)
            ->get(route('profile.edit'))
            ->assertOk()
            ->assertSee('My profile')
            ->assertSee('Phone or WhatsApp number')
            ->assertSee('Save changes');
    }
}
