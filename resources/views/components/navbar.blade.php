@php($isHomePage = request()->routeIs('home'))
@php($profileUser = auth()->user())
@php($profileName = $profileUser ? (trim($profileUser->name) ?: __('Pengguna')) : '')
@php($profileInitials = $profileUser ? collect(explode(' ', $profileName))->filter()->take(2)->map(fn (string $part): string => \Illuminate\Support\Str::upper(\Illuminate\Support\Str::substr($part, 0, 1)))->implode('') : '')

<header class="header landing-header" data-navbar>
    <button
        class="mobile-nav-backdrop"
        data-menu-backdrop
        type="button"
        aria-label="{{ __('Tutup navigasi') }}"
        aria-hidden="true"
        tabindex="-1"
    ></button>

    <div class="header-inner">
        <a class="logo" href="{{ route('home') }}" aria-label="Hotel HAR Official, Beranda">
            <img class="brand-mark" src="{{ asset('assets/logo.png') }}" alt="">
            <span>Hotel HAR Official</span>
        </a>

        <nav id="landing-navigation" data-navigation aria-label="{{ __('Navigasi utama') }}">
            <div class="mobile-navigation-header">
                <button
                    class="mobile-navigation-close"
                    data-menu-close
                    type="button"
                    aria-label="{{ __('Tutup navigasi') }}"
                >
                    <x-icon name="chevron" />
                </button>
            </div>

            @auth
                <a class="mobile-profile-card" href="{{ route('profile.edit') }}">
                    <span class="profile-avatar mobile-profile-avatar" aria-hidden="true">{{ $profileInitials }}</span>
                    <span class="mobile-profile-copy">
                        <strong>{{ $profileName }}</strong>
                        <small>{{ $profileUser->email }}</small>
                    </span>
                </a>
            @endauth

            <div class="mobile-nav-links">
                <a
                    @class(['is-current' => $isHomePage])
                    href="{{ $isHomePage ? '#beranda' : route('home').'#beranda' }}"
                    @if ($isHomePage) aria-current="location" @endif
                ><x-icon name="hotel" />{{ __('Beranda') }}</a>
                <a href="{{ $isHomePage ? '#koleksi' : route('home').'#koleksi' }}"><x-icon name="search" />{{ __('Temukan Hotel') }}</a>
                <a href="{{ $isHomePage ? '#cara' : route('home').'#cara' }}"><x-icon name="bed" />{{ __('Cara Pesan') }}</a>

                @auth
                    <a
                        class="mobile-nav-action{{ request()->routeIs('profile.edit') ? ' is-current' : '' }}"
                        href="{{ route('profile.edit') }}"
                        @if (request()->routeIs('profile.edit')) aria-current="page" @endif
                    ><x-icon name="user" />{{ __('Profil Saya') }}</a>
                    <a
                        @class(['mobile-nav-action', 'is-current' => request()->routeIs('reservations.index')])
                        href="{{ route('reservations.index') }}"
                        @if (request()->routeIs('reservations.index')) aria-current="page" @endif
                    ><x-icon name="receipt" />{{ __('Pesanan saya') }}</a>
                @else
                    <a class="mobile-nav-action" href="{{ route('login') }}"><x-icon name="user" />{{ __('Masuk') }}</a>
                @endauth
            </div>

            <x-preferences-controls variant="mobile" />

            @auth
                <form class="mobile-nav-logout" action="{{ route('logout') }}" method="post">
                    @csrf
                    <button type="submit"><x-icon name="arrow" />{{ __('Keluar') }}</button>
                </form>
            @endauth
        </nav>

        <div class="header-actions">
            @auth
                <div class="profile-dropdown" data-profile-dropdown>
                    <button
                        class="profile-trigger"
                        type="button"
                        data-profile-toggle
                        aria-label="{{ __('Menu profil :name', ['name' => $profileName]) }}"
                        aria-haspopup="true"
                        aria-expanded="false"
                        aria-controls="profile-dropdown-menu"
                    >
                        <span class="profile-avatar" aria-hidden="true">{{ $profileInitials }}</span>
                        <span class="profile-trigger-name">{{ $profileName }}</span>
                        <x-icon name="chevron" />
                    </button>
                    <div class="profile-dropdown-menu" id="profile-dropdown-menu" data-profile-menu hidden>
                        <div class="profile-dropdown-identity">
                            <span class="profile-avatar" aria-hidden="true">{{ $profileInitials }}</span>
                            <span>
                                <strong>{{ $profileName }}</strong>
                                <small>{{ $profileUser->email }}</small>
                            </span>
                        </div>
                        <a href="{{ route('profile.edit') }}" @if (request()->routeIs('profile.edit')) aria-current="page" @endif>
                            <x-icon name="user" />{{ __('Profil Saya') }}
                        </a>
                        <a href="{{ route('reservations.index') }}" @if (request()->routeIs('reservations.index')) aria-current="page" @endif>
                            <x-icon name="receipt" />{{ __('Pesanan saya') }}
                        </a>
                        <form action="{{ route('logout') }}" method="post">
                            @csrf
                            <button type="submit"><x-icon name="arrow" />{{ __('Keluar') }}</button>
                        </form>
                    </div>
                </div>
            @else
                <a class="button ghost header-login" href="{{ route('login') }}">{{ __('Masuk') }}</a>
            @endauth

            <x-preferences-controls variant="desktop" />

            <button
                class="button menu-button"
                data-menu-toggle
                data-menu-open-label="{{ __('Buka navigasi') }}"
                data-menu-close-label="{{ __('Tutup navigasi') }}"
                type="button"
                aria-label="{{ __('Buka navigasi') }}"
                aria-expanded="false"
                aria-controls="landing-navigation"
            >
                <x-icon name="menu" />
            </button>
        </div>
    </div>
</header>
