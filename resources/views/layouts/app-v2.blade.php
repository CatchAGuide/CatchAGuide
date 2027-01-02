@use('App\Support\SitePrimaryNav')
<!DOCTYPE html>
<html lang="{{app()->getLocale()}}">

<head>
    <meta charset="UTF-8"/>
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover"/>
    <meta name="theme-color" content="#ffffff">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/images/favicon.png') }}">
    <link rel="apple-touch-icon" href="{{ asset('assets/images/favicon.png') }}">

    @include('layouts.partials.tag-manager-head')

    <!-- Canonical URL to prevent duplicate content -->
    @inject('paginationSeo', 'App\Services\Seo\PaginationSeo')
    @hasSection('canonical')
        @yield('canonical')
    @else
        <link rel="canonical" href="{{ $paginationSeo->canonicalUrl(request()) }}" />
    @endif
    @include('components.seo.hreflang')
    {{-- JSON-LD pushed by pages/partials via @push('structured_data') (components.seo.json-ld). --}}
    @stack('structured_data')
    @hasSection('meta_robots')
        @yield('meta_robots')
    @else
        <meta name="robots" content="INDEX,FOLLOW" >
    @endif
    <meta name="keywords" content="online catch guide" >
    <link rel="alternate" type="application/json" href="{{ url('/api/catalog/trips') }}" />

    @php
        $orgJsonLd = [
            '@context' => 'https://schema.org',
            '@type' => 'Organization',
            'name' => config('app.name', 'Catch a Guide'),
            'url' => url('/'),
            'logo' => asset('assets/images/logo/CatchAGuide2_Logo_PNG.png'),
            'sameAs' => [
                'https://www.facebook.com/CatchAGuide',
                'https://www.instagram.com/catchaguide_official/',
            ],
            'contactPoint' => [
                [
                    '@type' => 'ContactPoint',
                    'contactType' => 'customer support',
                    'email' => 'contact@catchaguide.com',
                    'telephone' => '+49 ' . config('cag.contact_num'),
                    'availableLanguage' => ['en', 'de'],
                ],
            ],
        ];
    @endphp
    <script type="application/ld+json">
        {!! json_encode($orgJsonLd, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE) !!}
    </script>

    @include('components.seo.head-meta', ['appNameOnAttributes' => false, 'appNameOnGuidings' => false, 'appNameElsewhere' => false])

    <!-- favicons Icons -->
    {{-- @if(app()->getLocale() == 'en')
        <link rel="apple-touch-icon" sizes="180x180" href="https://catchaguide.com/assets/images/favicon.png"/>
        <link rel="icon" type="image/png" sizes="32x32" href="https://catchaguide.com/assets/images/favicon.png"/>
        <link rel="icon" type="image/png" sizes="16x16" href="https://catchaguide.com/assets/images/favicon.png"/>
        <link rel="icon" type="image/png" sizes="48x48" href="https://catchaguide.com/assets/images/favicon.png"/>
    @else --}}
        <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('assets/images/favicon.png') }}"/>
        <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('assets/images/favicon.png') }}"/>
        <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('assets/images/favicon.png') }}"/>
        <link rel="icon" type="image/png" sizes="48x48" href="{{ asset('assets/images/favicon.png') }}"/>

    {{-- @endif --}}
  
    <!-- HTML TAGS -->

    <link rel="stylesheet" href="{{ asset('assets/css/select2.min.css') }}" />
    @yield('share_tags')
    @yield('custom_style')
    <style>
        .header {
            margin-bottom: 5rem;
            padding-bottom: 45px!important;
        }
        #global-search {
            /* padding: 10px; */
        }
        #global-search input,
        #global-search select,
        #global-search button {
            border:2px solid #E8604C!important;
        }
        #global-search .fa {
            color: #E8604C !important;
        }

        #global-search .myselect2{
            border:2px solid #E8604C !important;
            padding:2px 0px;
            border-width: 2px !important;
            height: 40px;
        }
        #global-search .myselect2 li.select2-selection__choice{
                background-color: #313041 !important;
                color: #fff !important;
                border: 0 !important;
                font-size:14px;
                vertical-align: middle !important;
                margin-top:0 !important;
             
        }
        #global-search .myselect2 button.select2-selection__choice__remove{
            border: 0 !important;
            color: #fff !important;
        }
        #global-search .select2-selection{
            height: 36px;
        }
        /*#global-search .myselect2 .select2-container {
            padding-top: 5px !important;
        }*/
        #global-search .myselect2 .selection {
            line-height: 17px;
        }
        .new-filter-btn{
            background-color:#E8604C!important;
            color:#fff!important;
        }
        .new-filter-btn:hover{
            background-color:#313041!important;
        }

        /*#mobileherofilter .new-filter-btn{
            background-color:#E8604C;
            color:#fff;
        }
        #mobileherofilter .new-filter-btn:hover{
            background-color:#313041;
        }*/
        .header-login-link,
        .header-signup-link {
            color:#000!important;
        }
        #bs-select-1 {
            overflow: hidden;
        }
        .language-wrapper form div.dropdown button.dropdown-toggle {
            border: none;
        }
        .bootstrap-select .dropdown-menu {
            left: -25px!important;
        }
    </style>

    @include('layouts.includes.styles')

</head>

<body @class(['has-cag-bottom-nav' => SitePrimaryNav::usesLayoutBottomNav()])>

  
<!-- /.preloader -->
<div class="page-wrapper">

    {{-- Overlay catalog pages include site-nav in content; everything else gets the solid layout header. --}}
    @include('layouts.partials.site-chrome')

    @yield('content')

    @include('layouts.partials.footer')

</div><!-- /.page-wrapper -->

@include('layouts.partials.site-bottom-nav')


<div class="mobile-nav__wrapper">
    <div class="mobile-nav__overlay mobile-nav__toggler"></div>
    <!-- /.mobile-nav__overlay -->
    <div class="mobile-nav__content">
        <span class="mobile-nav__close mobile-nav__toggler"><i class="fa fa-times"></i></span>

        <div class="logo-box">
            <!-- <a href="{{ route('welcome') }}" aria-label="logo image"><img src="{{ asset('assets/images/logo/CatchAGuide_Logo_PNG.png') }}" width="155" alt=""/></a> -->
        </div>
        <!-- /.logo-box -->
        <div class="mobile-nav__container"></div>
        <!-- /.mobile-nav__container -->

        <ul class="mobile-nav__contact list-unstyled">
            <li>
                <i class="fa fa-envelope"></i>
                <a href="mailto:contact@catchaguide.com">contact@catchaguide.com</a>
            </li>
            <li>
                <i class="fa fa-phone-alt"></i>
                <a href="tel:+49{{config('cag.contact_num')}}">+49 (0) {{config('cag.contact_num')}}</a>
            </li>
        </ul><!-- /.mobile-nav__contact -->
        <div class="mobile-nav__top">
            <div class="mobile-nav__social">
                <a href="https://www.facebook.com/CatchAGuide" class="fab fa-facebook-square"></a>
                <a href="https://wa.me/+49{{config('cag.contact_num')}}" class="fab fa-whatsapp"></a>
                <a href="https://www.instagram.com/catchaguide_official/" class="fab fa-instagram"></a>
                <div class="language-wrapper">
                    <form action="{{ route('language.switch') }}" method="POST">
                        @csrf
                        <select name="language" class="selectpicker" data-width="fit" onchange="this.form.submit()">
                            @foreach (config('app.locales') as $key => $locale)
                            <option  value="{{ $locale }}" data-content='<span class="fi fi-{{$key}}"></span>' {{ app()->getLocale() == $locale ? 'selected' : '' }}></option>
                            @endforeach
                        </select>        
                    </form>
                </div>
            </div><!-- /.mobile-nav__social -->
        </div><!-- /.mobile-nav__top -->

    </div>
    <!-- /.mobile-nav__content -->
</div>
<!-- /.mobile-nav__wrapper -->

<div class="search-popup">
    <div class="search-popup__overlay search-toggler"></div>
    <!-- /.search-popup__overlay -->
    <div class="search-popup__content">
        <form action="#">
            <label for="search" class="sr-only">search here</label><!-- /.sr-only -->
            <input type="text" id="search" placeholder="Search Here..."/>
            <button type="submit" aria-label="search submit" class="thm-btn">
                <i class="icon-magnifying-glass"></i>
            </button>
        </form>
    </div>
    <!-- /.search-popup__content -->
</div>
<!-- /.search-popup -->

@include('layouts.partials.cookie-consent')



<!-- Modal -->
<div class="modal fade" id="guideapplicationmodal" tabindex="-1" aria-labelledby="guideapplicationmodalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <div class="row">
                    <button type="button" class="btn-close" style="padding-right: 40px; padding-bottom: 20px"
                            data-bs-dismiss="modal" aria-label="Close"></button>
                    <h4 class="modal-title" id="exampleModalLabel">@lang('message.modal-title')</h4>
                    <p>@lang('message.modal-message')
                    </p>
                </div>

            </div>
            <form action="{{route('guide')}}" method="post">
                @csrf

                <div class="modal-body">
                    <div class="row">
                        <div class="col-lg-12 col-md-12 px-5">
                            <div class="form-group ">
                                <label for="firstname"><b>@lang('modal-firstname')</b></label>
                                <input type="text" class="form-control" id="firstname" name="firstname"
                                       placeholder="Vorname">
                            </div>
                        </div>
                        <div class="col-lg-12 col-md-12 px-5">
                            <div class="form-group">
                                <label for="lastname"><b>@lang('modal-lastname')</b></label>
                                <input type="text" class="form-control" id="lastname" name="lastname"
                                       placeholder="Nachname">
                            </div>
                        </div>
                        <div class="col-lg-12 col-md-12 px-5">
                            <div class="form-group">
                                <label for="email"><b>Email</b></label>
                                <input type="email" class="form-control" id="email" name="email" placeholder="Email">
                            </div>
                        </div>
                        <div class="col-lg-12 col-md-12 px-5">
                            <div class="form-group">
                                <label for="country"><b>Land</b></label>
                                <input type="text" class="form-control" id="country" name="country" placeholder="Land">
                            </div>
                        </div>
                        <div class="col-lg-12 col-md-12 mb-4 px-5">
                            <div class="form-group">
                                <label for="state"><b>Bundesland</b></label>
                                <select name="state" id="state" class="form-control">
                                    <option value="Bitte auswählen">Bitte auswählen</option>
                                    <option value="Schleswig-Holstein">Schleswig-Holstein</option>
                                    <option value="Hamburg">Hamburg</option>
                                    <option value="Niedersachsen">Niedersachsen</option>
                                    <option value="Bremen">Bremen</option>
                                    <option value="Nordrhein-Westfalen">Nordrhein-Westfalen</option>
                                    <option value="Hessen">Hessen</option>
                                    <option value="Rheinland-Pfalz">Rheinland-Pfalz</option>
                                    <option value="Baden-Württemberg">Baden-Württemberg</option>
                                    <option value="Bayern">Bayern</option>
                                    <option value="Saarland ">Saarland</option>
                                    <option value="Berlin ">Berlin</option>
                                    <option value="Brandenburg ">Brandenburg</option>
                                    <option value="Mecklenburg-Vorpommern">Mecklenburg-Vorpommern</option>
                                    <option value="Sachsen">Sachsen</option>
                                    <option value="Sachsen-Anhalt">Sachsen-Anhalt</option>
                                    <option value="Thüringen">Thüringen</option>
                                </select>
                            </div>

                        </div>
                    </div>

                    <div class="modal-footer">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" value="" id="defaultCheck1" required>
                            <label class="form-check-label" for="defaultCheck1" >
                                <a href="{{route('law.data-protection')}}">@lang('message.privacy-policy') </a> @lang('message.and') <a
                                    href="{{route('law.agb')}}">@lang('message.terms')</a>
                            </label>
                        </div>
                        <button type="submit" class="thm-btn">Senden</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@include('layouts.includes.scripts')
@include('layouts.partials.changePassword')
<script>
    if ("geolocation" in navigator) {
        navigator.geolocation.getCurrentPosition(function (position) {
            const latitude = position.coords.latitude;
            const longitude = position.coords.longitude;
    
            // Send the location data to your Laravel controller
            $.ajaxSetup({
                headers: {
                    'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content')
                }
            });
            $.ajax({
                type: "POST",
                url: "{{ route('user.location') }}", // Use the named route
                data: { latitude: latitude, longitude: longitude },
                success: function (response) {
                    console.log("Location data sent successfully.");
                    // Handle the nearest listings data here
                    $('#nearest-listing').removeClass('d-none');
                    displayNearestListings(response);
                },
                error: function (error) {
                    console.error("Error sending location data: " + error.statusText);
                },
            });
        });
    } else {
        console.error("Geolocation is not available in this browser.");
    }
    function displayNearestListings(nearestListings) {
    const listingsContainer = document.getElementById("nearest-listings-container");

    // Check if the container element exists
    if (listingsContainer) {
        const listingCarousel = document.createElement("div");
        @if($agent->ismobile())
        listingCarousel.className = "new-custom-owl owl-carousel owl-theme";
        @else
        listingCarousel.className = "custom-owl owl-carousel owl-theme";
        @endif
        listingsContainer.appendChild(listingCarousel);

        nearestListings.forEach(function (listing) {
            const listingElement = document.createElement("div");
            listingElement.className = "item";

            const listingCard = document.createElement("div");
            listingCard.className = "card";
            listingCard.style.minHeight = "340px";

            const imgElement = document.createElement("img");
            imgElement.src = listing.image_url;
            imgElement.className = "card-img-top";

            const cardBody = document.createElement("div");
            cardBody.className = "card-body";

            const h5 = document.createElement("h5");
            h5.className = "crop-text-2 card-title h6";
            h5.textContent = listing.title;

            const location = document.createElement("small");
            location.className = "crop-text-1 small-text";
            location.textContent = listing.location;

            const pricewrapper = document.createElement("small");
            pricewrapper.className = "fw-bold";
            pricewrapper.textContent = "@lang('message.from') ";

            const price = document.createElement("span");
            price.className = "color-primary";
            price.textContent = listing.price +'€';


            listingCarousel.appendChild(listingElement);
            listingElement.appendChild(listingCard);
            listingCard.appendChild(imgElement);
            listingCard.appendChild(cardBody);
            cardBody.appendChild(h5);
            cardBody.appendChild(location);
            cardBody.appendChild(pricewrapper);
            pricewrapper.appendChild(price);
        });

        // Initialize Owl Carousel after all the items are added
        @if($agent->ismobile())
        $(listingCarousel).owlCarousel({
            center:true,
            items: 1,
            margin: 10,
            loop:false,
            nav:false,
            dots: false,
            stagePadding: 50,
            responsive: {
                0: {
                    items: 1
                },
                600: {
                    items: 3
                },
                1000: {
                    items: 4
                }
            }
        });
        @else

        $(listingCarousel).owlCarousel({
            loop: true,
            margin: 30,
            nav: false,
            smartSpeed: 500,
            autoHeight: false,
            autoplay: true,
            dots: false,
            autoplayTimeout: 10000,
            
            responsive: {
                0: {
                    items: 1
                },
                600: {
                    items: 3
                },
                1000: {
                    items: 4
                }
            }
        });
        @endif
    }
}
    
</script>


</body>

</html>
