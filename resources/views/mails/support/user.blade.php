{{-- Support ticket mail to the user: confirmation (opened) or CaG's answer (replied). --}}
@use('Illuminate\Support\Str')
@include('mails.partials.cag-email-header', ['title' => __('guide_area.support.mail.'.$kind.'_title', ['number' => $ticket->number])])

<p style="font-size: 14px; margin-top: 0; color: #313041;">{{ __('guide_area.mail.greeting', ['name' => $ticket->user?->firstname]) }}</p>
<p style="font-size: 14px; line-height: 1.6; color: #444;">
    {{ __('guide_area.support.mail.'.$kind.'_body', ['number' => $ticket->number]) }}
</p>

<div style="border: 1px solid #e0e0e0; border-radius: 12px; padding: 16px 20px; margin: 24px 0; background: #f8f9fa; font-size: 14px; color: #444; line-height: 1.6;">
    <strong style="color: #313041;">{{ $ticket->number }} · {{ $ticket->subject }}</strong><br>
    <span style="white-space: pre-line;">{{ \Illuminate\Support\Str::limit($entry->body, 1500) }}</span>
</div>

<p style="text-align: center; margin: 28px 0;">
    <a href="{{ $url }}" target="_blank" style="display: inline-block; background: #e8604c; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 14px; padding: 12px 24px; border-radius: 8px;">
        {{ __('guide_area.support.mail.open_ticket') }}
    </a>
</p>
<p style="font-size: 13px; line-height: 1.6; color: #666;">{{ __('guide_area.support.mail.reply_hint') }}</p>

<p style="font-size: 14px; color: #444;">{{ __('emails.best_regards') }}</p>
<p style="font-size: 14px; color: #313041; font-weight: 600; margin-bottom: 24px;">{{ __('emails.catchaguide_team') }}</p>

@include('mails.partials.cag-email-footer')
