{{-- Support ticket mail to CaG: a new ticket or a user's reply. --}}
@use('Illuminate\Support\Str')
@include('mails.partials.cag-email-header', ['title' => __($isNew ? 'guide_area.support.mail.admin_new_title' : 'guide_area.support.mail.admin_reply_title', ['number' => $ticket->number])])

<table role="presentation" style="width: 100%; font-size: 14px; color: #444; line-height: 1.6; border-collapse: collapse;">
    <tr><td style="padding: 4px 0; color: #777; width: 140px;">{{ __('guide_area.support.admin.th_user') }}</td><td style="padding: 4px 0;">{{ trim(($user?->firstname ?? '').' '.($user?->lastname ?? '')) }} · {{ $user?->email }} @if ($user?->is_guide) ({{ __('guide_area.support.admin.guide') }}) @endif</td></tr>
    <tr><td style="padding: 4px 0; color: #777;">{{ __('guide_area.support.fields.topic') }}</td><td style="padding: 4px 0;">{{ $ticket->topicLabel() }}</td></tr>
    <tr><td style="padding: 4px 0; color: #777;">{{ __('guide_area.support.fields.subject') }}</td><td style="padding: 4px 0;">{{ $ticket->subject }}</td></tr>
</table>

<div style="border: 1px solid #e0e0e0; border-radius: 12px; padding: 16px 20px; margin: 20px 0; background: #f8f9fa; font-size: 14px; color: #444; line-height: 1.6; white-space: pre-line;">{{ \Illuminate\Support\Str::limit($entry->body, 3000) }}</div>

@if ($entry->attachments->isNotEmpty())
    <p style="font-size: 13px; color: #666;">{{ trans_choice('guide_area.support.files_count', $entry->attachments->count(), ['count' => $entry->attachments->count()]) }}</p>
@endif

<p style="text-align: center; margin: 28px 0;">
    <a href="{{ $url }}" target="_blank" style="display: inline-block; background: #313041; color: #ffffff; text-decoration: none; font-weight: 700; font-size: 14px; padding: 12px 24px; border-radius: 8px;">
        {{ __('guide_area.support.mail.admin_open') }}
    </a>
</p>

@include('mails.partials.cag-email-footer')
