@extends('admin.layouts.app')
@use('App\Services\Sales\SalesFormat')
@use('Illuminate\Support\Str')

{{-- Backoffice dashboard in the CRM mockup's style. Same figures as the old admin's dashboard
     (AdminController@index), plus the sales tiles and "To do today" while the CRM is on. --}}

@section('title', __('admin.backoffice.menu.dashboard'))

@php
    $locale = app()->getLocale();
    $money = fn ($amount) => SalesFormat::money((float) $amount, $locale);
    $hour = (int) now()->format('G');
    $greeting = $hour < 11 ? 'greeting_morning' : ($hour < 18 ? 'greeting_afternoon' : 'greeting_evening');
    $name = Str::before(auth('employees')->user()?->name ?? '', ' ');
    $t = fn (string $key, array $replace = []) => __('admin.backoffice.dashboard.'.$key, $replace);
@endphp

@section('content')
<div class="bo-page">
    <div class="bo-page__head">
        <div>
            <h1 class="bo-page__title">{{ __('admin.backoffice.menu.dashboard') }}</h1>
            <p class="bo-page__sub">{{ now()->locale($locale)->isoFormat('dd, DD.MM.YYYY') }} · {{ $t($greeting, ['name' => $name]) }}</p>
        </div>
        @if($salesOverview)
            <a href="{{ route('backoffice.sales.cases.create') }}" class="bo-btn bo-btn--primary bo-btn--lg">+ {{ __('crm.menu.add') }}</a>
        @endif
    </div>

    @if($salesOverview)
        @php($open = $salesOverview['byStatus'])
        <section aria-labelledby="bo-dash-sales" class="bo-stack">
            <h2 id="bo-dash-sales" class="bo-section-title">{{ $t('sales') }}</h2>
            <div class="bo-kpis bo-kpis--6">
                @foreach([
                    ['n' => $open['new'] ?? 0, 'key' => 'new', 'accent' => 'primary', 'url' => route('backoffice.sales.cases.index', ['status' => 'new'])],
                    ['n' => $salesOverview['overdue'], 'key' => 'overdue', 'accent' => $salesOverview['overdue'] ? 'danger' : 'muted', 'url' => route('backoffice.sales.today', ['filter' => 'overdue'])],
                    ['n' => $salesOverview['dueToday'], 'key' => 'today', 'accent' => 'warning', 'url' => route('backoffice.sales.today', ['filter' => 'today'])],
                    ['n' => $open['offer_sent'] ?? 0, 'key' => 'offer', 'accent' => 'amber', 'url' => route('backoffice.sales.cases.index', ['status' => 'offer_sent'])],
                    ['n' => $open['booked'] ?? 0, 'key' => 'booked', 'accent' => 'success', 'url' => route('backoffice.sales.cases.index', ['status' => 'booked'])],
                    ['n' => $open['completed'] ?? 0, 'key' => 'completed', 'accent' => 'teal', 'url' => route('backoffice.sales.cases.index', ['status' => 'completed'])],
                ] as $kpi)
                    <a href="{{ $kpi['url'] }}" class="bo-kpi bo-kpi--{{ $kpi['accent'] }}">
                        <span class="bo-kpi__value">{{ $kpi['n'] }}</span>
                        <span class="bo-kpi__label">{{ $t('kpi_'.$kpi['key']) }}</span>
                        <span class="bo-kpi__sub">{{ $t('kpi_'.$kpi['key'].'_sub') }}</span>
                    </a>
                @endforeach
            </div>

            <section class="bo-card bo-card--accent" aria-labelledby="bo-dash-todo">
                <div class="bo-card__head">
                    <div class="bo-card__title-row">
                        <h2 id="bo-dash-todo" class="bo-card__title">{{ $t('todo') }}</h2>
                        <span class="bo-card__meta">{{ $t('todo_count', ['count' => $salesOverview['todayTotal']]) }}</span>
                    </div>
                    <a href="{{ route('backoffice.sales.today') }}" class="bo-btn bo-btn--ghost">{{ $t('show_all') }} ›</a>
                </div>
                @if($salesOverview['today'] === [])
                    <p class="bo-empty bo-empty--success">✓ {{ $t('todo_empty') }}</p>
                @else
                    <div class="bo-worklist" role="table" aria-labelledby="bo-dash-todo">
                        <div class="bo-worklist__head" role="row">
                            <span>{{ __('crm.list.case') }}</span><span>{{ __('crm.list.customer') }}</span><span>{{ __('crm.list.product') }}</span>
                            <span>{{ __('crm.today.task') }}</span><span>{{ __('crm.list.status') }}</span><span>{{ __('crm.list.owner') }}</span><span></span>
                        </div>
                        @foreach($salesOverview['today'] as $row)
                            @include('backoffice.partials.today-row', ['row' => $row])
                        @endforeach
                    </div>
                @endif
            </section>
        </section>
    @endif

    <section aria-labelledby="bo-dash-business" class="bo-stack">
        <h2 id="bo-dash-business" class="bo-section-title">{{ $t('business') }}</h2>
        <div class="bo-kpis bo-kpis--4">
            <a href="{{ route('admin.bookings.index') }}" class="bo-kpi bo-kpi--primary">
                <span class="bo-kpi__value">{{ number_format($totalBookings, 0, ',', '.') }}</span>
                <span class="bo-kpi__label">{{ $t('total_bookings') }}</span>
                <span class="bo-kpi__sub">{{ $t('total_bookings_sub', ['guests' => $guestBookings]) }}</span>
            </a>
            <a href="{{ route('admin.customers.index') }}" class="bo-kpi bo-kpi--info">
                <span class="bo-kpi__value">{{ number_format($totalCustomers, 0, ',', '.') }}</span>
                <span class="bo-kpi__label">{{ $t('customers') }}</span>
                <span class="bo-kpi__sub">{{ $t('customers_sub', ['registered' => $registeredUsers, 'guests' => $guestUsers]) }}</span>
            </a>
            <a href="{{ route('admin.guidings.index') }}" class="bo-kpi bo-kpi--success">
                <span class="bo-kpi__value">{{ number_format($activeTours, 0, ',', '.') }}</span>
                <span class="bo-kpi__label">{{ $t('active_tours') }}</span>
                <span class="bo-kpi__sub">{{ $t('active_tours_sub', ['guides' => $guidesWithActiveTours]) }}</span>
            </a>
            <a href="{{ route('admin.bookings.index') }}" class="bo-kpi bo-kpi--{{ $toBeBilledCount ? 'warning' : 'muted' }}">
                <span class="bo-kpi__value">{{ number_format($toBeBilledCount, 0, ',', '.') }}</span>
                <span class="bo-kpi__label">{{ $t('to_bill') }}</span>
                <span class="bo-kpi__sub">{{ $t('to_bill_sub') }}</span>
            </a>
        </div>

        <div class="bo-kpis bo-kpis--4">
            @foreach([
                ['label' => 'revenue_this_month', 'value' => $monthlyRevenue, 'total' => $monthlyBookingsTotal, 'accepted' => $monthlyBookingsAccepted, 'pending' => $monthlyBookingsPending, 'cancelled' => $monthlyBookingsCancelled, 'unbilled' => $monthlyRevenueUnbilledCount],
                ['label' => 'revenue_last_month', 'value' => $lastMonthRevenue, 'total' => $lastMonthBookingsTotal, 'accepted' => $lastMonthBookingsAccepted, 'pending' => $lastMonthBookingsPending, 'cancelled' => $lastMonthBookingsCancelled, 'unbilled' => $lastMonthRevenueUnbilledCount],
                ['label' => 'revenue_this_year', 'value' => $thisYearRevenue, 'total' => $thisYearBookingsTotal, 'accepted' => $thisYearBookingsAccepted, 'pending' => $thisYearBookingsPending, 'cancelled' => $thisYearBookingsCancelled, 'unbilled' => $thisYearRevenueUnbilledCount],
                ['label' => 'revenue_last_year', 'value' => $lastYearRevenue, 'total' => $lastYearBookingsTotal, 'accepted' => $lastYearBookingsAccepted, 'pending' => $lastYearBookingsPending, 'cancelled' => $lastYearBookingsCancelled, 'unbilled' => $lastYearRevenueUnbilledCount],
            ] as $revenue)
                <div class="bo-kpi bo-kpi--revenue">
                    <span class="bo-kpi__label">{{ $t($revenue['label']) }}</span>
                    <span class="bo-kpi__value">{{ $money($revenue['value']) }}</span>
                    <span class="bo-kpi__sub">{{ $t('revenue_sub', ['total' => $revenue['total'], 'accepted' => $revenue['accepted'], 'pending' => $revenue['pending'], 'cancelled' => $revenue['cancelled']]) }}</span>
                    @if($revenue['unbilled'])
                        <span class="bo-kpi__warn">{{ $t('unbilled', ['count' => $revenue['unbilled']]) }}</span>
                    @endif
                </div>
            @endforeach
        </div>

        <div class="bo-card bo-card--row">
            <div>
                <div class="bo-card__title">{{ $t('inactive_guides') }}</div>
                <div class="bo-card__meta">{{ $t('inactive_guides_sub') }}</div>
            </div>
            <div class="bo-inline">
                <span class="bo-bignum">{{ $guidesWithoutActiveOrDraftGuidings }}</span>
                <a href="{{ route('admin.guide-analytics.index') }}" class="bo-btn bo-btn--ghost">{{ $t('open_analytics') }} ›</a>
            </div>
        </div>
    </section>

    <div class="bo-grid bo-grid--2-1">
        <section class="bo-card" aria-labelledby="bo-chart-revenue">
            <div class="bo-card__head"><h2 id="bo-chart-revenue" class="bo-card__title">{{ $t('chart_revenue') }}</h2></div>
            <div class="bo-chart"><canvas id="boRevenueChart" aria-label="{{ $t('chart_revenue') }}" role="img"></canvas></div>
        </section>
        <section class="bo-card" aria-labelledby="bo-chart-popular">
            <div class="bo-card__head"><h2 id="bo-chart-popular" class="bo-card__title">{{ $t('chart_popular') }}</h2></div>
            <div class="bo-chart"><canvas id="boPopularChart" aria-label="{{ $t('chart_popular') }}" role="img"></canvas></div>
        </section>
    </div>

    <div class="bo-grid bo-grid--3">
        <section class="bo-card" aria-labelledby="bo-chart-distribution">
            <div class="bo-card__head"><h2 id="bo-chart-distribution" class="bo-card__title">{{ $t('chart_distribution') }}</h2></div>
            <div class="bo-chart bo-chart--sm"><canvas id="boDistributionChart" aria-label="{{ $t('chart_distribution') }}" role="img"></canvas></div>
        </section>
        <section class="bo-card" aria-labelledby="bo-chart-retention">
            <div class="bo-card__head"><h2 id="bo-chart-retention" class="bo-card__title">{{ $t('chart_retention') }}</h2></div>
            <div class="bo-chart bo-chart--sm"><canvas id="boRetentionChart" aria-label="{{ $t('chart_retention') }}" role="img"></canvas></div>
        </section>
        <section class="bo-card" aria-labelledby="bo-chart-seasonal">
            <div class="bo-card__head"><h2 id="bo-chart-seasonal" class="bo-card__title">{{ $t('chart_seasonal') }}</h2></div>
            <div class="bo-chart bo-chart--sm"><canvas id="boSeasonalChart" aria-label="{{ $t('chart_seasonal') }}" role="img"></canvas></div>
        </section>
    </div>

    <div class="bo-grid bo-grid--2">
        @foreach(['tours' => 'destinations_tours', 'vacations' => 'destinations_vacations'] as $kind => $label)
            <section class="bo-card" aria-labelledby="bo-dest-{{ $kind }}">
                <div class="bo-card__head"><h2 id="bo-dest-{{ $kind }}" class="bo-card__title">{{ $t($label) }}</h2></div>
                <table class="bo-table">
                    <thead><tr><th scope="col">{{ $t('location') }}</th><th scope="col" class="bo-num">{{ $t('bookings') }}</th></tr></thead>
                    <tbody>
                        @forelse($topDestinations[$kind] as $destination)
                            <tr><td>{{ collect([$destination->city, $destination->country])->filter()->implode(', ') }}</td><td class="bo-num">{{ $destination->booking_count }}</td></tr>
                        @empty
                            <tr><td colspan="2" class="bo-empty">{{ $t('none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </section>
        @endforeach
    </div>

    <div class="bo-grid bo-grid--2">
        <section class="bo-card" aria-labelledby="bo-recent">
            <div class="bo-card__head"><h2 id="bo-recent" class="bo-card__title">{{ $t('recent') }}</h2></div>
            <div class="bo-table-wrap">
                <table class="bo-table">
                    <thead>
                        <tr>
                            <th scope="col">{{ $t('col_id') }}</th><th scope="col">{{ $t('col_customer') }}</th><th scope="col">{{ $t('col_tour') }}</th>
                            <th scope="col">{{ $t('col_date') }}</th><th scope="col" class="bo-num">{{ $t('col_price') }}</th><th scope="col">{{ $t('col_billing') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($recentBookings as $booking)
                            <tr>
                                <td class="bo-strong">#{{ $booking['id'] }}</td>
                                <td>{{ $booking['customer'] }}</td>
                                <td class="bo-ellipsis" title="{{ $booking['tour'] }}">{{ $booking['tour'] }}</td>
                                <td class="bo-nowrap">{{ $booking['date'] }}</td>
                                <td class="bo-num">{{ $money($booking['price']) }}</td>
                                <td>
                                    @if($booking['is_guide_billed'])
                                        <span class="bo-chip bo-chip--booked">{{ $t('billed') }}</span>
                                    @else
                                        <span class="bo-chip bo-chip--offer_sent">{{ $t('to_be_billed') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="bo-empty">{{ $t('none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="bo-card" aria-labelledby="bo-upcoming">
            <div class="bo-card__head"><h2 id="bo-upcoming" class="bo-card__title">{{ $t('upcoming') }}</h2></div>
            <div class="bo-table-wrap">
                <table class="bo-table">
                    <thead>
                        <tr><th scope="col">{{ $t('col_tour') }}</th><th scope="col">{{ $t('col_guide') }}</th><th scope="col" class="bo-num">{{ $t('col_price') }}</th></tr>
                    </thead>
                    <tbody>
                        @forelse($upcomingTours as $tour)
                            <tr>
                                <td class="bo-ellipsis" title="{{ $tour['name'] }}">{{ $tour['name'] }}</td>
                                <td>{{ $tour['guide'] }}</td>
                                <td class="bo-num">{{ $tour['price'] !== null ? $money($tour['price']) : '–' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="bo-empty">{{ $t('none') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>
</div>
@endsection

@push('js_after')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (!window.Chart || !Chart.register) { return; }
        var ink = '#2f2b3d', muted = '#5d596c', grid = '#f0eff5';
        var palette = ['#6e62e5', '#0f7a8a', '#e8a317', '#d64550', '#4caf7d', '#9a90f2', '#0f5aa8'];
        Chart.defaults.font.family = "'IBM Plex Sans', system-ui, sans-serif";
        Chart.defaults.color = muted;
        var money = new Intl.NumberFormat(@json(str_replace('_', '-', app()->getLocale())), { style: 'currency', currency: 'EUR', maximumFractionDigits: 0 });
        var legendBottom = { legend: { position: 'bottom', labels: { boxWidth: 10, usePointStyle: true } } };
        var axes = function (format) {
            return {
                y: { beginAtZero: true, grid: { color: grid }, border: { display: false }, ticks: format ? { callback: function (v) { return money.format(v); } } : {} },
                x: { grid: { display: false }, border: { display: false } }
            };
        };
        var revenue = @json($revenueData);
        var popular = @json($popularToursData);
        var distribution = @json($bookingsByType);
        var retention = @json($customerRetentionData);
        var seasonal = @json($seasonalTrends);

        new Chart(document.getElementById('boRevenueChart'), {
            type: 'line',
            data: { labels: revenue.labels, datasets: [{ label: @json($t('chart_revenue_series')), data: revenue.data, borderColor: '#6e62e5', backgroundColor: 'rgba(110,98,229,.10)', fill: true, tension: .35, pointRadius: 3 }] },
            options: { maintainAspectRatio: false, plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (c) { return money.format(c.parsed.y); } } } }, scales: axes(true) }
        });
        new Chart(document.getElementById('boPopularChart'), {
            type: 'doughnut',
            data: { labels: popular.labels, datasets: [{ data: popular.data, backgroundColor: palette, borderWidth: 0 }] },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: legendBottom }
        });
        new Chart(document.getElementById('boDistributionChart'), {
            type: 'doughnut',
            data: { labels: distribution.labels, datasets: [{ data: distribution.data, backgroundColor: palette, borderWidth: 0 }] },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: legendBottom }
        });
        new Chart(document.getElementById('boRetentionChart'), {
            type: 'doughnut',
            data: { labels: retention.labels, datasets: [{ data: retention.data, backgroundColor: ['#d64550', '#4caf7d'], borderWidth: 0 }] },
            options: { maintainAspectRatio: false, cutout: '62%', plugins: legendBottom }
        });
        new Chart(document.getElementById('boSeasonalChart'), {
            type: 'line',
            data: { labels: seasonal.labels, datasets: [
                { label: @json($t('series_tours')), data: seasonal.tours, borderColor: '#6e62e5', backgroundColor: '#6e62e5', tension: .35, pointRadius: 2 },
                { label: @json($t('series_vacations')), data: seasonal.vacations, borderColor: '#0f7a8a', backgroundColor: '#0f7a8a', tension: .35, pointRadius: 2 }
            ] },
            options: { maintainAspectRatio: false, plugins: legendBottom, scales: axes(false) }
        });
    });
</script>
@endpush
