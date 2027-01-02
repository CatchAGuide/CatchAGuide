<?php

namespace App\Http\Livewire\Guide;

use App\Models\Booking;
use App\Models\VoucherOrder;
use App\Presenters\Booking\GuideBookingPresenter;
use App\Presenters\Guide\GuideReviewPresenter;
use App\Presenters\Guiding\GuidePublicProfilePresenter;
use App\Presenters\Voucher\GuideVoucherOrderPresenter;
use App\Services\Guide\Area\GuideBookingActionException;
use App\Services\Guide\Area\GuideBookingService;
use App\Services\Guide\Area\GuideOverviewService;
use App\Support\GuideAreaNav;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Guide Area › Overview (/guide): only what needs the guide's attention now — open requests
 * and voucher orders, upcoming tours, to-dos, tour status and the latest review (spec 4).
 * No statistics here (they live in Invoices & commission).
 */
#[Layout('layouts.guide-area')]
class Overview extends Component
{
    public function accept(int $id, GuideBookingService $bookings): void
    {
        $booking = $bookings->find(auth()->user(), $id);
        abort_if($booking === null, 404);

        try {
            $bookings->accept($booking);
            $this->dispatch('guide-area-toast', message: __('guide_area.bookings.accepted'));
            $this->dispatch('guide-area-badges', badges: GuideAreaNav::badges(auth()->user()));
        } catch (GuideBookingActionException $e) {
            $this->dispatch('guide-area-toast', message: $e->getMessage(), type: 'error');
        }
    }

    public function render(
        GuideOverviewService $overview,
        GuideBookingPresenter $bookingPresenter,
        GuideVoucherOrderPresenter $voucherPresenter,
        GuideReviewPresenter $reviewPresenter,
        GuidePublicProfilePresenter $profile,
    ) {
        $guide = auth()->user();
        $data = $overview->summary($guide);
        $now = Carbon::now(config('guide_area.timezone', 'Europe/Berlin'));
        $hour = (int) $now->hour;

        return view('livewire.guide.overview', [
            'greeting' => __('guide_area.overview.greeting.'.($hour < 12 ? 'morning' : ($hour < 18 ? 'afternoon' : 'evening')), ['name' => $profile->name($guide)]),
            'today' => $now->translatedFormat('l, j F'),
            'openCount' => $data['open_count'],
            'requests' => $data['requests']->map(fn (Booking $b) => $bookingPresenter->present($b)),
            'vouchers' => $data['vouchers']->map(fn (VoucherOrder $o) => $voucherPresenter->present($o)),
            'upcoming' => $data['upcoming']->map(fn (Booking $b) => $bookingPresenter->present($b)),
            'score' => $data['score'],
            'topTodos' => $data['top_todos'],
            'liveTours' => $data['live_tours'],
            'totalTours' => $data['total_tours'],
            'latest' => $data['latest_review'] ? $reviewPresenter->present($data['latest_review']) : null,
        ])->title(__('guide_area.overview.title'));
    }
}
