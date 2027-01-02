{{-- Footer of a backoffice list: "1–25 of 147" and the pager. @param Illuminate\Pagination\LengthAwarePaginator $page --}}
<div class="bo-caselist__foot">
    <span>
        @if($page->total())
            {{ __('admin.backoffice.table.range', ['from' => $page->firstItem(), 'to' => $page->lastItem(), 'total' => number_format($page->total(), 0, ',', '.')]) }}
        @endif
    </span>
    @if($page->hasPages())
        <div class="bo-pager">{{ $page->onEachSide(1)->links() }}</div>
    @endif
</div>
