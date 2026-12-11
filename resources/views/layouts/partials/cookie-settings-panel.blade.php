{{--
    Cookie on/off switches, used on /cookie-settings (pages.law.cookie-settings) and in Profile › Settings.
    The behaviour lives in layouts/partials/cookie-consent (it binds every [data-cookie-settings-panel]), and the
    popup stays closed on any page that shows this panel.
    A switch saves as soon as it is flipped, so the panel has no Save / Accept all buttons (Trello #1010).
    Statistics (GA4 + Microsoft Clarity, cookie accept_analytics) and Marketing (Google Ads) are opt-in switches,
    off until the visitor turns them on (see tag-manager-head; Clarity follows the same consent in GTM).
--}}
@php
    $cookieCategories = [
        ['key' => 'necessary', 'consent' => null],
        ['key' => 'statistics', 'consent' => 'analytics'],
        ['key' => 'marketing', 'consent' => 'marketing'],
    ];
    $panelId = 'cookie-panel-'.($panelKey ?? 'page');
@endphp
<div class="cag-cookie-panel" data-cookie-settings-panel>
    <div class="cag-cookie__categories">
        @foreach ($cookieCategories as $category)
            @php($inputId = $panelId.'-'.$category['key'])
            <div class="cag-cookie__category">
                <div class="cag-cookie__category-head">
                    <label class="cag-cookie__category-name" for="{{ $inputId }}">@lang('cookie.'.$category['key'])</label>
                    @if ($category['consent'])
                        <input class="cag-cookie__switch" type="checkbox" role="switch" id="{{ $inputId }}" data-cookie-consent="{{ $category['consent'] }}">
                    @else
                        <span class="cag-cookie__always-on">@lang('cookie.always-on')</span>
                        <input class="cag-cookie__switch" type="checkbox" role="switch" id="{{ $inputId }}" checked disabled>
                    @endif
                </div>
                <p class="cag-cookie__category-text">@lang('cookie.'.$category['key'].'-msg')</p>
                <ul class="cag-cookie__tags">
                    @foreach (explode('|', __('cookie.'.$category['key'].'-tags')) as $tag)
                        <li>{{ $tag }}</li>
                    @endforeach
                </ul>
            </div>
        @endforeach
    </div>

    <p class="cag-cookie-panel__saved" data-cookie-saved role="status" hidden>
        <i class="fas fa-check-circle" aria-hidden="true"></i> @lang('cookie.saved')
    </p>
</div>
