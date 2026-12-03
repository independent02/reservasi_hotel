@extends('layouts.auth')

@php
    $profileName = trim($user->name) ?: __('Pengguna');
    $profileInitials = collect(explode(' ', $profileName))
        ->filter()
        ->take(2)
        ->map(fn (string $part): string => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))
        ->implode('');
@endphp

@section('htmlClass', 'profile-layout-root')
@section('title', __('Profil Saya'))
@section('eyebrow', __('Akun Hotel HAR Official'))
@section('heading', __('Profil Saya'))
@section('intro', __('Kelola informasi akun dan data kontak Anda.'))
@section('mainClass', 'profile-main')
@section('cardClass', 'profile-card')
@section('bodyClass', 'profile-page')

@section('cardIntro')
    <div class="profile-overview">
        <span class="profile-avatar profile-overview-avatar" aria-hidden="true">{{ $profileInitials }}</span>
        <div>
            <strong>{{ $profileName }}</strong>
            <span>{{ $user->email }}</span>
        </div>
    </div>
@endsection

@section('form')
    <form class="profile-form" action="{{ route('profile.update') }}" method="post">
        @csrf
        @method('put')

        <div class="profile-form-grid">
            <div class="profile-field">
                <label for="profile-name">{{ __('Nama lengkap') }}</label>
                <input
                    id="profile-name"
                    name="name"
                    type="text"
                    value="{{ old('name', $user->name) }}"
                    maxlength="100"
                    autocomplete="name"
                    aria-invalid="{{ $errors->has('name') ? 'true' : 'false' }}"
                    @if ($errors->has('name')) aria-describedby="profile-name-error" @endif
                    required
                >
                @error('name')
                    <small class="profile-field-error" id="profile-name-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="profile-field">
                <label for="profile-email">{{ __('Alamat email') }}</label>
                <input
                    id="profile-email"
                    name="email"
                    type="email"
                    value="{{ old('email', $user->email) }}"
                    maxlength="255"
                    autocomplete="email"
                    aria-invalid="{{ $errors->has('email') ? 'true' : 'false' }}"
                    @if ($errors->has('email')) aria-describedby="profile-email-error" @endif
                    required
                >
                @error('email')
                    <small class="profile-field-error" id="profile-email-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="profile-field profile-field-full">
                <label for="profile-phone">{{ __('Nomor HP atau WhatsApp') }}</label>
                <input
                    id="profile-phone"
                    name="phone"
                    type="tel"
                    value="{{ old('phone', $user->phone) }}"
                    maxlength="30"
                    autocomplete="tel"
                    placeholder="{{ __('Contoh: +62 812 3456 7890') }}"
                    aria-invalid="{{ $errors->has('phone') ? 'true' : 'false' }}"
                    @if ($errors->has('phone')) aria-describedby="profile-phone-error" @endif
                >
                @error('phone')
                    <small class="profile-field-error" id="profile-phone-error">{{ $message }}</small>
                @enderror
            </div>
        </div>

        <section class="profile-password-section" aria-labelledby="profile-password-heading">
            <div class="profile-password-heading">
                <div>
                    <h2 id="profile-password-heading">{{ __('Keamanan akun') }}</h2>
                    <p>{{ __('Kosongkan semua kolom kata sandi jika tidak ingin menggantinya.') }}</p>
                </div>
            </div>

            <div class="profile-form-grid">
                <div class="profile-field profile-field-full">
                    <label for="current-password">{{ __('Kata sandi saat ini') }}</label>
                    <input
                        id="current-password"
                        name="current_password"
                        type="password"
                        autocomplete="current-password"
                        aria-invalid="{{ $errors->has('current_password') ? 'true' : 'false' }}"
                        @if ($errors->has('current_password')) aria-describedby="current-password-error" @endif
                    >
                    @error('current_password')
                        <small class="profile-field-error" id="current-password-error">{{ $message }}</small>
                    @enderror
                </div>

                <div class="profile-field">
                    <label for="new-password">{{ __('Kata sandi baru') }}</label>
                    <input
                        id="new-password"
                        name="password"
                        type="password"
                        minlength="8"
                        autocomplete="new-password"
                        aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                        @if ($errors->has('password')) aria-describedby="new-password-error" @endif
                    >
                    @error('password')
                        <small class="profile-field-error" id="new-password-error">{{ $message }}</small>
                    @enderror
                </div>

                <div class="profile-field">
                    <label for="password-confirmation">{{ __('Konfirmasi kata sandi baru') }}</label>
                    <input
                        id="password-confirmation"
                        name="password_confirmation"
                        type="password"
                        minlength="8"
                        autocomplete="new-password"
                    >
                </div>
            </div>
        </section>

        <button class="button primary profile-save-button" type="submit">
            <x-icon name="check" />
            {{ __('Simpan perubahan') }}
        </button>
    </form>
@endsection

@section('switch')
    <span><a href="{{ route('reservations.index') }}">{{ __('Lihat pesanan saya') }}</a></span>
@endsection
