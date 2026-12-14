<?php

namespace App\Http\Livewire\Guide;

use App\Models\VoucherOrder;
use App\Presenters\Voucher\GuideVoucherOrderPresenter;
use App\Services\Guide\Area\GuideVoucherService;
use App\Support\GuideAreaNav;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Guide Area › Bookings › Vouchers tab: the guide's gift voucher orders, marked as paid and
 * sent or as not completed here (/guide/vouchers redirects there). Thin: GuideVoucherService
 * (shared with /api/guide/voucher-orders).
 */
#[Layout('layouts.guide-area')]
class Vouchers extends Component
{
    use WithPagination;

    /** Rendered inside Bookings (no page header). */
    public bool $embedded = false;

    #[Url(except: 'all')]
    public string $filter = GuideVoucherService::FILTER_ALL;

    #[Url(except: '')]
    public string $search = '';

    /** Order id waiting on the not-completed confirmation modal. */
    public ?int $confirmingCancel = null;

    public function updatedSearch(): void
    {
        $this->resetPage($this->pageName());
    }

    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, GuideVoucherService::FILTERS, true) ? $filter : GuideVoucherService::FILTER_ALL;
        $this->resetPage($this->pageName());
    }

    public function togglePaid(int $id, GuideVoucherService $vouchers): void
    {
        $order = $this->order($id);
        if ($order->is_cancelled) {
            return;
        }
        $vouchers->mark($order, paid: ! $order->is_paid);
        $this->notifyChanged(__($order->is_paid ? 'guide_area.vouchers.marked_paid' : 'guide_area.vouchers.unmarked_paid'));
    }

    public function toggleSent(int $id, GuideVoucherService $vouchers): void
    {
        $order = $this->order($id);
        if ($order->is_cancelled) {
            return;
        }
        $vouchers->mark($order, sent: ! $order->is_sent);
        $this->notifyChanged(__($order->is_sent ? 'guide_area.vouchers.marked_sent' : 'guide_area.vouchers.unmarked_sent'));
    }

    public function askCancel(int $id): void
    {
        $this->order($id);
        $this->confirmingCancel = $id;
    }

    public function closeCancelConfirm(): void
    {
        $this->confirmingCancel = null;
    }

    public function confirmCancel(GuideVoucherService $vouchers): void
    {
        if ($this->confirmingCancel === null) {
            return;
        }

        $order = $this->order($this->confirmingCancel);
        $this->confirmingCancel = null;
        $vouchers->cancel($order);
        $this->notifyChanged(__('guide_area.vouchers.marked_cancelled'));
    }

    /** Open-rail actions on Bookings changed Paid / Sent / cancel — refresh this embedded list. */
    #[On('guide-vouchers-changed')]
    public function refreshFromSibling(): void
    {
    }

    public function render(GuideVoucherService $vouchers, GuideVoucherOrderPresenter $presenter)
    {
        $guide = auth()->user();
        $page = $vouchers->paginate($guide, $this->filter, $this->search, GuideVoucherService::PER_PAGE, $this->pageName());
        $page->setCollection($page->getCollection()->map(fn (VoucherOrder $o) => $presenter->present($o)));

        return view('livewire.guide.vouchers', [
            'orders' => $page,
            'counts' => $vouchers->counts($guide, $this->search),
            'filters' => GuideVoucherService::FILTERS,
        ])->title(__('guide_area.vouchers.title'));
    }

    /** Inside Bookings the tours list owns ?page=. */
    private function pageName(): string
    {
        return $this->embedded ? 'vpage' : 'page';
    }

    private function order(int $id): VoucherOrder
    {
        $order = VoucherOrder::orders()->where('guide_id', auth()->id())->findOrFail($id);
        $this->authorize('update', $order);

        return $order;
    }

    /** Toast + nav badges, and refresh the Bookings parent when this list is embedded. */
    private function notifyChanged(string $message): void
    {
        $this->dispatch('guide-area-toast', message: $message);
        $this->dispatch('guide-area-badges', badges: GuideAreaNav::badges(auth()->user()));
        $this->dispatch('guide-vouchers-changed');
    }
}
