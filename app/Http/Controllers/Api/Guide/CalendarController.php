<?php

namespace App\Http\Controllers\Api\Guide;

use App\Http\Controllers\Controller;
use App\Models\Guiding;
use App\Models\ICalFeed;
use App\Models\UserICalFeed;
use App\Services\Guide\Area\GuideCalendarService;
use App\Services\Guide\Area\GuideCalendarSyncService;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * /api/guide/calendar (spec 7.4): day states with per-tour availability, blocking and
 * unblocking days, a tour's switch for one date, and calendar sync (iCal import and the export
 * link). Same services as the Calendar page.
 */
class CalendarController extends Controller
{
    /** Longest range one GET returns (about three months). */
    public const MAX_RANGE_DAYS = 93;

    public function __construct(
        private readonly GuideCalendarService $calendar,
        private readonly GuideCalendarSyncService $sync,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : CarbonImmutable::today()->startOfMonth();
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : $from->endOfMonth()->startOfDay();

        if ($from->diffInDays($to) >= self::MAX_RANGE_DAYS) {
            return response()->json([
                'message' => __('guide_area.calendar.api.range_too_long', ['days' => self::MAX_RANGE_DAYS]),
                'errors' => ['to' => [__('guide_area.calendar.api.range_too_long', ['days' => self::MAX_RANGE_DAYS])]],
            ], 422);
        }

        $guide = $request->user();

        return response()->json([
            'data' => $this->calendar->days($guide, $from, $to),
            'meta' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'tours' => $this->calendar->liveTours($guide)->map(fn (Guiding $t) => ['id' => (int) $t->id, 'title' => (string) $t->title])->values(),
            ],
        ]);
    }

    /** Blocks one day or a period, for all tours or one tour. Booked and requested days are skipped. */
    public function block(Request $request): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.CarbonImmutable::today()->toDateString()],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'tour_id' => ['nullable', 'integer', 'min:1'],
            'note' => ['nullable', 'string', 'max:255'],
        ], [
            'from.after_or_equal' => __('guide_area.calendar.block.from_past'),
            'to.after_or_equal' => __('guide_area.calendar.block.to_before_from'),
        ]);
        $from = CarbonImmutable::parse($data['from']);
        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : $from;

        $result = $this->calendar->block($request->user(), $from, $to, isset($data['tour_id']) ? (int) $data['tour_id'] : null, $data['note'] ?? null);

        return response()->json(['data' => $result], $result['blocked'] > 0 ? 201 : 200);
    }

    /** Reopens a whole day the guide blocked. Busy days from a synced calendar stay. */
    public function unblock(Request $request): JsonResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d']]);
        $date = CarbonImmutable::parse($data['date']);
        $removed = $this->calendar->unblockDay($request->user(), $date);

        return response()->json(['data' => ['removed' => $removed, 'day' => $this->calendar->day($request->user(), $date)]]);
    }

    /** One tour open or closed on one date (spec CA-04); other tour ids are a 404. */
    public function dateOverride(Request $request, int $guiding, string $date): JsonResponse
    {
        $data = $request->validate(['state' => ['required', Rule::in(['open', 'closed'])]]);
        $day = CarbonImmutable::parse($date);
        $opened = $this->calendar->setTourOpen($request->user(), $guiding, $day, $data['state'] === 'open');

        // Asked to open, but a booking, request, private-calendar day or the booking window keeps it closed.
        if ($data['state'] === 'open' && ! $opened) {
            return response()->json([
                'message' => __('guide_area.calendar.tour_not_openable'),
                'code' => 'not_openable',
                'data' => $this->calendar->day($request->user(), $day),
            ], 409);
        }

        return response()->json(['data' => $this->calendar->day($request->user(), $day)]);
    }

    public function connections(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->syncPayload($request)]);
    }

    /** Adds a private calendar by its iCal URL and runs the first sync. */
    public function addConnection(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'url' => ['required', 'url', 'max:1000'],
        ]);

        $result = $this->sync->addImport($request->user(), (string) ($data['name'] ?? ''), trim($data['url']));
        if (! $result['ok']) {
            return response()->json(['message' => $result['error'], 'errors' => ['url' => [$result['error']]]], 422);
        }

        return response()->json(['data' => $this->connection($result['feed'])], 201);
    }

    public function syncConnection(Request $request, int $feed): JsonResponse
    {
        $result = $this->sync->syncNow($request->user(), $feed);
        if (! $result['ok']) {
            return response()->json(['message' => $result['error']], 502);
        }

        return response()->json(['message' => __('guide_area.calendar.sync.synced'), 'data' => $this->syncPayload($request)]);
    }

    /** Removes a private calendar and the busy days imported from it (from today on). */
    public function disconnect(Request $request, int $feed): JsonResponse
    {
        $this->sync->disconnect($request->user(), $feed);

        return response()->json(null, 204);
    }

    public function exportOptions(Request $request): JsonResponse
    {
        $data = $request->validate([
            'include_pending' => ['sometimes', 'boolean'],
            'include_blocks' => ['sometimes', 'boolean'],
        ]);
        $this->sync->setExportOptions($request->user(), array_map('boolval', $data));

        return response()->json(['data' => $this->syncPayload($request)]);
    }

    /** New export link; the old one stops working. */
    public function exportToken(Request $request): JsonResponse
    {
        $this->sync->regenerateExport($request->user());

        return response()->json(['data' => $this->syncPayload($request)]);
    }

    /** @return array{connections: list<array>, export: array} */
    private function syncPayload(Request $request): array
    {
        $guide = $request->user();

        return [
            'connections' => $this->sync->imports($guide)->map(fn (ICalFeed $f) => $this->connection($f))->values()->all(),
            'export' => $this->export($this->sync->export($guide)),
        ];
    }

    /** @return array<string, mixed> The feed URL itself is never sent back (it may hold a private token). */
    private function connection(ICalFeed $feed): array
    {
        return [
            'id' => (int) $feed->id,
            'name' => (string) $feed->name,
            'status' => $feed->last_error ? 'error' : 'connected',
            'last_synced_at' => $feed->last_successful_sync_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function export(UserICalFeed $feed): array
    {
        $settings = (array) ($feed->feed_settings ?? []) + ['include_pending' => true, 'include_blocks' => false];

        return [
            'url' => $feed->getFeedUrl(),
            'include_pending' => (bool) $settings['include_pending'],
            'include_blocks' => (bool) $settings['include_blocks'],
        ];
    }
}
