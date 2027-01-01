{{-- One row of a "To do today" list. $row: ['case' => CrmCase, 'priority' => TodayPriority, 'task' => ?CaseTask] --}}
@php($case = $row['case'])
<a href="{{ route('backoffice.sales.cases.show', $case) }}" class="bo-worklist__row" aria-label="{{ __('crm.case.title', ['number' => $case->case_number]) }} · {{ $case->customer_name }}">
    <span class="bo-worklist__no">{{ $case->case_number }}</span>
    <span class="bo-worklist__name">{{ $case->customer_name ?? '–' }}</span>
    <span class="bo-worklist__product">
        @include('backoffice.partials.product-chip', ['product' => $case->product_type])
        @if(filled($case->request_details['request'] ?? null))<span class="bo-worklist__text">{{ $case->request_details['request'] }}</span>@endif
    </span>
    <span class="bo-worklist__todo">
        <span class="bo-flag bo-flag--{{ $row['priority']->badge() }}">{{ $row['priority']->label() }}</span>
        <span class="bo-worklist__text" title="{{ $row['task']?->text }}">{{ $row['task']?->keyword ?? __('crm.today.no_task') }}</span>
    </span>
    <span>@include('backoffice.partials.status-chip', ['case' => $case])</span>
    <span>@include('backoffice.partials.avatar', ['name' => $case->owner?->name])</span>
    <span class="bo-worklist__go" aria-hidden="true">›</span>
</a>
