@props(['type' => null])

@php
    $alertType = $type ?? ($attributes->get('role') === 'alert' ? 'error' : 'success');
    $alertType = in_array($alertType, ['success', 'error', 'info'], true) ? $alertType : 'info';
@endphp

<div {{ $attributes->class(['dismissible-alert'])->merge([
    'data-dismissible-alert' => '',
    'data-alert-type' => $alertType,
]) }}>
    <span class="dismissible-alert-icon" data-alert-icon aria-hidden="true"></span>
    <div class="dismissible-alert-content">{{ $slot }}</div>
    <button
        class="dismissible-alert-close"
        type="button"
        aria-label="{{ __('Tutup notifikasi') }}"
        data-dismiss-alert
    >×</button>
</div>
