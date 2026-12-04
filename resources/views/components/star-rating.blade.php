@props(['rating' => 0, 'label' => null])

@php
    $rating = max(0, min(5, (float) $rating));
    $ratingLabel = $label ?? __('Rating :rating dari 5', ['rating' => number_format($rating, 1)]);
@endphp

<span {{ $attributes->merge(['class' => 'star-rating']) }} role="img" aria-label="{{ $ratingLabel }}">
    @for ($star = 0; $star < 5; $star++)
        @php
            $fill = max(0, min(1, $rating - $star));
        @endphp
        <span class="star-rating-star" style="--star-fill: {{ $fill * 100 }}%" aria-hidden="true">
            <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="m12 2.5 2.9 5.88 6.49.94-4.7 4.58 1.11 6.46L12 17.31l-5.8 3.05 1.1-6.46-4.69-4.58 6.49-.94L12 2.5Z" />
            </svg>
            <span class="star-rating-fill">
                <svg viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="m12 2.5 2.9 5.88 6.49.94-4.7 4.58 1.11 6.46L12 17.31l-5.8 3.05 1.1-6.46-4.69-4.58 6.49-.94L12 2.5Z" />
                </svg>
            </span>
        </span>
    @endfor
</span>
