@extends('admin.layouts.app')

@section('title', __('admin.legacy.faq_edit'))

@section('content')
    <div class="side-app">

        <!-- CONTAINER -->
        <div class="main-container container-fluid">

            <!-- PAGE-HEADER -->
            <div class="page-header">
                <h1 class="page-title">@yield('title')</h1>
                <div>
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="#">System</a></li>
                        <li class="breadcrumb-item active" aria-current="page">@yield('title')</li>
                    </ol>
                </div>

            </div>
            <!-- PAGE-HEADER END -->
            <!-- Row -->
            <div class="row">
                <div class="col-xl-12">
                    <div class="card">
                        <div class="card-header">
                            <h3 class="card-title">@yield('title')</h3>
                        </div>
                        <div class="card-body">
                            <form action="{{route('admin.faq.update',$faq)}}" method="post">
                                @csrf
                                @method('POST')
                                <div class="form-group">
                                    <label for="question">{{ __('admin.legacy.language') }}</label>
                                    <select class="form-select" name="language" required>
                                        <option selected hidden>{{ __('admin.legacy.select_language') }}</option>
                                        <option value="de"  @if($faq->language == 'de') selected @endif>{{ __('admin.legacy.german') }}</option>
                                        <option value="en" @if($faq->language == 'en') selected @endif>{{ __('admin.legacy.english') }}</option>
                                    </select>
                                </div>
                                <input type="hidden" name="page" value="{{$page}}">
                                <div class="form-group">
                                    <label for="question">{{ __('admin.legacy.question') }}</label>
                                    <input type="text" class="form-control" id="question"  name="question" placeholder="{{ __('admin.legacy.question') }}" value="{{ $faq->question }}" required>
                                </div>
                                <div class="form-group">
                                    <label for="answer">{{ __('admin.legacy.answer') }}</label>
                                    <textarea id="body" cols="30" rows="10" class="form-control" name="answer" required>{!! $faq->answer !!}</textarea>

                                </div>
                                <div class="card-footer text-end">
                                    <button type="submit" class=" btn btn-success my-1">{{ __('admin.legacy.save') }}</button>
                                    <a href="{{ $adminPath }}/faq/{{$page}}" class="btn btn-danger my-1">{{ __('admin.legacy.cancel') }}</a>
                                </div>
                            </form>


                        </div>

                    </div>
                </div>
            </div>
            <!-- End Row -->
        </div>
        <!-- CONTAINER CLOSED -->

    </div>
@endsection
@push('js_after')
    <script>
        RichEditor.replace( 'body' );
    </script>
@endpush
