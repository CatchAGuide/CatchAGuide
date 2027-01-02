@include('mails.partials.cag-email-header', ['title' => $title])
<div style="padding: 0 24px 16px; color: #313041; font-size: 15px; line-height: 1.6;">
    {!! nl2br(e($body), false) !!}
</div>
@include('mails.partials.cag-email-footer')
