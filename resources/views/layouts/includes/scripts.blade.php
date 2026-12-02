<script src="{{ asset('assets/js/jquery.min.js') }}"></script>
<script src="{{ asset('assets/vendors/bootstrap/js/bootstrap.bundle.min.js') }}"></script>
<script src="{{ asset('assets/js/password-toggle.js') }}"></script>
<script src="{{ asset('assets/vendors/jarallax/jarallax.min.js') }}"></script>
<script src="{{ asset('assets/vendors/jquery-ajaxchimp/jquery.ajaxchimp.min.js') }}"></script>
<script src="{{ asset('assets/vendors/jquery-appear/jquery.appear.min.js') }}"></script>
<script src="{{ asset('assets/vendors/jquery-circle-progress/jquery.circle-progress.min.js') }}"></script>
<script src="{{ asset('assets/vendors/jquery-magnific-popup/jquery.magnific-popup.min.js') }}"></script>
<script src="{{ asset('assets/vendors/jquery-validate/jquery.validate.min.js') }}"></script>
<script src="{{ asset('assets/vendors/nouislider/nouislider.min.js') }}"></script>
{{-- <script src="{{ asset('assets/vendors/odometer/odometer.min.js') }}"></script> --}}
<script src="{{ asset('assets/vendors/swiper/swiper.min.js') }}"></script>
<script src="{{ asset('assets/vendors/tiny-slider/tiny-slider.min.js') }}"></script>
<script src="{{ asset('assets/vendors/wnumb/wNumb.min.js') }}"></script>
<script src="{{ asset('assets/vendors/wow/wow.js') }}"></script>
<script src="{{ asset('assets/vendors/isotope/isotope.js') }}"></script>
<script src="{{ asset('assets/vendors/countdown/countdown.min.js') }}"></script>
<script src="{{ asset('assets/vendors/owl-carousel/owl.carousel.min.js') }}"></script>
<script src="{{ asset('assets/vendors/twentytwenty/twentytwenty.js') }}"></script>
<script src="{{ asset('assets/vendors/twentytwenty/jquery.event.move.js') }}"></script>
<script src="{{ asset('assets/vendors/bxslider/jquery.bxslider.min.js') }}"></script>
<script src="{{ asset('assets/vendors/bootstrap-select/js/bootstrap-select.min.js') }}"></script>
<script src="{{ asset('assets/vendors/vegas/vegas.min.js') }}"></script>
<script src="{{ asset('assets/vendors/jquery-ui/jquery-ui.js') }}"></script>
<script src="{{ asset('assets/vendors/timepicker/timePicker.js') }}"></script>
<script src="{{ asset('assets/vendors/litepicker/litepicker.js') }}"></script>
<script src="{{ asset('assets/vendors/moment/moment.min.js') }}"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.1/main.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.1/locales-all.min.js"></script>
<script src="{{ asset('assets/vendors/bootstrap-star-rating/js/star-rating.min.js') }}" type="text/javascript"></script>
<script src="{{ asset('assets/vendors/bootstrap-star-rating/themes/krajee-svg/theme.js') }}"></script>
<script src="{{ asset('assets/vendors/toastr/toastr.min.js') }}"></script>
<script src="{{ asset('assets/js/select2.min.js') }}"></script>
<script src="{{ asset('assets/vendors/tagify/tagify.min.js') }}"></script>
<script src="{{ asset('assets/vendors/cropperjs/cropper.min.js') }}"></script>
<script src="{{ asset('assets/vendors/masonry/masonry.pkgd.min.js') }}" async></script>

<script>
    window.CAG_MAPS_CONFIG = window.CAG_MAPS_CONFIG || {
        tileUrl: @json(config('services.maps.tile_url')),
        attribution: @json(config('services.maps.attribution')),
        defaultCenter: {
            lat: {{ (float) config('services.maps.default_center.lat') }},
            lng: {{ (float) config('services.maps.default_center.lng') }}
        },
        defaultZoom: {{ (int) config('services.maps.default_zoom') }},
        googleMapsApiKey: @json(config('services.google_maps.api_key'))
    };
</script>
@if(empty(config('services.google_maps.api_key')))
<script>console.error('GOOGLE_MAPS_API_KEY is not set — Places Autocomplete will not work.');</script>
@endif
<script src="{{ mix('js/places.js') }}" defer></script>

<script>
    @if(Session::has('message'))
        toastr.options =
        
        {
            "closeButton" : true,
            "progressBar" : true
        }
    toastr.success("{{ session('message') }}");
    @endif

        @if(Session::has('error'))
        toastr.options =
        {
            "closeButton" : true,
            "progressBar" : true
        }
    toastr.error("{{ session('error') }}");
    @endif

        @if(Session::has('info'))
        toastr.options =
        {
            "closeButton" : true,
            "progressBar" : true
        }
    toastr.info("{{ session('info') }}");
    @endif

        @if(Session::has('warning'))
        toastr.options =
        {
            "closeButton" : true,
            "progressBar" : true
        }
    toastr.warning("{{ session('warning') }}");
    @endif
</script>

<!-- template js -->
<script src="{{ asset('assets/js/tevily.js') }}"></script>
<script type="module" src="{{ mix('js/app.js') }}"></script>
<script>
    function changeGuestCount(type, value) {
        var input = document.getElementById(type);
        var currentValue = parseInt(input.value);
        var newValue = currentValue + value;

        if (newValue >= 0) {
            input.value = newValue;
            updateGuestText();
        }
    }

    function updateGuestText() {
        var adults = document.getElementById('adults').value;
        var children = document.getElementById('children').value;
        var text = adults + " adult" + (adults > 1 ? "s" : "") + " • " + children + " child" + (children > 1 ? "ren" : "");
        document.getElementById('guestDropdown').innerText = text;
    }
</script>
@livewireScripts
@yield('js_after')
@stack('js_push')

<script>
    // asdffff
     var selectTarget = $('#home_target_fish');
      $("#home_target_fish").select2({
        multiple: true,
        placeholder: '@lang('message.target-fish')',
        width: 'resolve', // need to override the changed default
    });

    @foreach($alltargets as $target)
        var targetname = '{{$target->name}}';

        @if(app()->getLocale() == 'en')
        targetname = '{{$target->name_en}}'
        @endif

        var targetOption = new Option(targetname, '{{ $target->id }}');

        selectTarget.append(targetOption);

        @if(request()->get('target_fish'))
            @if(in_array($target->id, request()->get('target_fish')))
            $(targetOption).prop('selected', true);
            @endif
        @endif


    @endforeach
  
    // Trigger change event to update Select2 display
    selectTarget.trigger('change');
</script>
<script>
    const guidingSearchPlaceLogUrl = @json(route('guidings.search-place-log.store'));

    function postGuidingSearchPlaceLog(place, config, MapsManager) {
        const token = document.querySelector('meta[name="csrf-token"]')?.content;
        if (!token || !MapsManager || typeof MapsManager.extractLocationData !== 'function') {
            return;
        }
        let locationData;
        try {
            locationData = MapsManager.extractLocationData(place);
        } catch (e) {
            return;
        }
        const inputEl = typeof config.input === 'string' ? document.getElementById(config.input) : config.input;
        const payload = {
            place_query: (place && place.name) || (inputEl && inputEl.value) || null,
            place_id: place.place_id || null,
            formatted_address: place.formatted_address || null,
            latitude: locationData.lat,
            longitude: locationData.lng,
            city: locationData.city || null,
            country: locationData.country || null,
            region: locationData.region || null,
            postal_code: locationData.postal_code || null,
            country_short: locationData.country_short || null,
            region_short: locationData.region_short || null,
            place_types: place.types || [],
            browser_language: typeof navigator !== 'undefined' ? navigator.language : null,
            browser_languages: typeof navigator !== 'undefined' && Array.isArray(navigator.languages) ? navigator.languages.slice(0, 20) : null,
            source_input_id: typeof config.input === 'string' ? config.input : null,
            context: 'guiding_navbar'
        };

        fetch(guidingSearchPlaceLogUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': token,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(payload),
            keepalive: true
        }).catch(function () {});
    }

    const searchModalPlaceConfig = {
        input: 'searchPlace',
        lat: 'LocationLat',
        lng: 'LocationLng',
        city: 'LocationCity',
        country: 'LocationCountry',
        region: 'LocationRegion'
    };

    const searchInputsOnLoad = [
        { input: 'searchPlaceMobile', lat: 'LocationLatMobile', lng: 'LocationLngMobile', city: 'LocationCityMobile', country: 'LocationCountryMobile', region: 'LocationRegionMobile' },
        { input: 'searchPlaceDesktop', lat: 'LocationLatDesktop', lng: 'LocationLngDesktop', city: 'LocationCityDesktop', country: 'LocationCountryDesktop', region: 'LocationRegionDesktop' },
        { input: 'searchPlaceHeaderDesktop', lat: 'LocationLatHeaderDesktop', lng: 'LocationLngHeaderDesktop', city: 'LocationCityHeaderDesktop', country: 'LocationCountryHeaderDesktop', region: 'LocationRegionHeaderDesktop' },
        { input: 'searchPlaceShortDesktop', lat: 'LocationLatShortDesktop', lng: 'LocationLngShortDesktop', city: 'LocationCityShortDesktop', country: 'LocationCountryShortDesktop', region: 'LocationRegionShortDesktop' },
        { input: 'homeHeroSearchPlace', lat: 'LocationLatHomeHero', lng: 'LocationLngHomeHero', city: 'LocationCityHomeHero', country: 'LocationCountryHomeHero', region: 'LocationRegionHomeHero' },
        { input: 'offersCatalogSearchPlace', lat: 'LocationLatOffersCatalog', lng: 'LocationLngOffersCatalog', city: 'LocationCityOffersCatalog', country: 'LocationCountryOffersCatalog', region: 'LocationRegionOffersCatalog' },
        { input: 'guidingsCatalogSearchPlace', lat: 'LocationLatGuidingsCatalog', lng: 'LocationLngGuidingsCatalog', city: 'LocationCityGuidingsCatalog', country: 'LocationCountryGuidingsCatalog', region: 'LocationRegionGuidingsCatalog' },
        { input: 'categoryHeroSearchPlace', lat: 'LocationLatCategoryHero', lng: 'LocationLngCategoryHero', city: 'LocationCityCategoryHero', country: 'LocationCountryCategoryHero', region: 'LocationRegionCategoryHero' },
        { input: 'sitePageSearchPlace', lat: 'LocationLatSitePage', lng: 'LocationLngSitePage', city: 'LocationCitySitePage', country: 'LocationCountrySitePage', region: 'LocationRegionSitePage' },
        { input: 'voucherLandingSearchPlace', lat: 'LocationLatVoucherLanding', lng: 'LocationLngVoucherLanding', city: 'LocationCityVoucherLanding', country: 'LocationCountryVoucherLanding', region: 'LocationRegionVoucherLanding' }
    ];

    function initAutocompleteForConfig(MapsManager, config, callback) {
        if (!callback) {
            callback = function(place) {
                const locationData = MapsManager.extractLocationData(place);
                const inputEl = typeof config.input === 'string' ? document.getElementById(config.input) : config.input;
                const form = inputEl ? inputEl.closest('form') : null;
                const latInput = document.getElementById(config.lat);
                const lngInput = document.getElementById(config.lng);
                const cityInput = document.getElementById(config.city);
                const countryInput = document.getElementById(config.country);
                const regionInput = document.getElementById(config.region);
                if (latInput) latInput.value = locationData.lat;
                if (lngInput) lngInput.value = locationData.lng;
                if (cityInput) cityInput.value = locationData.city || '';
                if (countryInput) countryInput.value = locationData.country || '';
                if (regionInput) regionInput.value = locationData.region || '';
                if (form && typeof MapsManager.fillGeosearchFormFields === 'function') {
                    MapsManager.fillGeosearchFormFields(form, locationData, place);
                }
                document.dispatchEvent(new CustomEvent('cag:place-search-changed'));
                postGuidingSearchPlaceLog(place, config, MapsManager);
            };
        }
        MapsManager.initAutocomplete(config.input, callback);
    }

    var headerPlacesInited = false;
    function initializeGooglePlaces() {
        const MapsManager = window.GoogleMapsManager;
        if (!MapsManager) {
            console.warn('GoogleMapsManager not available – skipping autocomplete init.');
            return;
        }
        const ensure = MapsManager.ensurePlacesLoaded
            ? MapsManager.ensurePlacesLoaded()
            : (window.CAGPlaces ? window.CAGPlaces.ensureLoaded() : Promise.resolve());
        ensure.then(function () {
            searchInputsOnLoad.forEach(function(config) {
                initAutocompleteForConfig(MapsManager, config);
            });
            headerPlacesInited = true;
        }).catch(function () {});
    }

    window.__cagInitHeaderPlaces = function () {
        if (headerPlacesInited) return;
        initializeGooglePlaces();
    };

    var searchPlaceModalAutocompleteInited = false;
    function initializeSearchModalPlaces() {
        if (searchPlaceModalAutocompleteInited) return;
        const MapsManager = window.GoogleMapsManager;
        if (!MapsManager || !document.getElementById(searchModalPlaceConfig.input)) return;
        const ensure = MapsManager.ensurePlacesLoaded
            ? MapsManager.ensurePlacesLoaded()
            : (window.CAGPlaces ? window.CAGPlaces.ensureLoaded() : Promise.resolve());
        ensure.then(function () {
            searchPlaceModalAutocompleteInited = true;
            initAutocompleteForConfig(MapsManager, searchModalPlaceConfig);
        }).catch(function () {});
    }

    document.addEventListener('DOMContentLoaded', function() {
        const searchModal = document.getElementById('searchModal');
        if (searchModal) {
            searchModal.addEventListener('shown.bs.modal', function () {
                initializeSearchModalPlaces();
            });
        }
        ['mobileMenuModal'].forEach(function(modalId) {
            const modal = document.getElementById(modalId);
            if (modal) {
                modal.addEventListener('shown.bs.modal', function () {
                    window.__cagInitHeaderPlaces();
                });
            }
        });
    });
</script>

@if(\App\Support\BookingAssistantVisibility::shouldRenderWidget())
    <x-booking-assistant-widget />
@endif
@include('layouts.partials.favourite-hearts-script')
