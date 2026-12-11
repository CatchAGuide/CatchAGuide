{{-- Create / edit tour form. Guides on the Guide Area get the Guide Area shell (sidebar + ga-page);
     the form itself is still the multi-step editor (spec chapter 17 redesign is out of scope).
     Kill switch GUIDE_AREA_ENABLED=false keeps the old profile layout. --}}
@php
    $inGuideArea = auth()->user()?->usesGuideArea() ?? false;
    $formTitle = $pageTitle ?? __('profile.creategiud');
    $isEdit = ! empty($formData['is_update']);
@endphp
@extends($inGuideArea ? 'layouts.guide-area' : 'pages.profile.layouts.profile')
@section('title', $formTitle)
@section('custom_style')

<link rel="stylesheet" href="https://unpkg.com/dropzone@5/dist/min/dropzone.min.css" type="text/css" />
<style>

/* .guidings-gallery img{
    height:  120px !important;
    width: 200px !important;
} */
.remove-btn{
    position: absolute;
    top:0;
    right:0;
}

.button-container {
  position: relative;
  z-index: 999;
}

.upload_dropZone {
  color: #0f3c4b;
  background-color: var(--colorPrimaryPale, #c8dadf);
  outline: 2px dashed var(--colorPrimaryHalf, #c1ddef);
  outline-offset: -12px;
  transition:
    outline-offset 0.2s ease-out,
    outline-color 0.3s ease-in-out,
    background-color 0.2s ease-out;
}
.upload_dropZone.highlight {
  outline-offset: -4px;
  outline-color: var(--colorPrimaryNormal, #0576bd);
  background-color: var(--colorPrimaryEighth, #c8dadf);
}
.upload_svg {
  fill: var(--colorPrimaryNormal, #0576bd);
}
.btn-upload {
  color: #fff;
  background-color: var(--colorPrimaryNormal);
}
.btn-upload:hover,
.btn-upload:focus {
  color: #fff;
  background-color: var(--colorPrimaryGlare);
}
.upload_img {
  width: calc(33.333% - (2rem / 3));
  object-fit: contain;
}
.gallery-container{
  background: rgb(237, 237, 237);
  padding:20px;
}
</style>
@endsection
@section($inGuideArea ? 'area-main' : 'profile-content')

@if ($inGuideArea)
<div class="ga-page ga-tour-form">
    <header class="ga-page__header">
        <div>
            <h1 class="ga-page__title">{{ $isEdit ? __('guide_area.tours.edit_title') : __('guide_area.tours.create_title') }}</h1>
            <p class="ga-page__subtitle">{{ $isEdit ? __('guide_area.tours.edit_subtitle') : __('guide_area.tours.create_subtitle') }}</p>
        </div>
        <a href="{{ route('guide.area.tours') }}" class="ga-btn ga-btn--outline">
            <i class="fas fa-arrow-left" aria-hidden="true"></i> {{ __('guide_area.tours.back_to_list') }}
        </a>
    </header>

    <div class="ga-card ga-tour-form__card">
        @include('pages.guidings.multi-step-form', [
            'target_redirect' => route('guide.area.tours'),
        ])
    </div>
</div>
@else
<div class="container">
</div>
<div class="container shadow-lg p-0 p-md-4">
  @include('pages.guidings.multi-step-form')
</div>
@endif

@endsection
