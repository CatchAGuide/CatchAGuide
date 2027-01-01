<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Enums\Sales\SalesDocumentStatus;
use App\Enums\Sales\SalesEventType;
use App\Models\BookingStatusChange;
use App\Models\CampVacationBooking;
use App\Models\Crm\CrmCase;
use App\Models\SalesDocument;
use App\Models\SalesDocumentEvent;
use App\Models\TripBooking;
use App\Services\Crm\CaseNumberGenerator;
use App\Services\Crm\CaseWorkflow;
use App\Services\Crm\Rules\VacationRequestCaseRules;
use App\Services\Crm\Sources\CampRequestCaseSource;
use App\Services\Crm\Sources\TripRequestCaseSource;
use Illuminate\Support\Carbon;

/**
 * Phases 4 and 5: camp and trip requests as cases. Offers come from the case (D31), sending one
 * moves it to Offer sent, the confirmation to Booked, the daily check to Completed.
 */
class VacationRequestCaseTest extends CrmTestCase
{
    public function test_create_offer_from_a_request_case_opens_the_builder_inside_the_case(): void
    {
        $request = $this->campRequest();
        $case = $this->caseOf($request);
        $this->actingAs($this->employee(), 'employees');

        $response = $this->post(route('backoffice.sales.cases.offers.store', $case));
        $document = SalesDocument::query()->where('source_type', SalesDocument::SOURCE_CAMP_REQUEST)->where('source_id', $request->id)->firstOrFail();
        $response->assertRedirect(route('backoffice.sales.cases.offers.edit', [$case, $document]));

        $this->assertSame(CampVacationBooking::STATUS_CLARIFYING, $request->refresh()->status);
        $this->assertSame(CaseStatus::Clarifying, $case->refresh()->status);

        $this->get(route('backoffice.sales.cases.offers.edit', [$case, $document]))->assertOk()
            ->assertSee(__('crm.offers.back_to_case'));
        $this->get(route('backoffice.sales.cases.show', $case))->assertOk()->assertSee($document->number);
    }

    public function test_an_offer_of_another_case_is_not_opened(): void
    {
        $case = $this->caseOf($this->campRequest());
        $other = $this->campRequest();
        $this->actingAs($this->employee(), 'employees');
        $this->post(route('backoffice.sales.cases.offers.store', $this->caseOf($other)));
        $document = SalesDocument::query()->where('source_id', $other->id)->where('source_type', SalesDocument::SOURCE_CAMP_REQUEST)->firstOrFail();

        $this->get(route('backoffice.sales.cases.offers.edit', [$case, $document]))->assertNotFound();
    }

    public function test_first_offer_of_a_hand_made_case_creates_its_request(): void
    {
        $case = $this->handMadeCase(ProductType::Trip, ['travel_from' => '2027-05-01', 'travel_to' => '2027-05-08', 'guests' => 2, 'customer_phone' => '+49 170 1234567']);
        $this->actingAs($this->employee(), 'employees');

        $this->post(route('backoffice.sales.cases.offers.store', $case))->assertSessionHas('crm_error', __('crm.offers.errors.listing_missing'));

        $this->post(route('backoffice.sales.cases.offers.store', $case), ['listing_id' => 4242])->assertRedirect();
        $case->refresh();
        $this->assertSame(TripRequestCaseSource::SOURCE_TYPE, $case->source_type);
        $request = TripBooking::query()->findOrFail($case->source_id);
        $this->assertSame(4242, (int) $request->source_id);
        $this->assertSame('2027-05-08', $request->preferred_date_to->toDateString());
        $this->assertSame('+49', $request->phone_country_code);
        $this->assertSame(CaseStatus::Clarifying, $case->status);
        $this->assertSame(1, CrmCase::query()->where('source_type', TripRequestCaseSource::SOURCE_TYPE)->where('source_id', $request->id)->count(), 'no second case');
        $this->assertTrue(SalesDocument::query()->where('source_type', SalesDocument::SOURCE_TRIP_REQUEST)->where('source_id', $request->id)->exists());
    }

    public function test_sent_offer_moves_the_case_to_offer_sent_with_a_capped_follow_up(): void
    {
        $request = $this->campRequest(['status' => CampVacationBooking::STATUS_CLARIFYING]);
        $document = $this->offer($request, ['status' => SalesDocumentStatus::Sent->value, 'valid_until' => Carbon::today()->addDays(2)]);

        $this->event($document, SalesEventType::OfferSent);

        $this->assertSame(CampVacationBooking::STATUS_OFFER_SENT, $request->refresh()->status);
        $case = $this->caseOf($request);
        $this->assertSame(CaseStatus::OfferSent, $case->status);
        $this->assertSame(Carbon::tomorrow()->toDateString(), $case->follow_up_date->toDateString(), 'at the latest 1 day before Valid until');
        $this->assertTrue($request->statusChanges()->where('reason', BookingStatusChange::REASON_OFFER_SENT)->exists());
    }

    public function test_accepted_offer_asks_for_the_confirmation_and_sending_it_books_the_case(): void
    {
        $request = $this->campRequest(['status' => CampVacationBooking::STATUS_OFFER_SENT]);
        $document = $this->offer($request, ['status' => SalesDocumentStatus::Accepted->value, 'total_amount' => 2400]);
        $case = $this->caseOf($request);

        $task = app(CaseWorkflow::class)->nextTask($case);
        $this->assertSame(VacationRequestCaseRules::TASK_SEND_CONFIRMATION, $task->key);
        $this->assertTrue($task->immediate);
        $this->assertTrue(app(VacationRequestCaseRules::class)->immediateCandidates()->whereKey($case->id)->exists());

        $document->forceFill(['status' => SalesDocumentStatus::Confirmed->value, 'confirmation_sent_at' => now(), 'travel_from' => '2027-07-01', 'travel_to' => '2027-07-08'])->save();
        $this->event($document, SalesEventType::ConfirmationSent);

        $case->refresh();
        $this->assertSame(CaseStatus::Booked, $case->status);
        $this->assertSame('2027-07-08', $case->travel_to->toDateString(), 'travel from the confirmed offer');
        $this->assertNull($case->follow_up_date);
        $this->assertStringContainsString('240', app(VacationRequestCaseRules::class)->commissionLabel($case), '10 % of the offer total');
    }

    public function test_booked_cannot_be_set_by_hand_before_the_confirmation_is_sent(): void
    {
        $request = $this->campRequest(['status' => CampVacationBooking::STATUS_OFFER_SENT]);
        $this->offer($request, ['status' => SalesDocumentStatus::Accepted->value, 'total_amount' => 2400]);
        $case = $this->caseOf($request);

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.status', $case), ['status' => CaseStatus::Booked->value])
            ->assertSessionHas('crm_error', __('crm.offers.errors.confirm_first'));

        $this->assertSame(CaseStatus::OfferSent, $case->refresh()->status);
        $this->assertSame(CampVacationBooking::STATUS_OFFER_SENT, $request->refresh()->status);
    }

    public function test_declined_offer_asks_to_call_or_set_lost(): void
    {
        $request = $this->campRequest(['status' => CampVacationBooking::STATUS_OFFER_SENT]);
        $this->offer($request, ['status' => SalesDocumentStatus::Declined->value]);

        $task = app(CaseWorkflow::class)->nextTask($this->caseOf($request));
        $this->assertSame(VacationRequestCaseRules::TASK_OFFER_ENDED, $task->key);
        $this->assertTrue($task->immediate);
    }

    public function test_reminders_come_due_and_count(): void
    {
        $request = $this->campRequest(['status' => CampVacationBooking::STATUS_OFFER_SENT]);
        $this->offer($request, ['status' => SalesDocumentStatus::Sent->value, 'valid_until' => Carbon::today()->addDays(20)]);
        $case = $this->caseOf($request);
        $workflow = app(CaseWorkflow::class);
        $this->assertNull($workflow->nextTask($case), 'not due for 3 days');

        $case->forceFill(['follow_up_date' => Carbon::today()])->save();
        $this->assertSame('first_reminder', $workflow->nextTask($case)->key);
        $workflow->completeTask($case, 'first_reminder', $this->employee());

        $case->refresh()->forceFill(['follow_up_date' => Carbon::today()])->save();
        $this->assertSame(1, $case->reminder_count);
        $this->assertSame('call_customer', $workflow->nextTask($case)->key);
    }

    public function test_daily_check_completes_a_booked_trip_after_travel(): void
    {
        $request = $this->tripRequest(['status' => TripBooking::STATUS_BOOKED, 'preferred_date' => now()->subDays(9)->toDateString(), 'preferred_date_to' => now()->subDays(2)->toDateString()]);
        $case = $this->caseOf($request);
        $this->assertSame(CaseStatus::Booked, $case->status);

        $this->artisan('crm:daily')->assertSuccessful();

        $this->assertSame(CaseStatus::Completed, $case->refresh()->status);
        $this->assertSame(TripBooking::STATUS_COMPLETED, $request->refresh()->status);
        $this->assertTrue($request->statusChanges()->where('reason', BookingStatusChange::REASON_TRAVEL_ENDED)->exists());
        $this->assertSame('create_invoice', app(CaseWorkflow::class)->nextTask($case)->key);
    }

    public function test_offers_list_create_redirects_to_the_cases_when_the_crm_is_on(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $this->get(route('admin.sales.offers.create'))->assertRedirect(route('backoffice.sales.cases.index'));

        config(['crm.enabled' => false]);
        $this->get(route('admin.sales.offers.create'))->assertOk();
    }

    public function test_panel_shows_booking_details_and_offers_with_versions_views_and_commission(): void
    {
        $request = $this->campRequest(['message' => 'Quiet cabin by the lake, please', 'accommodation_id' => 1, 'rental_boat_id' => 1]);
        $case = $this->caseOf($request);
        $first = $this->offer($request, ['status' => SalesDocumentStatus::Declined->value, 'total_amount' => 1800]);
        $second = $this->offer($request, ['status' => SalesDocumentStatus::Viewed->value, 'total_amount' => 2400, 'offer_sent_at' => now()->subDay(), 'viewed_at' => Carbon::parse('2027-01-01 09:30')]);

        $this->actingAs($this->employee(), 'employees')
            ->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSee(__('crm.offers.booking_details'))
            ->assertSee('Quiet cabin by the lake, please')
            ->assertSee(__('crm.offers.service.accommodation'))
            ->assertSee(__('crm.offers.service.boat'))
            ->assertSee('2.400,00 €')
            ->assertSee('240,00 €')    // 10 % CaG of the open offer (D37)
            ->assertSee('2.160,00 €')  // provider share
            ->assertSee('v1')
            ->assertSee('v2')
            ->assertSee('01.01. 09:30')
            ->assertSee(route('sales-offers.show', ['lang' => 'de', 'token' => $second->fresh()->public_token]), false)
            ->assertSee(route('backoffice.sales.cases.offers.duplicate', [$case, $first]), false);
    }

    public function test_arrival_and_departure_follow_the_offer_and_money_follows_the_admin_language(): void
    {
        // The guest asked for 7 nights from the preferred date; the confirmed offer fixes 4 nights later on.
        $request = $this->campRequest(['preferred_date' => '2027-06-01', 'nights' => 7]);
        $case = $this->caseOf($request);
        $this->offer($request, [
            'status' => SalesDocumentStatus::Confirmed->value,
            'total_amount' => 2400,
            'travel_from' => '2027-06-10',
            'travel_to' => '2027-06-14',
        ]);

        $this->actingAs($this->employee(), 'employees')
            ->withSession(['locale' => 'en'])
            ->get(route('backoffice.sales.cases.show', $case))
            ->assertOk()
            ->assertSeeInOrder([__('crm.offers.arrival'), '10.06.2027', __('crm.offers.departure'), '14.06.2027', __('crm.offers.nights'), '4'])
            ->assertSee('€2,400.00')
            ->assertSee('€240.00')
            ->assertDontSee('2.400,00 €');
    }

    public function test_duplicating_an_offer_keeps_it_in_the_same_case(): void
    {
        $request = $this->campRequest();
        $case = $this->caseOf($request);
        $this->actingAs($this->employee(), 'employees');
        $this->post(route('backoffice.sales.cases.offers.store', $case));
        $original = SalesDocument::query()->where('source_type', SalesDocument::SOURCE_CAMP_REQUEST)->where('source_id', $request->id)->firstOrFail();

        $response = $this->post(route('backoffice.sales.cases.offers.duplicate', [$case, $original]));

        $copy = SalesDocument::query()->where('source_type', SalesDocument::SOURCE_CAMP_REQUEST)->where('source_id', $request->id)->whereKeyNot($original->id)->firstOrFail();
        $response->assertRedirect(route('backoffice.sales.cases.offers.edit', [$case, $copy]));
        $this->get(route('backoffice.sales.cases.show', $case))->assertSee($original->number)->assertSee($copy->number);
    }

    public function test_an_offer_of_another_case_cannot_be_duplicated_there(): void
    {
        $case = $this->caseOf($this->campRequest());
        $other = $this->campRequest();
        $offer = $this->offer($other, []);

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.offers.duplicate', [$case, $offer]))
            ->assertNotFound();
    }

    private function campRequest(array $attributes = []): CampVacationBooking
    {
        $status = $attributes['status'] ?? CampVacationBooking::STATUS_NEW;
        unset($attributes['status']);
        $request = new CampVacationBooking($attributes + [
            'source_type' => CampVacationBooking::SOURCE_CAMP,
            'source_id' => 99999,
            'preferred_date' => now()->addMonths(3)->toDateString(),
            'nights' => 7,
            'number_of_persons' => 2,
            'name' => 'Camp Guest',
            'email' => 'camp-case@example.test',
        ]);
        $request->forceFill(['status' => $status])->save();

        return $request;
    }

    private function tripRequest(array $attributes = []): TripBooking
    {
        $status = $attributes['status'] ?? TripBooking::STATUS_NEW;
        unset($attributes['status']);
        $request = new TripBooking($attributes + [
            'source_type' => TripBooking::SOURCE_TRIP,
            'source_id' => 99999,
            'number_of_persons' => 2,
            'name' => 'Trip Guest',
            'email' => 'trip-case@example.test',
        ]);
        $request->forceFill(['status' => $status])->save();

        return $request;
    }

    private function offer(CampVacationBooking $request, array $attributes): SalesDocument
    {
        $document = new SalesDocument;
        $document->forceFill($attributes + [
            'number' => 'T-'.uniqid(),
            'source_type' => SalesDocument::SOURCE_CAMP_REQUEST,
            'source_id' => $request->id,
            'first_name' => 'Camp',
            'last_name' => 'Guest',
            'email' => 'camp-case@example.test',
            'total_amount' => 1000,
            'valid_until' => Carbon::today()->addDays(14),
        ])->save();

        return $document;
    }

    private function event(SalesDocument $document, SalesEventType $type): void
    {
        SalesDocumentEvent::query()->create(['document_id' => $document->id, 'type' => $type, 'actor' => SalesDocumentEvent::ACTOR_EMPLOYEE]);
    }

    private function handMadeCase(ProductType $product, array $attributes): CrmCase
    {
        return CrmCase::query()->create($attributes + [
            'case_number' => app(CaseNumberGenerator::class)->generate(),
            'product_type' => $product,
            'process_type' => ProcessType::Manual,
            'status' => CaseStatus::Clarifying,
            'status_changed_at' => now(),
            'channel' => CaseChannel::Phone,
            'customer_name' => 'Hand Made',
            'customer_email' => 'hand-made@example.test',
            'language' => 'de',
        ]);
    }

    private function caseOf(CampVacationBooking|TripBooking $request): CrmCase
    {
        $type = $request instanceof CampVacationBooking ? CampRequestCaseSource::SOURCE_TYPE : TripRequestCaseSource::SOURCE_TYPE;

        return CrmCase::query()->where('source_type', $type)->where('source_id', $request->id)->firstOrFail();
    }
}
