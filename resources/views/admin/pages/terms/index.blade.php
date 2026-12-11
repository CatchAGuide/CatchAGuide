@use('App\Enums\LegalPage')
@extends('admin.layouts.app')

@section('title', __('admin.legal_pages.menu') . ' – ' . $legalPage->adminLabel())

@section('content')
    <div class="side-app">
        <div class="main-container container-fluid">
            <div class="page-header">
                <h1 class="page-title">@yield('title')</h1>
                <div>
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="#">{{ __('admin.legal_pages.breadcrumb') }}</a></li>
                        <li class="breadcrumb-item"><a href="{{ route('admin.terms.index') }}">{{ __('admin.legal_pages.menu') }}</a></li>
                        <li class="breadcrumb-item active" aria-current="page">@yield('title')</li>
                    </ol>
                </div>
            </div>

            <div class="row row-sm">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                            <div>
                                <a href="{{ route('admin.terms.create', ['legalPage' => $legalPage->value]) }}" class="btn btn-primary">{{ __('admin.legal_pages.create') }}</a>
                                <a href="{{ route($legalPage->publicRouteName()) }}" target="_blank" rel="noopener" class="btn btn-light ms-1">
                                    <i class="fe fe-external-link"></i> {{ __('admin.legal_pages.view_page') }}
                                </a>
                            </div>
                            <div class="text-muted small">
                                @if($legalPage === LegalPage::Terms)
                                    {!! __('admin.legal_pages.terms_flag', ['state' => '<strong>' . (config('terms.dynamic_enabled') ? 'ON' : 'OFF') . '</strong>']) !!}
                                @else
                                    {{ __('admin.legal_pages.live_note') }}
                                @endif
                            </div>
                        </div>
                        <div class="card-body">
                            @if(session('success'))
                                <div class="alert alert-success">{{ session('success') }}</div>
                            @endif

                            @if($sections->isEmpty())
                                <div class="alert alert-info">{{ __('admin.legal_pages.empty') }}</div>
                            @endif

                            <div class="table-responsive">
                                {{-- Not #responsive-datatable: DataTables would re-sort/paginate the manual order and errors on the empty row. --}}
                                <table class="table table-bordered text-nowrap border-bottom" id="legal-sections-table">
                                    <thead>
                                    <tr>
                                        <th class="wd-10p border-bottom-0">{{ __('admin.legal_pages.order') }}</th>
                                        <th class="wd-15p border-bottom-0">{{ __('admin.legal_pages.languages') }}</th>
                                        <th class="wd-35p border-bottom-0">{{ __('admin.legal_pages.title_col') }}</th>
                                        <th class="wd-10p border-bottom-0">{{ __('admin.legal_pages.active_col') }}</th>
                                        <th class="wd-30p border-bottom-0">{{ __('admin.legal_pages.actions') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                    @foreach($sections as $section)
                                        @php
                                            $de = $section->translations->firstWhere('language', 'de');
                                            $en = $section->translations->firstWhere('language', 'en');
                                        @endphp
                                        <tr>
                                            <td>{{ $section->sort_order }}</td>
                                            <td>
                                                @if($de)
                                                    <span class="fi fi-de" title="German"></span>
                                                @endif
                                                @if($en)
                                                    <span class="fi fi-gb ms-1" title="English"></span>
                                                @endif
                                            </td>
                                            <td>{{ $de->title ?? ($en->title ?? '—') }}</td>
                                            <td>
                                                @if($section->is_active)
                                                    <span class="badge bg-success">{{ __('admin.legal_pages.active') }}</span>
                                                @else
                                                    <span class="badge bg-secondary">{{ __('admin.legal_pages.inactive') }}</span>
                                                @endif
                                            </td>
                                            <td class="text-center">
                                                <div class="btn-group">
                                                    <form action="{{ route('admin.terms.reorder') }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <input type="hidden" name="id" value="{{ $section->id }}">
                                                        <input type="hidden" name="direction" value="up">
                                                        <button type="submit" class="btn btn-sm btn-light" title="{{ __('admin.legal_pages.move_up') }}">
                                                            <i class="fa fa-arrow-up"></i>
                                                        </button>
                                                    </form>
                                                    <form action="{{ route('admin.terms.reorder') }}" method="POST" class="d-inline">
                                                        @csrf
                                                        <input type="hidden" name="id" value="{{ $section->id }}">
                                                        <input type="hidden" name="direction" value="down">
                                                        <button type="submit" class="btn btn-sm btn-light" title="{{ __('admin.legal_pages.move_down') }}">
                                                            <i class="fa fa-arrow-down"></i>
                                                        </button>
                                                    </form>
                                                    <a href="{{ route('admin.terms.edit', $section) }}" class="btn btn-sm btn-secondary">
                                                        <i class="fa fa-pen"></i>
                                                    </a>
                                                    <form action="{{ route('admin.terms.destroy', $section) }}" method="POST" class="d-inline"
                                                          onsubmit="return confirm(@js(__('admin.legal_pages.delete_confirm')));">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="btn btn-sm btn-primary">
                                                            <i class="fa fa-trash"></i>
                                                        </button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
