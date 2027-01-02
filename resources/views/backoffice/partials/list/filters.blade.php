@use('Illuminate\Support\Arr')
@use('App\Services\Backoffice\Lists\ListRequest')
{{--
    Filter bar of a backoffice list: status pills with counts, search, extra selects, page size.
    @param App\Services\Backoffice\Lists\ListRequest $filters
    @param list<array{key: ?string, label: string, count: int}> $pills   key null = all
    @param array<string, array{label: string, all: string, options: array<string, string>}> $selects
    @param string $placeholder
    @param string $pillParam  query name of the pills (default "status")
--}}
@php
    $pillParam ??= 'status';
    $selects ??= [];
    $current = request()->query();
    $url = fn (array $change) => url()->current().'?'.http_build_query(array_filter(array_merge(Arr::except($current, ['page']), $change), fn ($v) => $v !== null && $v !== ''));
    $active = $pillParam === 'status' ? $filters->status : $filters->get($pillParam);
@endphp
<section class="bo-card bo-filters" aria-label="{{ __('admin.backoffice.lists.filter') }}">
    <nav class="bo-filters__pills" aria-label="{{ __('admin.backoffice.lists.status') }}">
        @foreach($pills as $pill)
            <a href="{{ $url([$pillParam => $pill['key']]) }}" @class(['bo-filter-pill', 'is-on' => $active === $pill['key']]) @if($active === $pill['key']) aria-current="page" @endif>
                {{ $pill['label'] }} <span class="bo-filter-pill__count">{{ number_format($pill['count'], 0, ',', '.') }}</span>
            </a>
        @endforeach
    </nav>
    <form method="GET" class="bo-filters__row">
        @if($active !== null)<input type="hidden" name="{{ $pillParam }}" value="{{ $active }}">@endif
        <label class="bo-field bo-field--wide">
            <span>{{ __('admin.backoffice.lists.search') }}</span>
            <input type="search" name="q" value="{{ $filters->q }}" class="form-control" placeholder="{{ $placeholder }}">
        </label>
        @foreach($selects as $name => $select)
            <label class="bo-field">
                <span>{{ $select['label'] }}</span>
                <select name="{{ $name }}" class="form-select" data-bo-autosubmit>
                    <option value="">{{ $select['all'] }}</option>
                    @foreach($select['options'] as $value => $label)
                        <option value="{{ $value }}" @selected(($select['value'] ?? $filters->get($name)) === (string) $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <label class="bo-field bo-field--narrow">
            <span>{{ __('admin.backoffice.lists.per_page') }}</span>
            <select name="per_page" class="form-select" data-bo-autosubmit>
                @foreach(ListRequest::PER_PAGE_OPTIONS as $size)
                    <option value="{{ $size }}" @selected($filters->perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </label>
        <button class="bo-btn bo-btn--ghost">{{ __('admin.backoffice.lists.apply') }}</button>
        @if($filters->hasFilter())
            <a href="{{ url()->current() }}" class="bo-link-btn bo-link-btn--primary">{{ __('admin.backoffice.lists.reset') }}</a>
        @endif
    </form>
</section>
