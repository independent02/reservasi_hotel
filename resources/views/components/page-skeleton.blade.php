@props(['variant' => 'home'])

<div
    class="page-skeleton"
    data-page-skeleton
    data-skeleton-variant="{{ $variant }}"
    hidden
    aria-hidden="true"
    role="status"
    aria-label="{{ __('Memuat konten...') }}"
>
    <div class="page-skeleton-inner">
        <div class="page-skeleton-layout" data-skeleton-layout="home">
            <section class="skeleton-home-hero">
                <span class="skeleton-block skeleton-line skeleton-line-short"></span>
                <span class="skeleton-block skeleton-line skeleton-line-title"></span>
                <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                <div class="skeleton-home-search">
                    @for ($field = 0; $field < 4; $field++)
                        <span class="skeleton-block skeleton-search-field"></span>
                    @endfor
                    <span class="skeleton-block skeleton-search-button"></span>
                </div>
            </section>
            <div class="skeleton-section-heading">
                <span class="skeleton-block skeleton-line skeleton-line-title"></span>
                <span class="skeleton-block skeleton-line skeleton-line-short"></span>
            </div>
            <div class="skeleton-card-grid">
                @for ($card = 0; $card < 3; $card++)
                    <article class="skeleton-card">
                        <span class="skeleton-block skeleton-card-image"></span>
                        <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                        <span class="skeleton-block skeleton-line skeleton-line-short"></span>
                        <span class="skeleton-block skeleton-line skeleton-line-price"></span>
                    </article>
                @endfor
            </div>
        </div>

        <div class="page-skeleton-layout" data-skeleton-layout="reservations">
            <div class="skeleton-section-heading">
                <span class="skeleton-block skeleton-line skeleton-line-title"></span>
                <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
            </div>
            <div class="skeleton-tabs">
                @for ($tab = 0; $tab < 3; $tab++)
                    <span class="skeleton-block skeleton-tab"></span>
                @endfor
            </div>
            <div class="skeleton-reservation-list">
                @for ($card = 0; $card < 3; $card++)
                    <article class="skeleton-reservation-card">
                        <span class="skeleton-block skeleton-reservation-image"></span>
                        <div class="skeleton-reservation-copy">
                            <span class="skeleton-block skeleton-line skeleton-line-short"></span>
                            <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                            <span class="skeleton-block skeleton-line skeleton-line-full"></span>
                            <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                            <div class="skeleton-action-row">
                                <span class="skeleton-block skeleton-action"></span>
                                <span class="skeleton-block skeleton-action"></span>
                                <span class="skeleton-block skeleton-action"></span>
                            </div>
                        </div>
                    </article>
                @endfor
            </div>
        </div>

        <div class="page-skeleton-layout" data-skeleton-layout="detail">
            <div class="skeleton-section-heading">
                <span class="skeleton-block skeleton-line skeleton-line-title"></span>
                <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
            </div>
            <span class="skeleton-block skeleton-steps"></span>
            <div class="skeleton-detail-layout">
                <section class="skeleton-detail-panel">
                    <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                    <span class="skeleton-block skeleton-line skeleton-line-full"></span>
                    <span class="skeleton-block skeleton-line skeleton-line-full"></span>
                    <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                </section>
                <aside class="skeleton-detail-panel">
                    <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                    @for ($row = 0; $row < 4; $row++)
                        <span class="skeleton-block skeleton-summary-row"></span>
                    @endfor
                    <span class="skeleton-block skeleton-total"></span>
                    <span class="skeleton-block skeleton-payment-button"></span>
                    <span class="skeleton-block skeleton-payment-button"></span>
                </aside>
            </div>
        </div>

        <div class="page-skeleton-layout" data-skeleton-layout="admin">
            <div class="skeleton-section-heading">
                <span class="skeleton-block skeleton-line skeleton-line-title"></span>
                <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
            </div>
            <div class="skeleton-admin-filters">
                <span class="skeleton-block skeleton-search-field"></span>
                <span class="skeleton-block skeleton-search-field"></span>
                <span class="skeleton-block skeleton-search-button"></span>
            </div>
            <div class="skeleton-admin-table">
                <div class="skeleton-admin-row skeleton-admin-header">
                    @for ($column = 0; $column < 7; $column++)
                        <span class="skeleton-block skeleton-line skeleton-line-short"></span>
                    @endfor
                </div>
                @for ($row = 0; $row < 6; $row++)
                    <div class="skeleton-admin-row">
                        @for ($column = 0; $column < 7; $column++)
                            <span class="skeleton-block skeleton-line {{ $column === 1 ? 'skeleton-line-medium' : 'skeleton-line-short' }}"></span>
                        @endfor
                    </div>
                @endfor
            </div>
        </div>

        <div class="page-skeleton-layout" data-skeleton-layout="profile">
            <div class="skeleton-section-heading">
                <span class="skeleton-block skeleton-line skeleton-line-title"></span>
                <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
            </div>
            <section class="skeleton-profile-card">
                <span class="skeleton-block skeleton-profile-avatar"></span>
                <span class="skeleton-block skeleton-line skeleton-line-medium"></span>
                <span class="skeleton-block skeleton-line skeleton-line-full"></span>
                @for ($field = 0; $field < 5; $field++)
                    <span class="skeleton-block skeleton-profile-field"></span>
                @endfor
                <span class="skeleton-block skeleton-payment-button"></span>
            </section>
        </div>
    </div>
</div>
