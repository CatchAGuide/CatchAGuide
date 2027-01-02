<?php

namespace Tests\Feature\Crm;

use App\Enums\Crm\ActivityType;
use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Enums\GuideStatus;
use App\Enums\VoucherOrderKind;
use App\Mail\Crm\CaseMail;
use App\Models\CampVacationBooking;
use App\Models\ContactSubmission;
use App\Models\Crm\CrmCase;
use App\Models\FishingType;
use App\Models\Guiding;
use App\Models\TermsConsent;
use App\Models\User;
use App\Models\VoucherOrder;
use App\Services\Crm\CaseNumberGenerator;
use App\Services\Crm\CaseTimeline;
use App\Services\Crm\CaseWorkflow;
use App\Services\Crm\Rules\ContactCaseRules;
use App\Services\Crm\Rules\VoucherCaseRules;
use App\Services\Crm\Sources\ContactCaseSource;
use App\Services\Crm\Sources\VoucherCaseSource;
use App\Services\Legal\TermsConsentRecorder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Phase 6 (vouchers), Phase 7 (contact messages and their hand-over), "Write email" (D19, D38)
 * and the terms consent (D41).
 */
class VoucherContactCaseTest extends CrmTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        config(['vouchers.pdf_disk' => 'local']);
    }

    public function test_voucher_order_is_booked_and_asks_the_guide_after_three_days(): void
    {
        $order = $this->voucher(VoucherOrderKind::Order, VoucherOrder::STATUS_BOOKED, ['commission_amount' => 25]);
        $case = $this->voucherCase($order);

        $this->assertSame(ProcessType::Order, $case->process_type);
        $this->assertSame(CaseStatus::Booked, $case->status);
        $this->assertSame(now()->addDays(3)->toDateString(), $case->follow_up_date->toDateString());
        $this->assertNull(app(CaseWorkflow::class)->nextTask($case));

        $case->forceFill(['follow_up_date' => now()->toDateString()])->save();
        $this->assertSame(VoucherCaseRules::TASK_ASK_GUIDE, app(CaseWorkflow::class)->nextTask($case)->key);
        $this->assertStringContainsString('25', app(VoucherCaseRules::class)->commissionLabel($case));
    }

    public function test_voucher_request_converts_to_an_order_in_the_same_row(): void
    {
        $request = $this->voucher(VoucherOrderKind::Request, VoucherOrder::STATUS_CLARIFYING);
        $case = $this->voucherCase($request);
        $this->assertSame(ProcessType::Request, $case->process_type);
        $tour = $this->tour();

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.voucher.convert', $case), ['guiding_id' => $tour->id, 'guests' => 2, 'price' => 300, 'recipient_names' => 'Max'])
            ->assertSessionHas('crm_notice', __('crm.voucher.converted'));

        $request->refresh();
        $this->assertSame(VoucherOrderKind::Order, $request->kind);
        $this->assertSame($tour->id, $request->guiding_id);
        $this->assertSame(VoucherOrder::STATUS_BOOKED, $request->status);
        $this->assertGreaterThan(0, (float) $request->commission_amount);
        $this->assertSame(CaseStatus::Booked, $case->refresh()->status);
        $this->assertSame(1, CrmCase::query()->where('source_type', VoucherCaseSource::SOURCE_TYPE)->where('source_id', $request->id)->count());
    }

    public function test_hand_made_voucher_case_gets_its_row_when_converted(): void
    {
        $case = $this->handMadeCase(ProductType::Voucher, ProcessType::Request);
        $tour = $this->tour();

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.voucher.convert', $case), ['guiding_id' => $tour->id, 'guests' => 1, 'price' => 150])
            ->assertSessionHas('crm_notice');

        $case->refresh();
        $this->assertSame(VoucherCaseSource::SOURCE_TYPE, $case->source_type);
        $order = VoucherOrder::query()->findOrFail($case->source_id);
        $this->assertSame(VoucherOrderKind::Order, $order->kind);
        $this->assertSame('Hand', $order->buyer_first_name);
        $this->assertSame(CaseStatus::Booked, $case->status);
    }

    public function test_email_with_suggestions_moves_a_voucher_request_on_and_is_logged_once(): void
    {
        $request = $this->voucher(VoucherOrderKind::Request, VoucherOrder::STATUS_CLARIFYING);
        $case = $this->voucherCase($request);

        $this->actingAs($this->employee('Mail Sender'), 'employees')
            ->post(route('backoffice.sales.cases.email', $case), ['subject' => 'Tour ideas', 'body' => "Hello,\nhere are three tours.", 'suggestions' => '1'])
            ->assertSessionHas('crm_notice', __('crm.mail.sent'));

        $messages = app('mailer')->getSymfonyTransport()->messages();
        $sent = collect($messages)->last()->getOriginalMessage();
        $this->assertSame('Tour ideas', $sent->getSubject());
        $this->assertSame(config('crm.reply_to'), $sent->getReplyTo()[0]->getAddress());
        $this->assertSame(CaseStatus::OfferSent, $case->refresh()->status);
        $this->assertSame(VoucherOrder::STATUS_OFFER_SENT, $request->refresh()->status);

        $emails = app(CaseTimeline::class)->for($case)->where('kind', 'email');
        $this->assertCount(1, $emails, 'the email_logs row of a case email is not shown twice');
        $this->assertStringStartsWith('Mail Sender', $emails->first()['who']);
    }

    public function test_email_needs_an_address(): void
    {
        $case = $this->handMadeCase(ProductType::Camp, ProcessType::Manual, ['customer_email' => null]);

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.email', $case), ['subject' => 'Hi', 'body' => 'Text'])
            ->assertSessionHas('crm_error', __('crm.mail.errors.no_email'));
    }

    public function test_contact_message_from_a_product_page_is_a_product_page_case(): void
    {
        $message = $this->contact(['source_type' => ContactSubmission::SOURCE_CAMP, 'source_id' => 77]);
        $case = $this->contactCase($message);

        $this->assertSame(ProcessType::ProductPage, $case->process_type);
        $this->assertSame(CaseChannel::ContactForm, $case->channel);
        $this->assertSame('camp', $case->listing_type);
        $this->assertSame(77, $case->listing_id);

        app(CaseWorkflow::class)->open($case, $this->employee());
        $this->assertSame(ContactCaseRules::TASK_APPROVE_PRODUCT, app(CaseWorkflow::class)->nextTask($case->refresh())->key);
    }

    public function test_contact_case_offers_only_its_own_steps(): void
    {
        $case = $this->contactCase($this->contact());

        $this->actingAs($this->employee(), 'employees')
            ->post(route('backoffice.sales.cases.status', $case), ['status' => 'booked'])
            ->assertSessionHasErrors('status');
    }

    public function test_hand_over_creates_a_linked_product_case_and_closes_the_contact(): void
    {
        $message = $this->contact(['description' => 'We want a week in Sweden']);
        $contact = $this->contactCase($message);
        $employee = $this->employee();

        $response = $this->actingAs($employee, 'employees')->post(route('backoffice.sales.cases.hand-over', $contact), [
            'product' => 'camp', 'listing_id' => 55, 'guests' => 4, 'travel_from' => '2027-08-01', 'travel_to' => '2027-08-08',
        ]);

        $product = CrmCase::query()->where('linked_case_id', $contact->id)->firstOrFail();
        $response->assertRedirect(route('backoffice.sales.cases.show', $product));
        $this->assertSame(ProductType::Camp, $product->product_type);
        $this->assertSame(CaseStatus::Clarifying, $product->status);
        $this->assertSame(55, $product->listing_id);
        $this->assertSame('We want a week in Sweden', $product->request_details['request']);
        $this->assertNull($product->source_type, 'its request comes with the first offer');

        $contact->refresh();
        $this->assertSame(CaseStatus::Closed, $contact->status);
        $this->assertSame($product->id, $contact->linked_case_id);
        $this->assertSame(ContactSubmission::STATUS_CLOSED, $message->refresh()->status);
        $this->assertTrue($contact->activities()->where('type', ActivityType::Link->value)->where('body', __('crm.handover.continued_as', ['number' => $product->case_number]))->exists());
        $this->assertTrue($product->activities()->where('type', ActivityType::Link->value)->where('body', __('crm.handover.created_from', ['number' => $contact->case_number]))->exists());

        $this->get(route('backoffice.sales.cases.show', $product))->assertOk()->assertSee($contact->case_number);
    }

    public function test_contact_form_with_the_crm_on_stores_a_contact_message_in_the_site_language(): void
    {
        app()->setLocale('en');
        $email = 'crm-form-'.Str::random(6).'@example.test';

        $this->post(route('sendcontactmail'), [
            'name' => 'Form Guest', 'email' => $email, 'description' => 'A question', 'countryCode' => '+49', 'phone' => '1701234',
            'source_type' => 'camp', 'source_id' => 1, 'preferred_date' => '2027-06-01', 'number_of_persons' => 2,
        ]);

        $message = ContactSubmission::query()->where('email', $email)->first();
        $this->assertNotNull($message, 'a contact message, not a camp request (D29)');
        $this->assertSame('en', $message->language);
        $this->assertStringContainsString('2027-06-01', $message->description);
        $this->assertFalse(CampVacationBooking::query()->where('email', $email)->exists());
    }

    public function test_terms_consent_is_recorded_once_per_record(): void
    {
        $order = $this->voucher(VoucherOrderKind::Order, VoucherOrder::STATUS_BOOKED);
        $recorder = app(TermsConsentRecorder::class);

        $first = $recorder->record($order, 'en');
        $again = $recorder->record($order, 'de');

        $this->assertSame($first->id, $again->id);
        $this->assertSame(TermsConsent::METHOD_SUBMIT_NOTICE, $first->method);
        $this->assertSame('en', $recorder->for($order)->language);

        $this->actingAs($this->employee(), 'employees')
            ->get(route('backoffice.sales.cases.show', $this->voucherCase($order)))
            ->assertOk()
            ->assertSee(__('crm.panel.terms'));
    }

    public function test_contact_and_voucher_request_pages_render_their_panels(): void
    {
        $this->actingAs($this->employee(), 'employees');
        $contact = $this->contactCase($this->contact(['source_type' => ContactSubmission::SOURCE_GUIDING, 'source_id' => 5, 'description' => 'Is the 5th free?']));
        $request = $this->voucherCase($this->voucher(VoucherOrderKind::Request, VoucherOrder::STATUS_NEW));

        $this->get(route('backoffice.sales.cases.show', $contact))->assertOk()
            ->assertSee('Is the 5th free?')
            ->assertSee(__('crm.handover.approve'))
            ->assertDontSee(__('crm.panel.terms_none'));
        $this->get(route('backoffice.sales.cases.show', $request))->assertOk()
            ->assertSee(__('crm.voucher.convert'))
            ->assertSee(__('crm.mail.suggestions'));
    }

    private function voucher(VoucherOrderKind $kind, string $status, array $attributes = []): VoucherOrder
    {
        $order = new VoucherOrder($attributes + [
            'voucher_code' => 'CRM'.strtoupper(Str::random(8)),
            'kind' => $kind,
            'price_total' => 200,
            'number_of_guests' => 2,
            'buyer_first_name' => 'Voucher',
            'buyer_last_name' => 'Buyer',
            'buyer_email' => 'voucher-'.Str::random(6).'@example.test',
            'buyer_phone' => '+49 170 000',
            'language' => 'de',
        ]);
        $order->forceFill(['status' => $status])->save();

        return $order;
    }

    private function contact(array $attributes = []): ContactSubmission
    {
        $message = new ContactSubmission($attributes + ['name' => 'Contact Guest', 'email' => 'contact-'.Str::random(6).'@example.test', 'description' => 'Hello', 'language' => 'de']);
        $message->forceFill(['status' => ContactSubmission::STATUS_NEW])->save();

        return $message;
    }

    private function tour(): Guiding
    {
        $guide = User::factory()->create(['is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED, 'language' => 'de']);
        $tour = new Guiding;
        $tour->forceFill([
            'title' => 'Voucher tour '.uniqid(), 'slug' => 'voucher-tour-'.uniqid(), 'location' => 'Hamburg', 'status' => 1,
            'max_guests' => 4, 'duration' => 6, 'duration_type' => 'hours', 'price' => 300, 'price_type' => 'per_tour',
            'fishing_type_id' => FishingType::query()->value('id'), 'user_id' => $guide->id,
        ])->save();

        return $tour;
    }

    private function handMadeCase(ProductType $product, ProcessType $process, array $attributes = []): CrmCase
    {
        return CrmCase::query()->create($attributes + [
            'case_number' => app(CaseNumberGenerator::class)->generate(),
            'product_type' => $product,
            'process_type' => $process,
            'status' => CaseStatus::Clarifying,
            'status_changed_at' => now(),
            'channel' => CaseChannel::Phone,
            'customer_name' => 'Hand Made',
            'customer_email' => 'hand-made-'.Str::random(6).'@example.test',
            'language' => 'de',
        ]);
    }

    private function voucherCase(VoucherOrder $order): CrmCase
    {
        return CrmCase::query()->where('source_type', VoucherCaseSource::SOURCE_TYPE)->where('source_id', $order->id)->firstOrFail();
    }

    private function contactCase(ContactSubmission $message): CrmCase
    {
        return CrmCase::query()->where('source_type', ContactCaseSource::SOURCE_TYPE)->where('source_id', $message->id)->firstOrFail();
    }
}
