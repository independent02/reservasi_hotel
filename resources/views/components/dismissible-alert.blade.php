<div {{ $attributes->class(['dismissible-alert'])->merge(['data-dismissible-alert' => '']) }}>
    <div class="dismissible-alert-content">{{ $slot }}</div>
    <button
        class="dismissible-alert-close"
        type="button"
        aria-label="{{ __('Tutup notifikasi') }}"
        data-dismiss-alert
    >×</button>
</div>
