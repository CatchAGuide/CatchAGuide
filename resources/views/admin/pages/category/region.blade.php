@extends('admin.layouts.app')

@section('title', 'Region')

@section('content')
    <style>
        .frm-btn-delete {
            display: contents;
        }
    </style>
    <div class="side-app">

        <!-- CONTAINER -->
        <div class="main-container container-fluid">

            <!-- PAGE-HEADER -->
            <div class="page-header">
                <h1 class="page-title">Region</h1>
                <div>
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="#">System</a></li>
                        <li class="breadcrumb-item"><a href="#">Blog</a></li>
                        <li class="breadcrumb-item active" aria-current="page">Region</li>
                    </ol>
                </div>

            </div>
            <!-- PAGE-HEADER END -->
            <!-- Row -->
            <div class="row row-sm">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-header d-flex flex-wrap gap-2 align-items-center">
                            <a href="{{ route('admin.category.region.create') }}" class="btn btn-primary">Add Region</a>
                            @include('admin.pages.category.partials.list-search', ['placeholder' => 'admin.category_pages.search.placeholder_geo'])
                        </div>
                        <div class="card-body">
                                <table class="table blog-table table-bordered table-striped text-nowrap border-bottom">
                                    <thead>
                                    <tr>
                                    <th width="10%" class="border-bottom-0 text-center">Country</th>
                                    <th width="25%" class="border-bottom-0">Country Name</th>
                                    <th width="30%" class="border-bottom-0">Region</th>
                                    <th width="15%" class="border-bottom-0 text-center">Languages</th>
                                    <th width="20%" class="border-bottom-0">{{ __('admin.legacy.actions') }}</th>
                                    </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($rows as $row)
                                            <tr>
                                                <td class="text-center">
                                                    @if($row->country && $row->country->countrycode)
                                                    <label><i class="fi fi-{{ strtolower($row->country->countrycode) }}" style="font-size: 1.5em;"></i></label>
                                                    @else
                                                    <label>N/A</label>
                                                    @endif
                                                </td>
                                                <td>{{ $row->country->name ?? 'N/A' }}</td>
                                                <td>{{ $row->name }}</td>
                                                <td class="text-center">
                                                    @foreach($languagesByEntity[$row->id] ?? [] as $lang)
                                                        @if($lang == 'de')
                                                        <i class="fi fi-de" style="font-size: 1.2em; margin: 0 2px;"></i>
                                                        @elseif($lang == 'en')
                                                        <i class="fi fi-gb" style="font-size: 1.2em; margin: 0 2px;"></i>
                                                        @endif
                                                    @endforeach
                                                </td>
                                                <td>
                                                    <a href="{{ route('admin.category.region.edit', $row->id) }}" class="btn btn-sm btn-secondary"><i class="fa fa-edit"></i></a>
                                                    <form class="frm-btn-delete" action="{{ route('admin.category.region.destroy', $row->id) }}" method="post">
                                                        @method('DELETE')
                                                        @csrf()
                                                        <button class="btn btn-sm btn-danger" type="submit" onclick="return confirm('Are you sure to delete this Region?')"><i class="fa fa-trash"></i></button>
                                                    </form>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            @if($rows->isEmpty() && filled(request('q')))
                                <p class="text-muted text-center my-3">{{ __('admin.category_pages.search.empty', ['term' => request('q')]) }}</p>
                            @endif
                                {{ $rows->links() }}
                        </div>
                    </div>
                </div>
            </div>
            <!-- End Row -->
        </div>
        <!-- CONTAINER CLOSED -->

    </div>
@endsection
