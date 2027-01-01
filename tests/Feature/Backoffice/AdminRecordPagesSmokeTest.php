<?php

namespace Tests\Feature\Backoffice;

use App\Enums\LegalPage;
use App\Models\CategoryEntity;
use App\Models\Employee;
use App\Models\Faq;
use App\Models\Method;
use App\Models\Payment;
use App\Models\Review;
use App\Models\Target;
use App\Models\Vacation;
use App\Services\Admin\ListingAttributeRegistry;
use BackedEnum;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use ReflectionNamedType;
use Tests\TestCase;
use Throwable;

/**
 * Every admin page that opens one record (a booking, guide, case, camp, offer, …) opens in both
 * shells for the newest record of its type. Route parameters are filled from the controller's
 * model or enum type hints; a page whose parameter can't be filled that way is left out.
 *
 * Runs against the local database (read-only GETs inside a transaction), so it checks real data,
 * not just factories.
 */
class AdminRecordPagesSmokeTest extends TestCase
{
    use DatabaseTransactions;

    /** @var array<string, list<list<int|string|null>>> */
    private array $explicit = [];

    /** Not pages: downloads, exports, JSON endpoints, previews, actions that answer GET. */
    private const SKIP = ['logout', 'export', 'download', 'csv', 'pdf', 'api', 'json', 'search', 'autocomplete', 'preview', 'data', 'delete', 'destroy', 'remove', 'toggle', 'impersonate', 'login-as', 'resend', 'send', 'approve', 'reject', 'accept', 'decline', 'duplicate', 'restore', 'sync', 'print', 'stream', 'file', 'image', 'calendar-events'];

    /**
     * Read-only pages whose controllers take an untyped id: the values to open them with, keyed by
     * the shell-relative URI. Each entry lists one or more parameter sets.
     *
     * @return array<string, list<list<int|string|null>>>
     */
    private function explicitPages(): array
    {
        $latest = fn ($query) => $query->latest('id')->value('id');
        $faq = Faq::query()->whereNotNull('page')->latest('id')->first();

        return [
            'category/country/{country}/edit' => [[$latest(CategoryEntity::countries())]],
            'category/region/{region}/edit' => [[$latest(CategoryEntity::regions())]],
            'category/city/{city}/edit' => [[$latest(CategoryEntity::cities())]],
            'category/country/{country}' => [[$latest(CategoryEntity::countries())]],
            'category/region/{region}' => [[$latest(CategoryEntity::regions())]],
            'category/city/{city}' => [[$latest(CategoryEntity::cities())]],
            'category/methods/{method}/edit' => [[$latest(Method::query())]],
            'category/target-fish/{target_fish}/edit' => [[$latest(Target::query())]],
            'reviews/{review}' => [[$latest(Review::withAutomatic())]],
            'vacations/{vacation}/edit' => [[$latest(Vacation::query())]],
            'payments/showoutpayments/{id}' => [[$latest(Payment::query())]],
            'faq/create/{page}' => [[$faq?->page]],
            'faq/edit/{faq}/{page}' => [[$faq?->id, $faq?->page]],
            'terms/{legalPage}/create' => array_map(fn (LegalPage $page) => [$page->value], LegalPage::cases()),
            'settings/attributes/{type}' => array_map(fn (string $slug) => [$slug], ListingAttributeRegistry::slugs()),
        ];
    }

    public function test_every_record_page_opens_in_the_old_admin_and_the_backoffice(): void
    {
        config(['crm.enabled' => true, 'backoffice.enabled' => true]);
        $this->actingAs(Employee::factory()->create(), 'employees');

        $failures = [];
        $checked = 0;
        foreach ($this->pages() as $uri) {
            $response = $this->get('/'.$uri);
            $checked++;
            if ($response->getStatusCode() >= 500) {
                $failures[] = $response->getStatusCode().' '.$uri.($response->exception ? ' ('.Str::limit($response->exception->getMessage(), 220).')' : '');
            }
        }

        if (getenv('SMOKE_VERBOSE')) {
            fwrite(STDERR, "\nRecord pages checked: {$checked}\n");
        }
        $this->assertGreaterThan(40, $checked, 'Too few record pages could be filled in.');
        $this->assertSame([], $failures, 'Admin record pages that fail: '.implode(' | ', $failures));
    }

    /**
     * @return list<string>
     */
    private function pages(): array
    {
        $this->explicit = $this->explicitPages();
        $pages = [];
        foreach (Route::getRoutes()->getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true)
                || ! Str::startsWith((string) $route->getName(), ['admin.', 'backoffice.'])
                || ! str_contains($route->uri(), '{')
                || Str::contains(strtolower($route->uri().' '.$route->getName()), self::SKIP)) {
                continue;
            }
            $relative = preg_replace('#^(admin|backoffice)/#', '', $route->uri());
            if (isset($this->explicit[$relative])) {
                foreach ($this->explicit[$relative] as $values) {
                    if (in_array(null, $values, true)) {
                        continue;
                    }
                    $uri = $route->uri();
                    foreach ($values as $value) {
                        $uri = preg_replace('/\{\w+\}/', rawurlencode((string) $value), $uri, 1);
                    }
                    $pages[] = $uri;
                }

                continue;
            }

            $uri = $this->fill($route);
            if ($uri !== null) {
                $pages[] = $uri;
            } elseif (getenv('SMOKE_VERBOSE')) {
                fwrite(STDERR, 'Not filled: '.$route->uri()."\n");
            }
        }

        return array_values(array_unique($pages));
    }

    private function fill(RouteDefinition $route): ?string
    {
        $hints = [];
        try {
            foreach ($route->signatureParameters() as $parameter) {
                $type = $parameter->getType();
                if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                    $hints[$parameter->getName()] = $type->getName();
                }
            }
        } catch (Throwable) {
            return null;
        }

        $uri = $route->uri();
        preg_match_all('/\{(\w+)(\??)\}/', $uri, $matches, PREG_SET_ORDER);
        foreach ($matches as [$placeholder, $name, $optional]) {
            if ($optional === '?') {
                $uri = str_replace('/'.$placeholder, '', $uri);

                continue;
            }
            $value = $this->valueFor($hints[$name] ?? $hints[Str::camel($name)] ?? null);
            if ($value === null) {
                return null;
            }
            $uri = str_replace($placeholder, rawurlencode((string) $value), $uri);
        }

        return $uri;
    }

    private function valueFor(?string $class): int|string|null
    {
        if ($class === null) {
            return null;
        }
        if (is_subclass_of($class, BackedEnum::class)) {
            return $class::cases()[0]->value;
        }
        if (! is_subclass_of($class, Model::class)) {
            return null;
        }

        try {
            $model = new $class;
            $record = $class::query()->latest($model->getKeyName())->first();

            return $record?->getRouteKey();
        } catch (Throwable) {
            return null;
        }
    }
}
