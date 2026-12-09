<?php

namespace Tests\Feature\Support;

use App\Enums\GuideStatus;
use App\Enums\SupportTicketStatus;
use App\Http\Livewire\Customer\Support;
use App\Http\Livewire\Customer\SupportTicket as SupportTicketPage;
use App\Mail\Support\SupportTicketAdminMail;
use App\Mail\Support\SupportTicketUserMail;
use App\Models\Employee;
use App\Models\SupportTicket;
use App\Models\SupportTicketAttachment;
use App\Models\User;
use App\Services\Support\SupportTicketService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Support tickets: guides and customers open a ticket with files, reply, close; CaG answers in
 * the admin inbox; emails go both ways; files are private to the ticket's user and CaG.
 */
class SupportTicketsTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'app.url' => 'http://localhost',
            'guide_area.enabled' => true,
            'guide_area.customer_enabled' => true,
            'media_storage.private_disk' => 'local',
            'mail.admin_email' => 'ops@example.test',
        ]);
        URL::forceRootUrl('http://localhost');
        Storage::fake('local');
        Mail::fake();
    }

    private function customer(): User
    {
        return User::factory()->create(['firstname' => 'Mia', 'is_guide' => 0, 'guide_status' => null, 'language' => 'en'])->fresh();
    }

    private function openTicket(User $user, string $subject = 'Change my booking date'): SupportTicket
    {
        return app(SupportTicketService::class)->open($user, 'booking', $subject, 'Can we move the tour to Saturday?');
    }

    public function test_a_customer_opens_a_ticket_with_files_and_both_sides_get_an_email(): void
    {
        $customer = $this->customer();
        $this->actingAs($customer);

        Livewire::test(Support::class)
            ->assertSet('composing', true)
            ->set('topic', 'booking')
            ->set('subject', 'Change my booking date')
            ->set('body', 'Can we move the tour to Saturday, please?')
            ->set('files', [UploadedFile::fake()->image('screenshot.png'), UploadedFile::fake()->create('invoice.pdf', 120, 'application/pdf')])
            ->call('submit')
            ->assertHasNoErrors()
            ->assertRedirect();

        $ticket = SupportTicket::query()->where('user_id', $customer->id)->sole();
        $this->assertMatchesRegularExpression('/^CAG-\d{5,}$/', $ticket->number);
        $this->assertSame(SupportTicketStatus::Open, $ticket->status);
        $this->assertSame('en', $ticket->language);

        $files = SupportTicketAttachment::query()->whereHas('message', fn ($q) => $q->where('support_ticket_id', $ticket->id))->get();
        $this->assertSame(['screenshot.png', 'invoice.pdf'], $files->pluck('original_name')->all());
        Storage::disk('local')->assertExists($files->first()->path);
        $this->assertStringStartsWith('support-tickets/'.$ticket->id.'/', $files->first()->path);

        Mail::assertQueued(SupportTicketUserMail::class, fn ($m) => $m->hasTo($customer->email) && $m->kind === SupportTicketUserMail::OPENED);
        Mail::assertQueued(SupportTicketAdminMail::class, fn ($m) => $m->hasTo('ops@example.test') && $m->isNew);
        $this->assertDatabaseHas('admin_notifications', ['type' => 'support_ticket', 'title' => __('guide_area.support.admin.notify_new', ['number' => $ticket->number])]);

        $this->get(route('profile.support.show', $ticket))->assertOk()->assertSee('Change my booking date')->assertSee('screenshot.png');
        $this->get(route('profile.support'))->assertOk()->assertSee($ticket->number);
    }

    public function test_the_form_validates_topic_and_at_most_three_files(): void
    {
        $this->actingAs($this->customer());

        Livewire::test(Support::class)
            ->set('topic', 'refund-now')
            ->set('subject', 'Hi')
            ->set('body', 'short')
            ->set('files', array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.png"), range(1, 4)))
            ->call('submit')
            ->assertHasErrors(['topic', 'subject', 'body', 'files']);

        Livewire::test(Support::class)
            ->set('topic', 'other')
            ->set('subject', 'A zip file')
            ->set('body', 'Here is an archive with everything.')
            ->set('files', [UploadedFile::fake()->create('stuff.zip', 10, 'application/zip')])
            ->call('submit')
            ->assertHasErrors(['files.0']);

        $this->assertSame(0, SupportTicket::query()->where('user_id', auth()->id())->count());
    }

    public function test_tickets_and_files_are_private_to_their_user(): void
    {
        $owner = $this->customer();
        $ticket = app(SupportTicketService::class)->open($owner, 'payment', 'Invoice question', 'Please check my invoice.', [UploadedFile::fake()->create('invoice.pdf', 50, 'application/pdf')]);
        $file = $ticket->messages()->first()->attachments()->first();

        $this->actingAs($owner)->get(route('profile.support.file', $file))->assertOk()->assertDownload('invoice.pdf');

        $this->actingAs($this->customer());
        $this->get(route('profile.support.show', $ticket))->assertNotFound();
        $this->get(route('profile.support.file', $file))->assertNotFound();
        Livewire::test(SupportTicketPage::class, ['ticketId' => $ticket->id])->assertNotFound();
    }

    public function test_the_emails_render_with_the_ticket_and_its_link(): void
    {
        $customer = $this->customer();
        $ticket = $this->openTicket($customer);
        $message = $ticket->messages()->first();

        $user = (new SupportTicketUserMail($ticket, $message, SupportTicketUserMail::OPENED))->locale('en');
        $user->assertSeeInHtml($ticket->number);
        $user->assertSeeInHtml(route('profile.support.show', $ticket));
        $user->assertHasSubject(__('guide_area.support.mail.opened_subject', ['number' => $ticket->number, 'subject' => $ticket->subject], 'en'));

        $admin = (new SupportTicketAdminMail($ticket, $message, true))->locale('de');
        $admin->assertSeeInHtml('Can we move the tour to Saturday?');
        $admin->assertSeeInHtml(route('admin.support-tickets.show', $ticket));
        $admin->assertHasReplyTo($customer->email);
    }

    public function test_guests_are_sent_to_log_in(): void
    {
        $ticket = $this->openTicket($this->customer());

        $this->get(route('profile.support'))->assertRedirect();
        $this->get(route('profile.support.show', $ticket))->assertRedirect();
        $this->get(route('admin.support-tickets.show', $ticket))->assertRedirect();
    }

    public function test_staff_answer_marks_it_answered_and_a_user_reply_opens_it_again(): void
    {
        $customer = $this->customer();
        $ticket = $this->openTicket($customer);
        $employee = Employee::factory()->create(['name' => 'Finn Staff']);

        $this->actingAs($employee, 'employees')
            ->post(route('admin.support-tickets.reply', $ticket), ['body' => 'Saturday works, we moved it.', 'files' => [UploadedFile::fake()->image('confirmation.png')]])
            ->assertRedirect(route('admin.support-tickets.show', $ticket));

        $ticket->refresh();
        $this->assertSame(SupportTicketStatus::Answered, $ticket->status);
        Mail::assertQueued(SupportTicketUserMail::class, fn ($m) => $m->hasTo($customer->email) && $m->kind === SupportTicketUserMail::REPLIED);
        $this->assertSame(1, app(SupportTicketService::class)->answeredCount($customer));

        // The user sees the answer and closes the ticket. A closed ticket takes no message
        // (no reply box, and a forged call is refused) until the user reopens it (Trello #1011).
        $this->actingAs($customer);
        Livewire::test(SupportTicketPage::class, ['ticketId' => $ticket->id])
            ->assertSee('Saturday works, we moved it.')
            ->assertSee('confirmation.png')
            ->call('close')
            ->assertDispatched('guide-area-toast');
        $this->assertSame(SupportTicketStatus::Closed, $ticket->refresh()->status);

        Livewire::test(SupportTicketPage::class, ['ticketId' => $ticket->id])
            ->assertSee(__('guide_area.support.reopen'))
            ->assertDontSee('id="ga-sup-reply"', false)
            ->set('body', 'Sneaking in a message.')
            ->call('reply')
            ->assertHasErrors('body');
        $this->assertSame(2, $ticket->messages()->count());

        Livewire::test(SupportTicketPage::class, ['ticketId' => $ticket->id])
            ->call('reopen')
            ->assertDispatched('guide-area-toast', message: __('guide_area.support.reopened_flash'))
            ->set('body', 'One more question about the meeting point.')
            ->call('reply')
            ->assertHasNoErrors();
        $this->assertSame(SupportTicketStatus::Open, $ticket->refresh()->status);
        $this->assertNull($ticket->closed_at);
        Mail::assertQueued(SupportTicketAdminMail::class, fn ($m) => ! $m->isNew);
        $this->assertSame(3, $ticket->messages()->count());
    }

    public function test_admin_inbox_filters_searches_and_can_close_with_the_answer(): void
    {
        $customer = $this->customer();
        $waiting = $this->openTicket($customer, 'Waiting ticket subject');
        $done = $this->openTicket($customer, 'Done ticket subject');
        app(SupportTicketService::class)->close($done);
        $employee = Employee::factory()->create();
        $this->actingAs($employee, 'employees');

        // (The header's admin notifications also name tickets, so check the list itself.)
        $listed = fn (array $query) => $this->get(route('admin.support-tickets.index', $query))->assertOk()->viewData('tickets')->pluck('id');
        $this->assertTrue($listed([])->contains($waiting->id));
        $this->assertFalse($listed([])->contains($done->id));
        $this->assertTrue($listed(['status' => 'closed'])->contains($done->id));
        $this->assertSame([$waiting->id], $listed(['status' => 'all', 'q' => $waiting->number])->all());
        $this->get(route('admin.support-tickets.show', $waiting))->assertOk()->assertSee('Can we move the tour to Saturday?')->assertSee($customer->email);

        $this->post(route('admin.support-tickets.reply', $waiting), ['body' => 'Done, see you Saturday.', 'close' => '1'])->assertRedirect();
        $this->assertSame(SupportTicketStatus::Closed, $waiting->refresh()->status);

        $this->post(route('admin.support-tickets.reopen', $waiting))->assertRedirect();
        $this->assertSame(SupportTicketStatus::Open, $waiting->refresh()->status);

        auth('employees')->logout();
        $this->get(route('admin.support-tickets.show', $waiting))->assertRedirect();
    }

    public function test_guides_reach_support_from_the_sidebar(): void
    {
        $guide = User::factory()->create(['is_guide' => 1, 'guide_status' => GuideStatus::VERIFIED, 'language' => 'de'])->fresh();
        $guide->forceFill(['guide_area_beta' => true])->save();
        $ticket = $this->openTicket($guide);
        app(SupportTicketService::class)->replyAsStaff($ticket, Employee::factory()->create(), 'Antwort');

        $this->actingAs($guide->fresh())
            ->get(route('profile.support'))
            ->assertOk()
            ->assertSee(route('profile.support'), false)
            ->assertSee('ga-sidebar__badge--warning', false)
            ->assertDontSee('offers-page-header__search', false)
            ->assertDontSee(route('additional.contact').'" class="ga-btn ga-btn--outline', false);
    }
}
