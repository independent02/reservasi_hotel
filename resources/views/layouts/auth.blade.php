<!doctype html>
<html lang="{{ app()->getLocale() }}" class="auth-layout-root @yield('htmlClass')">
<head>
    @include('partials.preferences-head')
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title') — @yield('brandName', 'Hotel HAR Official')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="auth-page @yield('bodyClass')">
    @php
        $isAccountPage = request()->routeIs('login', 'admin.login', 'register', 'password.request', 'account.password.edit', 'profile.edit');
        $isAdminPage = request()->routeIs('admin.dashboard', 'admin.payment-reviews.index');
    @endphp
    @unless (request()->routeIs('reservations.index', 'reservations.create', 'reservations.guest', 'reservations.show', 'rooms.show', 'hotels.reviews.show') || $isAccountPage || $isAdminPage)
        <x-preferences-controls variant="floating" />
    @endunless
    @if (request()->routeIs('reservations.index', 'profile.edit'))
        <x-navbar />
    @elseif (request()->routeIs('reservations.create', 'reservations.guest', 'reservations.show'))
        <header class="flow-topbar">
            <a class="logo" href="{{ route('home') }}" aria-label="@yield('brandName', 'Hotel HAR Official'), {{ __('Beranda') }}">
                <img class="brand-mark" src="{{ asset('assets/logo.png') }}" alt="">
                @yield('brandName', 'Hotel HAR Official')
            </a>
            <div class="flow-topbar-actions">
                @php
                    $backToOrdersLabel = app()->getLocale() === 'en'
                        ? 'Back to my orders'
                        : 'Kembali ke pesanan saya';
                @endphp
                <a
                    class="flow-topbar-action flow-topbar-icon-action"
                    href="{{ route('reservations.index') }}"
                    aria-label="{{ $backToOrdersLabel }}"
                    title="{{ $backToOrdersLabel }}"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M8 5H6a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-2" />
                        <rect x="8" y="3" width="12" height="14" rx="2" />
                        <path d="M11 7h6m-6 3h6m-6 3h3" />
                    </svg>
                </a>
                <x-preferences-controls variant="topbar" />
            </div>
        </header>
    @elseif (request()->routeIs('rooms.show'))
        <header class="flow-topbar room-detail-topbar">
            <a class="logo" href="{{ route('home') }}" aria-label="@yield('brandName', 'Hotel HAR Official'), {{ __('Beranda') }}">
                <img class="brand-mark" src="{{ asset('assets/logo.png') }}" alt="">
                @yield('brandName', 'Hotel HAR Official')
            </a>
            <div class="flow-topbar-actions">
                @php
                    $roomSelectionLabel = app()->getLocale() === 'en'
                        ? 'Back to room selection'
                        : 'Kembali ke pilihan kamar';
                @endphp
                <a
                    class="flow-topbar-action flow-topbar-icon-action"
                    href="{{ route('home') }}#koleksi"
                    aria-label="{{ $roomSelectionLabel }}"
                    title="{{ $roomSelectionLabel }}"
                >
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                        <path d="M19 12H5m7 7-7-7 7-7" />
                    </svg>
                </a>
                <x-preferences-controls variant="topbar" />
            </div>
        </header>
    @else
        @if (request()->routeIs('hotels.reviews.show'))
            <header class="hotel-reviews-topbar">
                <div class="hotel-reviews-topbar-inner">
                    <a class="logo" href="{{ route('home') }}" aria-label="@yield('brandName', 'Hotel HAR Official'), {{ __('Beranda') }}">
                        <img class="brand-mark" src="{{ asset('assets/logo.png') }}" alt="">
                        @yield('brandName', 'Hotel HAR Official')
                    </a>
                    <a class="hotel-reviews-nav-back" href="{{ $reviewBackUrl }}"><span>{{ __('Kembali') }}</span></a>
                    <x-preferences-controls variant="topbar" />
                </div>
            </header>
        @elseif ($isAccountPage || $isAdminPage)
            <header class="auth-account-topbar">
                <a class="logo" href="{{ $isAdminPage ? route('admin.dashboard') : route('home') }}" aria-label="@yield('brandName', 'Hotel HAR Official'), {{ $isAdminPage ? __('Dashboard Admin') : __('Beranda') }}">
                    <img class="brand-mark" src="{{ asset('assets/logo.png') }}" alt="">
                    @yield('brandName', 'Hotel HAR Official')
                </a>
                <x-preferences-controls variant="desktop" />
            </header>
        @else
            <a class="auth-brand logo" href="{{ route('home') }}" aria-label="@yield('brandName', 'Hotel HAR Official'), {{ __('Beranda') }}">
                <img class="brand-mark" src="{{ asset('assets/logo.png') }}" alt="">
                @yield('brandName', 'Hotel HAR Official')
            </a>
        @endif
    @endif

    <main class="auth-main @yield('mainClass')" data-page-content>
        <section class="auth-card card @yield('cardClass')">
            @yield('cardIntro')
            <span class="kicker">@yield('eyebrow')</span>
            <h1 class="title">@yield('heading')</h1>
            <p class="auth-intro">@yield('intro')</p>

            @yield('form')

            @unless (request()->routeIs('reservations.create', 'reservations.guest', 'reservations.show', 'rooms.show'))
                <p class="auth-switch">@yield('switch')</p>
            @endunless
        </section>
    </main>
    @if (request()->routeIs('reservations.index'))
        <x-page-skeleton variant="reservations" />
    @elseif (request()->routeIs('reservations.show', 'reservations.create', 'reservations.guest', 'rooms.show'))
        <x-page-skeleton variant="detail" />
    @elseif (request()->routeIs('admin.dashboard', 'admin.payment-reviews.index'))
        <x-page-skeleton variant="admin" />
    @elseif (request()->routeIs('profile.edit'))
        <x-page-skeleton variant="profile" />
    @endif
    @if (session('status') || session('warning') || $errors->any())
        @php
            $feedbackType = $errors->any() || session('warning')
                ? 'error'
                : (session('alert_type') ?? 'success');
        @endphp
        <x-feedback-modal
            :type="$feedbackType"
            :title="request()->routeIs('profile.edit') && $feedbackType === 'error' ? __('Profil gagal diperbarui') : null"
        >
            @if (session('status'))
                <p>{{ session('status') }}</p>
            @endif
            @if (session('warning'))
                <p>{{ session('warning') }}</p>
            @endif
            @if ($errors->any())
                @if ($errors->has('payment'))
                    <p>{{ __('Pembayaran belum berhasil. Periksa konfigurasi pembayaran berikut.') }}</p>
                @else
                    <p>{{ __('Periksa kembali data yang Anda masukkan.') }}</p>
                @endif
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            @endif
        </x-feedback-modal>
    @endif
    @include('partials.help')
</body>
</html>
