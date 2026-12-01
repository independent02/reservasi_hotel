@props(['type' => 'info', 'title' => null, 'hidden' => false])

@php
    $type = in_array($type, ['success', 'error', 'info'], true) ? $type : 'info';
    $title ??= match ($type) {
        'success' => __('Berhasil'),
        'error' => __('Transaksi gagal'),
        default => __('Informasi'),
    };
    $modalId = 'feedback-modal-'.\Illuminate\Support\Str::uuid();
@endphp

<div
    {{ $attributes->class(['feedback-modal', ...($hidden ? [] : ['is-visible'])])->merge([
        'data-feedback-modal' => '',
        'data-alert-type' => $type,
        'data-auto-dismiss' => $type === 'success' ? '2200' : '3200',
        'role' => $type === 'error' ? 'alertdialog' : 'dialog',
        'aria-modal' => 'true',
        'aria-hidden' => $hidden ? 'true' : 'false',
        'aria-labelledby' => $modalId.'-title',
        'aria-describedby' => $modalId.'-message',
    ]) }}
    @if ($hidden) hidden @endif
    tabindex="-1"
>
    <div class="feedback-modal-backdrop" data-feedback-backdrop aria-hidden="true"></div>
    <section class="feedback-modal-card">
        <button
            class="feedback-modal-close"
            type="button"
            aria-label="{{ __('Tutup notifikasi') }}"
            data-feedback-close
            data-dismiss-alert
        >×</button>
        <span class="feedback-modal-icon" data-feedback-icon aria-hidden="true"></span>
        <h2 id="{{ $modalId }}-title" data-feedback-title>{{ $title }}</h2>
        <div id="{{ $modalId }}-message" class="feedback-modal-message">{{ $slot }}</div>
    </section>
</div>
