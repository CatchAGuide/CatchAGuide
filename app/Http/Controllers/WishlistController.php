<?php

namespace App\Http\Controllers;

use App\Models\Guiding;
use App\Services\Customer\CustomerFavouriteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function __construct(private readonly CustomerFavouriteService $favourites) {}

    /** The old heart link on tour pages (GET, redirects back). */
    public function addOrRemove(Guiding $guiding): RedirectResponse
    {
        $saved = $this->favourites->toggle(auth()->user(), 'tour', (int) $guiding->id);

        return redirect()->back()->with(['message' => $saved
            ? __('guide_area.customer.favourites.saved')
            : __('guide_area.customer.favourites.removed')]);
    }

    /** The heart on listing cards (AJAX): {saved, count, message}. */
    public function toggle(Request $request, string $type, int $id): JsonResponse
    {
        $user = $request->user();
        $saved = $this->favourites->toggle($user, $type, $id);

        return response()->json([
            'saved' => $saved,
            'count' => $this->favourites->count($user),
            'message' => $saved ? __('guide_area.customer.favourites.saved') : __('guide_area.customer.favourites.removed'),
        ]);
    }
}
