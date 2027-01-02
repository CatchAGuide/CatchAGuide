<?php

namespace Tests\Feature\Sales;

use App\Enums\Sales\SalesDocumentOutput;
use App\Enums\Sales\SalesDocumentStatus;
use App\Enums\Sales\SalesEventType;
use App\Enums\Sales\SalesItemType;
use App\Mail\Sales\SalesDocumentMail;
use App\Mail\Sales\SalesOfferAcceptedMail;
use App\Models\SalesDocument;
use App\Models\User;
use App\Models\UserInformation;
use App\Services\Sales\SalesCatalog;
use Illuminate\Support\Str;
use App\Services\Sales\SalesDocumentSender;
use App\Services\Sales\SalesDocumentStateMapper;
use App\Services\Sales\SalesDocumentWriter;
use App\Services\Sales\SalesTexts;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use RuntimeException;

/**
 * Saving, sending and the customer side of a sales document (spec §4.7, §6, §7, §8).
 */
class SalesDocumentFlowTest extends TestCase
{
    use DatabaseTransactions;
    use SalesFixtures;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpSales();
        Mail::fake();
    }

    public function test_catalog_snapshots_a_tour_with_group_prices_extra_units_and_partner(): void
    {
        $tour = $this->makeTour();

        $product = app(SalesCatalog::class)->tour($tour->id, 'de');

        $this->assertSame([1 => 240.0, 2 => 290.0, 3 => 340.0, 4 => 390.0], $product['prices']);
        $this->assertSame(['per_person', 'per_person', 'per_item'], array_column($product['extras'], 'unit'));
        $this->assertSame(['e0', 'e1', 'e2'], array_column($product['extras'], 'key'));
        $this->assertSame('Tobias Brandt', $product['partner']['name']);
        $this->assertSame('+49 170 000 0000', $product['partner']['phone']);
        $this->assertSame('Hafenstraße 12 · 40213 Düsseldorf', $product['partner']['address']);
        $this->assertStringContainsString('/guidings/offer/'.$tour->slug, $product['url']);
        $this->assertSame('Düsseldorf, Deutschland', $product['location']);
        $this->assertContains(['id' => $tour->id, 'label' => '#'.$tour->id.' · Zander-Guiding am Rhein'], app(SalesCatalog::class)->options('tour'));
    }

    public function test_catalog_snapshots_camp_options_and_trip_details(): void
    {
        $camp = app(SalesCatalog::class)->camp($this->makeCamp()->id, 'de');
        $trip = app(SalesCatalog::class)->trip($this->makeTrip()->id, 'de');

        $this->assertCount(1, $camp['accommodations']);
        $this->assertSame(116.0, array_values($camp['accommodations'])[0]['tiers'][0]['daily']);
        $this->assertSame(65.0, array_values($camp['boats'])[0]['daily']);
        $this->assertSame('Mörrum, Schweden', $camp['location']);
        $this->assertSame(7, $trip['nights']);
        $this->assertSame(1290.0, $trip['price']);
        $this->assertSame(['Ferienhaus', 'Boot'], $trip['inclusions']);
    }

    public function test_saving_writes_number_token_items_totals_and_round_trips_the_state(): void
    {
        $tour = $this->makeTour();
        $cards = [
            $this->tourCard($tour),
            ['key' => 'c2', 'type' => 'custom', 'title' => 'Transfer', 'description' => 'Flughafen', 'date' => '', 'quantity' => 2, 'unit_label' => '', 'unit_price' => '40'],
        ];

        $document = $this->savedDocument($cards);

        $this->assertMatchesRegularExpression('/^CAG-\d{4}-\d{5,}$/', $document->number);
        $this->assertSame(sprintf('CAG-%d-%05d', $document->created_at->year, $document->id), $document->number);
        $this->assertSame(32, strlen($document->public_token));
        $this->assertSame(SalesDocumentStatus::Draft, $document->status);
        $this->assertSame('465.00', (string) $document->total_amount); // 340 + 3×15 + 2×40
        $this->assertSame(['Leo', 'Max'], $document->traveller_names);
        $this->assertSame(['An- und Abreise'], $document->not_included);
        $this->assertSame($this->employee->id, $document->created_by);

        $items = $document->items;
        $this->assertSame([SalesItemType::Tour, SalesItemType::TourExtra, SalesItemType::Custom], $items->pluck('item_type')->all());
        $extra = $items->firstWhere('item_type', SalesItemType::TourExtra);
        $this->assertSame($items->first()->id, $extra->parent_item_id);
        $this->assertTrue($extra->persons_follow_parent);
        $this->assertSame($this->partner->id, $items->first()->partner_id);

        // MySQL's JSON column reorders keys and stores 240.0 as 240; the state is otherwise identical.
        $this->assertEquals($cards, app(SalesDocumentStateMapper::class)->toCards($document));
        $this->assertSame(1, $document->events()->where('type', SalesEventType::Created)->count());
    }

    public function test_saving_again_replaces_every_item_instead_of_adding_to_them(): void
    {
        $tour = $this->makeTour();
        $cards = [
            $this->tourCard($tour),
            $this->tourCard($tour, ['key' => 'c2', 'extras' => []]),
            ['key' => 'c3', 'type' => 'custom', 'title' => 'Transfer', 'description' => '', 'date' => '', 'quantity' => 1, 'unit_label' => '', 'unit_price' => '40'],
        ];
        $document = $this->savedDocument($cards);
        $this->assertSame(4, $document->items()->count());

        app(SalesDocumentWriter::class)->save($document, $this->header(), $cards, $this->employee);
        app(SalesDocumentWriter::class)->save($document, $this->header(), $cards, $this->employee);

        $this->assertSame(4, $document->items()->count());
        $this->assertCount(3, app(SalesDocumentStateMapper::class)->toCards($document->refresh()));
    }

    public function test_manual_price_changes_are_logged(): void
    {
        $tour = $this->makeTour();
        $document = $this->savedDocument([$this->tourCard($tour)]);

        app(SalesDocumentWriter::class)->save($document, $this->header(), [$this->tourCard($tour, ['override' => '300'])], $this->employee);

        $event = $document->events()->where('type', SalesEventType::PriceAdjusted)->first();
        $this->assertNotNull($event);
        $this->assertSame('340.00', $event->payload['calculated']);
        $this->assertSame('300.00', $event->payload['total']);
        $this->assertTrue($document->items()->where('is_adjusted', true)->exists());
    }

    public function test_sending_the_offer_mails_the_customer_bcc_creator_and_marks_it_sent(): void
    {
        $document = $this->savedDocument();

        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Offer, $this->employee);

        $document->refresh();
        $this->assertSame(SalesDocumentStatus::Sent, $document->status);
        $this->assertNotNull($document->offer_sent_at);
        $this->assertSame(1, $document->revisions()->count());
        $this->assertSame(SalesDocumentOutput::Offer, $document->revisions()->first()->output);
        $this->assertTrue($document->events()->where('type', SalesEventType::OfferSent)->exists());

        Mail::assertSent(SalesDocumentMail::class, fn (SalesDocumentMail $mail) => $mail->hasTo('bjoern.schulte@example.com')
            && $mail->hasBcc($this->employee->email)
            && ! $mail->hasCc($this->partner->email)
            && $mail->output === SalesDocumentOutput::Offer);
    }

    public function test_sending_the_confirmation_ccs_partners_and_creator_even_without_an_offer(): void
    {
        $document = $this->savedDocument();

        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);

        $this->assertSame(SalesDocumentStatus::Confirmed, $document->refresh()->status);
        $this->assertNotNull($document->confirmation_sent_at);
        Mail::assertSent(SalesDocumentMail::class, fn (SalesDocumentMail $mail) => $mail->hasCc($this->partner->email)
            && $mail->hasCc($this->employee->email)
            && $mail->output === SalesDocumentOutput::Confirmation);
    }

    public function test_offer_email_renders_in_the_document_language_with_button_and_validity(): void
    {
        $document = $this->savedDocument();

        $html = (new SalesDocumentMail($document, SalesDocumentOutput::Offer))->render();

        $this->assertStringContainsString('Ihr persönliches Angebot', $html);
        $this->assertStringContainsString('Hallo Björn, hallo Leo, hallo Max,', $html);
        $this->assertStringContainsString('Angebot ansehen', $html);
        $this->assertStringContainsString('/'.$document->locale().'/offer/'.$document->public_token, $html);
        $this->assertStringContainsString('Dieses Angebot ist gültig bis', $html);
        $this->assertStringContainsString('Impressum', $html);
        $this->assertStringNotContainsString($document->number, strip_tags(explode('<body', $html)[1]));
    }

    public function test_offer_email_replies_to_the_creator_without_the_crm_and_to_the_booking_inbox_with_it(): void
    {
        $document = $this->savedDocument();

        config(['crm.enabled' => false]);
        $mail = (new SalesDocumentMail($document, SalesDocumentOutput::Offer))->build();
        $this->assertTrue($mail->hasReplyTo($this->employee->email));

        config(['crm.enabled' => true, 'crm.reply_to' => 'booking@catchaguide.com']);
        $mail = (new SalesDocumentMail($document->fresh(), SalesDocumentOutput::Offer))->build();
        $this->assertTrue($mail->hasReplyTo('booking@catchaguide.com'));
        $this->assertFalse($mail->hasReplyTo($this->employee->email));
    }

    public function test_confirmation_email_lists_products_with_type_extras_and_subtotal(): void
    {
        $document = $this->savedDocument(null, ['language' => 'en']);

        $mail = new SalesDocumentMail($document, SalesDocumentOutput::Confirmation);
        $html = $mail->render();

        $this->assertStringContainsString('Your booking confirmation', $html);
        $this->assertStringContainsString('Your selection &amp; price overview', $html);
        $this->assertStringContainsString('Fishing tour', $html);
        $this->assertStringContainsString('+ Angelerlaubnis', $html);
        $this->assertStringContainsString('Subtotal', $html);
        $this->assertStringContainsString('€385.00', $html);
        $this->assertStringContainsString('View booking', $html);
        $mail->build();
        $this->assertStringContainsString($document->number, $mail->subject);
        $this->assertStringStartsWith('Booking confirmation – Düsseldorf, Deutschland', $mail->subject);
    }

    public function test_customer_page_is_noindex_shows_the_offer_and_marks_the_first_view(): void
    {
        $document = $this->savedDocument();
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Offer, $this->employee);

        $response = $this->get('/'.$document->locale().'/offer/'.$document->public_token);

        $response->assertOk()
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
            ->assertSee('noindex, nofollow', false)
            ->assertSee('Ihr persönliches Angebot')
            ->assertSee('Angeltour')
            ->assertSee('An- und Abreise')
            ->assertSee('Treffpunkt am Bootsanleger.')
            ->assertSee('Angebot annehmen')
            ->assertSee('Mehr zur Tour ansehen')
            ->assertDontSee($document->number);

        $this->assertSame(SalesDocumentStatus::Viewed, $document->refresh()->status);
        $this->assertSame(1, $document->events()->where('type', SalesEventType::Viewed)->count());

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)->assertOk();
        $this->assertSame(1, $document->events()->where('type', SalesEventType::Viewed)->count());
    }

    public function test_team_members_opening_the_link_do_not_count_as_viewed(): void
    {
        $document = $this->savedDocument();
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Offer, $this->employee);

        $this->actingAs($this->employee, 'employees')->get('/'.$document->locale().'/offer/'.$document->public_token)->assertOk();

        $this->assertSame(SalesDocumentStatus::Sent, $document->refresh()->status);
    }

    public function test_unknown_tokens_404(): void
    {
        $this->get('/offer/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_accepting_requires_the_terms_then_records_and_notifies_the_team(): void
    {
        config(['sales_documents.sales_inbox' => 'sales@example.com']);
        $document = $this->savedDocument();
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Offer, $this->employee);

        $this->post('/'.$document->locale().'/offer/'.$document->public_token.'/accept')->assertSessionHasErrors('terms');
        $this->assertSame(SalesDocumentStatus::Sent, $document->refresh()->status);

        $this->post('/'.$document->locale().'/offer/'.$document->public_token.'/accept', ['terms' => '1'])
            ->assertRedirect('/'.$document->locale().'/offer/'.$document->public_token);

        $document->refresh();
        $this->assertSame(SalesDocumentStatus::Accepted, $document->status);
        $this->assertNotNull($document->accepted_at);
        $this->assertTrue($document->hasUnseenAcceptance());
        $event = $document->events()->where('type', SalesEventType::Accepted)->first();
        $this->assertSame(1, $event->payload['revision']);
        Mail::assertSent(SalesOfferAcceptedMail::class, fn ($mail) => $mail->hasTo('sales@example.com') && $mail->hasTo($this->employee->email));

        // The thanks text can be edited in the admin, so compare with whatever is in effect.
        $thanks = app(SalesTexts::class)->get('thanks', $document->locale());
        $this->get('/'.$document->locale().'/offer/'.$document->public_token)->assertSee($thanks)->assertDontSee('Verbindlich annehmen');
    }

    public function test_expired_and_cancelled_offers_cannot_be_accepted(): void
    {
        $document = $this->savedDocument(null, ['valid_until' => now()->subDay()->toDateString()]);
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Offer, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)->assertSee('nicht mehr gültig')->assertDontSee('Verbindlich annehmen');
        $this->post('/'.$document->locale().'/offer/'.$document->public_token.'/accept', ['terms' => '1']);
        $this->assertNotSame(SalesDocumentStatus::Accepted, $document->refresh()->status);

        $this->artisan('sales:expire-offers')->assertSuccessful();
        $this->assertSame(SalesDocumentStatus::Expired, $document->refresh()->status);
        $this->assertTrue($document->events()->where('type', SalesEventType::Expired)->exists());

        $document->forceFill(['status' => SalesDocumentStatus::Cancelled])->save();
        $this->get('/'.$document->locale().'/offer/'.$document->public_token)->assertSee('nicht mehr gültig');
    }

    public function test_a_confirmed_document_shows_the_confirmation_with_the_host_block(): void
    {
        $document = $this->savedDocument();
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)
            ->assertOk()
            ->assertSee('Ihre Buchungsbestätigung')
            ->assertSee('Ihr Gastgeber &amp; Guide vor Ort', false)
            ->assertSee('Tobias Brandt')
            ->assertSee('+49 170 000 0000')
            ->assertSee('Hafenstraße 12 · 40213 Düsseldorf')
            ->assertSee('Ab hier übernimmt Tobias')
            ->assertDontSee('Angebot annehmen');
    }

    public function test_confirmation_shows_guest_contact_details(): void
    {
        $document = $this->savedDocument(null, [
            'first_name' => 'Finn',
            'last_name' => 'Kruse',
            'email' => 'finn.kruse+'.Str::random(4).'@example.com',
            'phone' => '+49 170 555 1212',
            'travellers' => 'Leo, Max',
        ]);
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)
            ->assertOk()
            ->assertSee('Kontaktdaten des Gastes')
            ->assertSee('Finn Kruse')
            ->assertSee($document->email)
            ->assertSee('+49 170 555 1212')
            ->assertSee('Weitere Reisende')
            ->assertSee('Leo, Max')
            ->assertDontSee('Hilfe oder Fragen?');

        $mail = new SalesDocumentMail($document, SalesDocumentOutput::Confirmation);
        $html = $mail->render();
        $this->assertStringContainsString('Kontaktdaten des Gastes', $html);
        $this->assertStringContainsString('Finn Kruse', $html);
        $this->assertStringContainsString($document->email, $html);
        $this->assertStringContainsString('Hilfe oder Fragen?', $html);
    }

    public function test_offer_page_does_not_show_guest_contact_details(): void
    {
        $document = $this->savedDocument(null, [
            'first_name' => 'Finn',
            'last_name' => 'Kruse',
            'email' => 'finn.offer+'.Str::random(4).'@example.com',
            'phone' => '+49 170 555 1212',
        ]);
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Offer, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)
            ->assertOk()
            ->assertSee('Ihr persönliches Angebot')
            ->assertDontSee('Kontaktdaten des Gastes')
            ->assertDontSee('+49 170 555 1212');
    }

    public function test_confirmation_host_block_refreshes_phone_and_address_from_the_live_guide_profile(): void
    {
        $tour = $this->makeTour();
        $card = $this->tourCard($tour);
        $card['product']['partner'] = [
            'id' => $this->partner->id,
            'name' => 'Tobias Brandt',
            'email' => $this->partner->email,
            'phone' => '',
            'address' => '',
        ];

        $document = $this->savedDocument([$card]);
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)
            ->assertOk()
            ->assertSee('+49 170 000 0000')
            ->assertSee('Hafenstraße 12 · 40213 Düsseldorf');
    }

    public function test_confirmation_shows_vacation_provider_details_for_a_camp(): void
    {
        $provider = User::factory()->create([
            'firstname' => 'Fishcoast',
            'lastname' => 'Lodge',
            'email' => 'provider+'.Str::random(6).'@example.com',
            'is_provider' => true,
            'is_guide' => null,
            'guide_status' => null,
            'phone' => '',
        ]);
        UserInformation::query()->whereKey($provider->user_information_id)->update([
            'company_name' => 'Fishcoast Lodge SL',
            'phone' => '151 55495574',
            'phone_country_code' => '+49',
            'address' => 'Carrer del Port',
            'address_number' => '8',
            'postal' => '43790',
            'city' => 'La Pobla de Massaluca',
        ]);
        $provider->unsetRelation('information');

        $camp = $this->makeCamp();
        $camp->forceFill(['user_id' => $provider->id])->save();

        $document = $this->savedDocument([$this->campCard($camp)]);
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)
            ->assertOk()
            ->assertSee('Ihr Anbieter vor Ort')
            ->assertSee('Fishcoast Lodge SL')
            ->assertSee('+49 151 55495574')
            ->assertSee('Carrer del Port 8 · 43790 La Pobla de Massaluca');
    }

    public function test_confirmation_fills_provider_details_when_camp_owner_was_assigned_after_snapshot(): void
    {
        $camp = $this->makeCamp();
        $camp->forceFill(['user_id' => null])->save();

        $card = $this->campCard($camp);
        $card['product']['partner'] = null;

        $document = $this->savedDocument([$card]);

        $provider = User::factory()->create([
            'firstname' => 'Massaluca',
            'lastname' => 'Host',
            'email' => 'camp-host+'.Str::random(6).'@example.com',
            'is_provider' => true,
            'is_guide' => null,
            'guide_status' => null,
            'phone' => '',
        ]);
        UserInformation::query()->whereKey($provider->user_information_id)->update([
            'phone' => '600 111222',
            'phone_country_code' => '+34',
            'address' => 'Avenida Ebro',
            'address_number' => '1',
            'postal' => '43790',
            'city' => 'Massaluca',
        ]);
        $camp->forceFill(['user_id' => $provider->id])->save();

        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)
            ->assertOk()
            ->assertSee('Ihr Anbieter vor Ort')
            ->assertSee('Massaluca Host')
            ->assertSee('+34 600 111222')
            ->assertSee('Avenida Ebro 1 · 43790 Massaluca');
    }

    public function test_confirmation_shows_trip_provider_name_with_live_owner_contact(): void
    {
        $trip = $this->makeTrip();
        $trip->forceFill([
            'provider_name' => 'Harbour Host Nordics',
            'user_id' => $this->partner->id,
        ])->save();

        $document = $this->savedDocument([$this->tripCard($trip)]);
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);

        $this->get('/'.$document->locale().'/offer/'.$document->public_token)
            ->assertOk()
            ->assertSee('Harbour Host Nordics')
            ->assertSee('+49 170 000 0000')
            ->assertSee('Hafenstraße 12 · 40213 Düsseldorf');
    }

    public function test_cancelled_documents_cannot_be_confirmed(): void
    {
        $document = $this->savedDocument();
        $document->forceFill(['status' => SalesDocumentStatus::Cancelled])->save();

        $this->expectException(RuntimeException::class);
        app(SalesDocumentSender::class)->send($document, SalesDocumentOutput::Confirmation, $this->employee);
    }
}
