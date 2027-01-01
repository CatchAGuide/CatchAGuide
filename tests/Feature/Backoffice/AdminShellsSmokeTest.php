<?php

namespace Tests\Feature\Backoffice;

use App\Models\Employee;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Every admin page without route parameters opens in both shells: the old /admin and the new
 * /backoffice share controllers and views, so a change for one must not break the other.
 */
class AdminShellsSmokeTest extends TestCase
{
    use DatabaseTransactions;

    /**
     * Resource routes that have had no create page since before the backoffice (broken on main too;
     * both menus create these through modals or other pages). Drop an entry once its page exists.
     */
    private const KNOWN_MISSING = ['admin/guides/create', 'admin/vacations/create', 'admin/category/methods/create', 'admin/category/target-fish/create'];

    /** Pages that are not pages: downloads, exports, JSON endpoints, logout. */
    private const SKIP = ['logout', 'export', 'download', 'csv', 'pdf', 'api', 'json', 'search', 'autocomplete', 'preview', 'data'];

    public function test_every_plain_get_page_opens_in_the_old_admin_and_the_backoffice(): void
    {
        config(['crm.enabled' => true, 'backoffice.enabled' => true]);
        $this->actingAs(Employee::factory()->create(), 'employees');

        $failures = [];
        $checked = 0;
        foreach ($this->pages() as $uri) {
            $status = $this->get('/'.$uri)->getStatusCode();
            $checked++;
            if ($status >= 500) {
                $response = $this->get('/'.$uri);
                $failures[] = $status.' '.$uri.($response->exception ? ' ('.Str::limit($response->exception->getMessage(), 220).')' : '');
            }
        }

        $this->assertGreaterThan(100, $checked);
        $this->assertSame([], $failures, 'Admin pages that fail: '.implode(', ', $failures));
    }

    /**
     * @return list<string>
     */
    private function pages(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route) => in_array('GET', $route->methods(), true))
            ->filter(fn (RouteDefinition $route) => Str::startsWith((string) $route->getName(), ['admin.', 'backoffice.']))
            ->filter(fn (RouteDefinition $route) => ! str_contains($route->uri(), '{'))
            ->reject(fn (RouteDefinition $route) => Str::contains(strtolower($route->uri().' '.$route->getName()), self::SKIP))
            ->reject(fn (RouteDefinition $route) => Str::startsWith($route->uri(), ['admin/login', 'admin/password']))
            ->reject(fn (RouteDefinition $route) => in_array(Str::replaceFirst('backoffice/', 'admin/', $route->uri()), self::KNOWN_MISSING, true))
            ->map(fn (RouteDefinition $route) => $route->uri())
            ->unique()
            ->values()
            ->all();
    }
}
