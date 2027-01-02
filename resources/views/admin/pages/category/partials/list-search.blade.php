{{-- Search form for the category lists (country, region, city, methods, target fish). $placeholder: lang key. --}}
@php
    $term = trim((string) request('q', ''));
@endphp
<form method="GET" action="{{ url()->current() }}" class="d-flex flex-nowrap gap-2 align-items-center ms-auto category-list-search" role="search">
    <label class="visually-hidden" for="category-q">{{ __('admin.category_pages.search.label') }}</label>
    <input id="category-q" type="search" name="q" value="{{ $term }}" class="form-control form-control-sm" style="min-width: 240px;" placeholder="{{ __($placeholder) }}">
    <button class="btn btn-sm btn-outline-primary">{{ __('admin.category_pages.search.submit') }}</button>
    @if($term !== '')
        <a href="{{ url()->current() }}" class="btn btn-sm btn-link">{{ __('admin.category_pages.search.reset') }}</a>
    @endif
</form>
