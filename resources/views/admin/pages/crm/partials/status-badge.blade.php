{{-- $case: App\Models\Crm\CrmCase --}}
<span class="badge bg-{{ $case->status->badge() }}">{{ $case->statusLabel() }}</span>
