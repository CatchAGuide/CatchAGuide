{{-- $case: App\Models\Crm\CrmCase. Status chip in the mockup's colours. --}}
<span class="bo-chip bo-chip--{{ $case->status->value }}">{{ $case->statusLabel() }}</span>
