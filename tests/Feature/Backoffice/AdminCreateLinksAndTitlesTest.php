<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * The four resource "create" links that used to 500 now lead to where those things are really
 * created, in both shells; and the old pages' titles follow the admin language.
 */
class AdminCreateLinksAndTitlesTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        config(['backoffice.enabled' => true]);
        $this->actingAs(Employee::factory()->create(), 'employees');
    }

    public function test_create_links_redirect_to_where_the_thing_is_created_in_both_shells(): void
    {
        $cases = [
            'guides/create' => ['request-as-guide', 'admin.create_elsewhere.guides'],
            'category/methods/create' => ['settings/attributes/methods', 'admin.create_elsewhere.methods'],
            'category/target-fish/create' => ['settings/attributes/targets', 'admin.create_elsewhere.target_fish'],
            'vacations/create' => ['vacations?create=1', null],
        ];

        foreach (['admin', 'backoffice'] as $shell) {
            foreach ($cases as $path => [$target, $message]) {
                $response = $this->get("/{$shell}/{$path}");
                $response->assertRedirect(url("/{$shell}/{$target}"));
                if ($message !== null) {
                    $response->assertSessionHas('info', __($message));
                }
            }
        }
    }

    public function test_the_create_notice_shows_in_both_layouts(): void
    {
        foreach (['admin', 'backoffice'] as $shell) {
            $this->followingRedirects()->get("/{$shell}/guides/create")
                ->assertOk()
                ->assertSee(__('admin.create_elsewhere.guides'));
        }
    }

    public function test_old_page_titles_follow_the_admin_language(): void
    {
        app()->setLocale('en');
        $this->withSession(['locale' => 'en'])->get('/admin/bookings')
            ->assertOk()->assertSee('All bookings')->assertDontSee('Alle Buchungen');
        $this->withSession(['locale' => 'en'])->get('/backoffice/guides')
            ->assertOk()->assertSee('All guides');

        $this->withSession(['locale' => 'de'])->get('/admin/bookings')
            ->assertOk()->assertSee('Alle Buchungen');

        // The backoffice has its own tours list; its title follows the language too.
        $this->withSession(['locale' => 'en'])->get('/backoffice/bookings')
            ->assertOk()->assertSee('Tour bookings')->assertDontSee('Tourbuchungen');
        $this->withSession(['locale' => 'de'])->get('/backoffice/bookings')
            ->assertOk()->assertSee('Tourbuchungen');
    }
}
