<?php

namespace App\Providers;

use App\Listeners\Crm\SyncCrmCase;
use App\Listeners\Crm\SyncOfferToCase;
use App\Models\SalesDocumentEvent;
use App\Services\Crm\CaseSources;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/**
 * Sales CRM wiring: every legacy model with an adapter (config('crm.sources')) syncs its case
 * when saved, and offer events move camp/trip requests along (SyncOfferToCase). While CRM_ENABLED
 * is off, nothing is resolved: the listeners return before touching an adapter.
 */
class CrmServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One set of adapters per request, not one per saved model.
        $this->app->scoped(CaseSources::class);
    }

    public function boot(): void
    {
        Event::listen('eloquent.saved: *', function (string $event, array $payload) {
            $record = $payload[0] ?? null;
            if (! config('crm.enabled') || ! $record instanceof Model) {
                return;
            }
            if ($this->app->make(CaseSources::class)->forRecord($record) !== null) {
                $this->app->make(SyncCrmCase::class)($record);
            }
        });

        SalesDocumentEvent::created(function (SalesDocumentEvent $event) {
            if (config('crm.enabled')) {
                $this->app->make(SyncOfferToCase::class)($event);
            }
        });
    }
}
