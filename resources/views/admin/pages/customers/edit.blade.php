@extends('admin.layouts.app')

@section('title', __('admin.legacy.customer_edit', ['id' => $customer->id]))

@section('content')
    <div class="side-app">

        <!-- CONTAINER -->
        <div class="main-container container-fluid">

            <!-- PAGE-HEADER -->
            <div class="page-header">
                <h1 class="page-title">@yield('title')</h1>
                <div>
                    <ol class="breadcrumb">
                        <li class="breadcrumb-item"><a href="#">{{ __('admin.legacy.admin') }}</a></li>
                        <li class="breadcrumb-item"><a href="#">{{ __('admin.legacy.customers') }}</a></li>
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
                            <form action="{{route('admin.customers.update', $customer->id)}}" method="post" enctype="multipart/form-data">
                                @csrf
                                @method('PUT')
                                
                                <!-- Profile Image -->
                                <div class="row mb-4">
                                    <div class="col-md-6">
                                        <label for="profile_image">{{ __('admin.legacy.profile_image_choose') }}</label>
                                        <input type="file" class="form-control" id="profile_image" name="profile_image" accept="image/*">
                                        <small class="text-muted">{{ __('admin.legacy.profile_image_formats') }}</small>
                                    </div>
                                    <div class="col-md-6">
                                        <div id="image-preview-container" class="text-center">
                                            <label id="current-image-label">
                                                @if($customer->profil_image)
                                                    {{ __('admin.legacy.profile_image_current') }}
                                                @else
                                                    {{ __('admin.legacy.profile_image_preview') }}
                                                @endif
                                            </label>
                                            <div class="text-center mt-2">
                                                @if($customer->profil_image)
                                                    <img id="profile_preview" 
                                                         src="{{ guide_profile_photo_url($customer) }}" 
                                                         alt="{{ __('admin.legacy.profile_image') }}" class="img-thumbnail" style="max-height: 120px; max-width: 120px;">
                                                @else
                                                    <div id="profile_preview" class="d-inline-block p-3 border rounded" style="color: #6c757d;">
                                                        <svg width="60" height="60" viewBox="0 0 24 24" fill="currentColor">
                                                            <path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/>
                                                        </svg>
                                                        <p class="mt-1 mb-0 small">{{ __('admin.legacy.no_image') }}</p>
                                                    </div>
                                                @endif
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Personal Information -->
                                <div class="row">
                                    <div class="col-lg-4 col-md-12">
                                        <div class="form-group">
                                            <label for="firstname">{{ __('admin.legacy.firstname') }}<span style="color: #e8604c">*</span></label>
                                            <input type="text" class="form-control" id="firstname" name="firstname"
                                                   placeholder="{{ __('admin.legacy.firstname') }}" value="{{ $customer->firstname }}" required>
                                        </div>
                                    </div>
                                    <div class="col-lg-4 col-md-12">
                                        <div class="form-group">
                                            <label for="lastname">{{ __('admin.legacy.lastname') }}<span style="color: #e8604c">*</span></label>
                                            <input type="text" class="form-control" id="lastname" name="lastname"
                                                   placeholder="{{ __('admin.legacy.lastname') }}" value="{{ $customer->lastname }}" required>
                                        </div>
                                    </div>
                                    <div class="col-lg-4 col-md-12">
                                        <div class="form-group">
                                            <label for="birthday">{{ __('admin.legacy.birthday') }}</label>
                                            <input type="date" class="form-control" id="birthday" name="information[birthday]"
                                                   placeholder="{{ __('admin.legacy.birthday') }}" value="{{ $customer->information?->birthday?->format('Y-m-d') ?? '' }}">
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Address -->
                                <div class="row">
                                    <div class="form-group col-md-4">
                                        <label for="address">{{ __('admin.legacy.street') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="address" placeholder="{{ __('admin.legacy.street') }}" required
                                               name="information[address]" value="{{$customer->information?->address ?? ''}}">
                                    </div>
                                    <div class="form-group col-md-2">
                                        <label for="address_number">{{ __('admin.legacy.house_number') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="address_number" placeholder="{{ __('admin.legacy.house_number') }}"
                                               name="information[address_number]"
                                               value="{{$customer->information?->address_number ?? ''}}" required>
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label for="email">{{ __('admin.legacy.email') }}<span style="color: #e8604c">*</span></label>
                                        <input type="email" class="form-control" id="email" name="email" placeholder="{{ __('admin.legacy.email') }}"
                                               value="{{$customer->email ?? ''}}" required>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="form-group col-md-4">
                                        <label for="postal">{{ __('admin.legacy.postal') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="postal" name="information[postal]" placeholder="{{ __('admin.legacy.postal') }}"
                                               value="{{$customer->information?->postal ?? ''}}" required>
                                    </div>
                                    <div class="form-group col-md-4">
                                        <label for="city">{{ __('admin.legacy.city') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="city" name="information[city]" placeholder="{{ __('admin.legacy.city') }}"
                                               value="{{$customer->information?->city ?? ''}}" required>
                                    </div>
                                    <div class="form-group col-md-4">
                                        <label for="phone">{{ __('admin.legacy.phone') }}<span style="color: #e8604c">*</span></label>
                                        <input type="text" class="form-control" id="phone" name="information[phone]" placeholder="{{ __('admin.legacy.phone') }}"
                                               value="{{$customer->information?->phone ?? ''}}" required>
                                    </div>
                                </div>
                                
                                <!-- Language and Tax ID -->
                                <div class="row">
                                    <div class="form-group col-md-6">
                                        <label for="language">{{ __('admin.legacy.language') }}<span style="color: #e8604c">*</span></label>
                                        <select class="form-control" id="language" name="language" required>
                                            <option value="Deutsch" {{ $customer->language == 'Deutsch' ? 'selected' : '' }}>{{ __('admin.legacy.german') }}</option>
                                            <option value="English" {{ $customer->language == 'English' ? 'selected' : '' }}>{{ __('admin.legacy.english') }}</option>
                                        </select>
                                    </div>
                                    <div class="form-group col-md-6">
                                        <label for="tax_id">{{ __('admin.legacy.vat_id') }}</label>
                                        <input type="text" class="form-control" id="tax_id" name="tax_id" placeholder="{{ __('admin.legacy.vat_id') }}"
                                               value="{{$customer->tax_id}}">
                                        <small class="text-muted">{{ __('admin.legacy.vat_id_hint') }}</small>
                                    </div>
                                </div>
                                
                                <!-- Languages and About -->
                                <div class="row">
                                    <div class="form-group col-md-12">
                                        <label for="languages">{{ __('admin.legacy.languages') }}</label>
                                        <input type="text" class="form-control" id="languages" name="information[languages]" 
                                               placeholder="{{ __('admin.legacy.languages_placeholder') }}" value="{{$customer->information?->languages ?? ''}}">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="form-group col-md-12">
                                        <label for="about_me">{{ __('admin.legacy.about_me') }}</label>
                                        <textarea class="form-control" id="about_me" name="information[about_me]" rows="4" 
                                                  placeholder="{{ __('admin.legacy.about_me_placeholder') }}">{{$customer->information?->about_me ?? ''}}</textarea>
                                    </div>
                                </div>
                                
                                <!-- Fishing Interests -->
                                <div class="row">
                                    <div class="form-group col-md-12">
                                        <label for="favorite_fish">{{ __('admin.legacy.favorite_fish') }}</label>
                                        <input type="text" class="form-control" id="favorite_fish" name="information[favorite_fish]" 
                                               placeholder="{{ __('admin.legacy.favorite_fish_placeholder') }}" value="{{$customer->information?->favorite_fish ?? ''}}">
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="form-group col-md-12">
                                        <label for="fishing_experience">{{ __('admin.legacy.fishing_experience') }}</label>
                                        <input type="text" class="form-control" id="fishing_experience" name="information[fishing_start_year]" 
                                               placeholder="{{ __('admin.legacy.fishing_experience_placeholder') }}" value="{{$customer->information?->fishing_start_year ?? ''}}">
                                    </div>
                                </div>
                                
                                <!-- Payment Methods -->
                                <div class="row mt-4">
                                    <div class="col-md-12">
                                        <h4>{{ __('admin.legacy.payment_methods') }}</h4>
                                        <p class="text-muted">{{ __('admin.legacy.payment_methods_hint') }}</p>
                                    </div>
                                </div>
                                
                                <div class="row">
                                    <div class="col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="bar_allowed" name="bar_allowed" value="1" 
                                                  {{ $customer->bar_allowed ? 'checked' : '' }}>
                                            <label class="form-check-label" for="bar_allowed">{{ __('admin.legacy.cash_on_site') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="banktransfer_allowed" name="banktransfer_allowed" value="1" 
                                                  {{ $customer->banktransfer_allowed ? 'checked' : '' }}>
                                            <label class="form-check-label" for="banktransfer_allowed">{{ __('admin.legacy.bank_transfer') }}</label>
                                        </div>
                                    </div>
                                    <div class="col-md-4">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" id="paypal_allowed" name="paypal_allowed" value="1" 
                                                  {{ $customer->paypal_allowed ? 'checked' : '' }}>
                                            <label class="form-check-label" for="paypal_allowed">{{ __('admin.legacy.paypal') }}</label>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Bank Details -->
                                <div class="row mt-3" id="banktransfer_details" style="{{ $customer->banktransfer_allowed ? '' : 'display: none;' }}">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label for="banktransferdetails">{{ __('admin.legacy.bank_details') }}</label>
                                            <textarea class="form-control" id="banktransferdetails" name="banktransferdetails" rows="3" 
                                                     placeholder="{{ __('admin.legacy.bank_details_placeholder') }}">{{ $customer->banktransferdetails ?? '' }}</textarea>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- PayPal Details -->
                                <div class="row mt-3" id="paypal_details" style="{{ $customer->paypal_allowed ? '' : 'display: none;' }}">
                                    <div class="col-md-12">
                                        <div class="form-group">
                                            <label for="paypaldetails">{{ __('admin.legacy.paypal_details') }}</label>
                                            <textarea class="form-control" id="paypaldetails" name="paypaldetails" rows="3" 
                                                     placeholder="{{ __('admin.legacy.paypal_placeholder') }}">{{ $customer->paypaldetails ?? '' }}</textarea>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="card-footer text-end">
                                    <button type="submit" class="btn btn-success my-1">{{ __('admin.legacy.save') }}</button>
                                    <a href="{{ route('admin.customers.index') }}" class="btn btn-danger my-1">{{ __('admin.legacy.cancel') }}</a>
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

@section('scripts')
<script>
    $(document).ready(function() {
        // Toggle bank transfer details visibility
        $('#banktransfer_allowed').change(function() {
            if($(this).is(':checked')) {
                $('#banktransfer_details').show();
            } else {
                $('#banktransfer_details').hide();
            }
        });
        
        // Toggle PayPal details visibility
        $('#paypal_allowed').change(function() {
            if($(this).is(':checked')) {
                $('#paypal_details').show();
            } else {
                $('#paypal_details').hide();
            }
        });
        
        // Image preview functionality
        $('#profile_image').change(function(e) {
            const file = e.target.files[0];
            if (file) {
                // Validate file type
                const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif'];
                if (!validTypes.includes(file.type)) {
                    alert(@json(__('admin.legacy.invalid_image')));
                    this.value = '';
                    return;
                }
                
                // Validate file size (2MB = 2 * 1024 * 1024 bytes)
                if (file.size > 2 * 1024 * 1024) {
                    alert(@json(__('admin.legacy.image_too_large')));
                    this.value = '';
                    return;
                }
                
                // Create preview
                const reader = new FileReader();
                reader.onload = function(e) {
                    // Update the label
                    $('#current-image-label').text(@json(__('admin.legacy.profile_image_new_preview')));
                    
                    // Replace the preview content
                    $('#profile_preview').replaceWith('<img id="profile_preview" src="' + e.target.result + '" alt="{{ __('admin.legacy.profile_image') }}" class="img-thumbnail" style="max-height: 120px; max-width: 120px;">');
                };
                reader.readAsDataURL(file);
            } else {
                // Reset to original image if no file selected
                @if($customer->profil_image)
                    $('#current-image-label').text(@json(__('admin.legacy.profile_image_current')));
                    $('#profile_preview').replaceWith('<img id="profile_preview" src="{{ guide_profile_photo_url($customer) }}" alt="{{ __('admin.legacy.profile_image') }}" class="img-thumbnail" style="max-height: 120px; max-width: 120px;">');
                @else
                    $('#current-image-label').text(@json(__('admin.legacy.profile_image_preview')));
                    $('#profile_preview').replaceWith('<div id="profile_preview" class="d-inline-block p-3 border rounded" style="color: #6c757d;"><svg width="60" height="60" viewBox="0 0 24 24" fill="currentColor"><path d="M12 12c2.21 0 4-1.79 4-4s-1.79-4-4-4-4 1.79-4 4 1.79 4 4 4zm0 2c-2.67 0-8 1.34-8 4v2h16v-2c0-2.66-5.33-4-8-4z"/></svg><p class="mt-1 mb-0 small">{{ __('admin.legacy.no_image') }}</p></div>');
                @endif
            }
        });
    });
</script>
@endsection
