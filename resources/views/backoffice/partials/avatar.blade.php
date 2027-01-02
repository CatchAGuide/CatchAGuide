{{-- $name: ?string. Initials in a coloured circle; grey when nobody. --}}
@php($initials = $name ? collect(preg_split('/\s+/', trim($name)))->take(2)->map(fn ($part) => mb_substr($part, 0, 1))->implode('') : '–')
<span class="bo-avatar bo-avatar--{{ $name ? (abs(crc32($name)) % 5) : 'none' }} {{ $size ?? '' }}" title="{{ $name ?? __('crm.case.nobody') }}" aria-hidden="true">{{ mb_strtoupper($initials) }}</span>
