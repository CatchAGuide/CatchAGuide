<?php

namespace Tests\Feature\Admin;

use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Employee sign-in: a plain split layout, not indexable, no made-up figures; "Keep me signed in"
 * works, and an unknown address gets the same answer as a wrong password (no account probing).
 */
class AdminLoginPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_the_login_page_renders_the_form_and_is_not_indexable(): void
    {
        $this->get(route('admin.auth.logins'))
            ->assertOk()
            ->assertSee('<meta name="robots" content="noindex, nofollow">', false)
            ->assertSee('name="email"', false)
            ->assertSee('name="password"', false)
            ->assertSee('name="remember"', false)
            ->assertSee(__('admin.auth.heading'))
            ->assertSee(__('admin.auth.aside_title'))
            ->assertDontSee('Sash')
            ->assertDontSee('+18%');
    }

    public function test_keep_me_signed_in_sets_the_remember_cookie(): void
    {
        $employee = Employee::factory()->create(['password' => Hash::make('secret-pass')]);

        $response = $this->post(route('admin.auth.login'), ['email' => $employee->email, 'password' => 'secret-pass', 'remember' => '1']);

        $response->assertRedirect();
        $this->assertTrue(Auth::guard('employees')->check());
        $this->assertNotNull($employee->fresh()->remember_token);
        $this->assertNotEmpty(array_filter(
            $response->headers->getCookies(),
            fn ($cookie) => str_starts_with($cookie->getName(), 'remember_employees_'),
        ));
    }

    public function test_an_unknown_address_gets_the_same_error_as_a_wrong_password(): void
    {
        $employee = Employee::factory()->create(['password' => Hash::make('secret-pass')]);

        $this->from(route('admin.auth.logins'))
            ->post(route('admin.auth.login'), ['email' => $employee->email, 'password' => 'wrong-pass'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);

        $this->from(route('admin.auth.logins'))
            ->post(route('admin.auth.login'), ['email' => 'nobody-'.uniqid().'@example.test', 'password' => 'wrong-pass'])
            ->assertSessionHasErrors(['email' => __('auth.failed')]);
    }
}
