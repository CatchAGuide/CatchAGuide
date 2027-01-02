<?php

namespace App\Http\Livewire\Guide;

use App\Models\Review;
use App\Presenters\Guide\GuideReviewPresenter;
use App\Services\Guide\Area\GuideReviewService;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Guide Area › Reviews (/guide/reviews): score summary and all reviews, 8 per page, NEW until
 * seen (spec 10). The reviews on screen are marked as seen after they are shown once.
 */
#[Layout('layouts.guide-area')]
class Reviews extends Component
{
    use WithPagination;

    public function render(GuideReviewService $reviews, GuideReviewPresenter $presenter)
    {
        $guide = auth()->user();
        $page = $reviews->paginate($guide);

        $items = $page->getCollection()->map(fn (Review $r) => $presenter->present($r));

        // Marked after reading, so this render still shows NEW (spec RV-04).
        $reviews->markSeen($guide, $items->where('is_new', true)->pluck('id')->all());

        return view('livewire.guide.reviews', [
            'summary' => $reviews->summary($guide),
            'items' => $items,
            'page' => $page,
        ])->title(__('guide_area.reviews.title'));
    }
}
