{{-- Guide block on the tour product page. Legal rows are omitted when empty; the accordion is omitted when none remain. --}}
@php
    $guideFacts = [];
    if (! empty($guideProfile['fishing_since'])) {
        $guideFacts[] = ['key' => 'fishing_since', 'label' => __('guidings.Fishing_since'), 'value' => $guideProfile['fishing_since']];
    }
    if (! empty($guideProfile['provider_type'])) {
        $guideFacts[] = ['key' => 'provider_type', 'label' => __('guidings.guide_provider_type'), 'value' => $guideProfile['provider_type']];
    }
    if (! empty($guideProfile['favorite_fish'])) {
        $guideFacts[] = ['key' => 'favorite_fish', 'label' => __('guidings.Favorite_fish'), 'value' => translate($guideProfile['favorite_fish'])];
    }
    if (! empty($guideProfile['languages'])) {
        $guideFacts[] = ['key' => 'languages', 'label' => __('guidings.Languages'), 'value' => implode(', ', $guideProfile['languages'])];
    }
    $guideAbout = trim((string) ($guideProfile['about'] ?? ''));
    $guideAboutText = $guideAbout !== '' ? translate($guideAbout) : '';
@endphp

<div class="tour-guide__intro">
    <div class="tour-guide__avatar">
        <img src="{{ guide_profile_photo_url($guiding->user, $guiding) }}"
             alt="{{ $guideProfile['name'] }}"
             width="88"
             height="88"
             loading="lazy"
             decoding="async">
    </div>
    <div class="tour-guide__identity">
        <p class="tour-guide__eyebrow">{{ __('guidings.guide_your_guide') }}</p>
        <h2 id="tour-guide-name" class="tour-guide__name">{{ $guideProfile['name'] }}</h2>
        @if($guideAboutText !== '')
            <p class="tour-guide__bio js-trigger-more-text">{!! nl2br(e($guideAboutText)) !!}</p>
            @if(mb_strlen(trim(preg_replace('/\s+/', ' ', $guideAboutText))) > 180)
                <button type="button" class="tour-guide__more js-btn-more-text" onclick="moreOrLessFunction(this)">{{ __('guidings.More') }}</button>
            @endif
        @endif
    </div>
</div>

@if($guideFacts !== [])
    <ul class="tour-guide__facts">
        @foreach($guideFacts as $fact)
            <li class="tour-guide__fact" data-fact="{{ $fact['key'] }}">
                <span class="tour-guide__fact-label">{{ $fact['label'] }}</span>
                <span class="tour-guide__fact-value">{{ $fact['value'] }}</span>
            </li>
        @endforeach
    </ul>
@endif

@if(! empty($guideProfile['good_for']) || ! empty($guideProfile['specialties']))
    <div class="tour-guide__columns">
        @if(! empty($guideProfile['good_for']))
            <div>
                <h3 class="tour-guide__column-title">{{ __('guidings.guide_good_for') }}</h3>
                <ul class="tour-guide__list">
                    @foreach($guideProfile['good_for'] as $item)
                        <li><i class="fas fa-check" aria-hidden="true"></i><span>{{ $item }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if(! empty($guideProfile['specialties']))
            <div>
                <h3 class="tour-guide__column-title">{{ __('guidings.guide_specialties') }}</h3>
                <ul class="tour-guide__list">
                    @foreach($guideProfile['specialties'] as $item)
                        <li><span class="tour-guide__target" aria-hidden="true"></span><span>{{ $item }}</span></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
@endif

@if(! empty($guideProfile['verified_documents']))
    <ul class="tour-guide__verified">
        @foreach($guideProfile['verified_documents'] as $document)
            <li><i class="fas fa-check-circle" aria-hidden="true"></i><span>{{ __('guidings.guide_document_verified', ['document' => $document]) }}</span></li>
        @endforeach
    </ul>
@endif

@if(! empty($guideProfile['legal_rows']))
    <details class="tour-guide__legal">
        <summary>
            <span>{{ __('guidings.guide_legal_title') }}</span>
            <i class="fas fa-chevron-down" aria-hidden="true"></i>
        </summary>
        <dl class="tour-guide__legal-card">
            @foreach($guideProfile['legal_rows'] as $row)
                <div class="tour-guide__legal-row" data-legal-field="{{ $row['key'] }}">
                    <dt>{{ $row['label'] }}</dt>
                    <dd>{{ $row['value'] }}</dd>
                </div>
            @endforeach
        </dl>
    </details>
@endif
