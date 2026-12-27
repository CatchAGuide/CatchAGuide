<?php

namespace App\Providers;

use Illuminate\Auth\Events\Registered;
use Illuminate\Auth\Listeners\SendEmailVerificationNotification;
use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Mail\Events\MessageSending;
use Illuminate\Mail\Events\MessageSent;
use App\Listeners\AddPlainTextAlternative;
use App\Listeners\RestrictMailRecipients;
use App\Listeners\LogSentEmail;

use App\Events\BookingStatusChanged;
use App\Listeners\BookingAcceptedListener;
use App\Listeners\SnapshotBookingTerms;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event listener mappings for the application.
     *
     * @var array<class-string, array<int, class-string>>
     */
    protected $listen = [
        Registered::class => [
            SendEmailVerificationNotification::class,
        ],
        BookingStatusChanged::class => [
            SnapshotBookingTerms::class,
            BookingAcceptedListener::class,
        ],
        MessageSending::class => [
            RestrictMailRecipients::class,
            AddPlainTextAlternative::class,
        ],
        MessageSent::class => [
            LogSentEmail::class,
        ],
    ];

    /**
     * Register any events for your application.
     *
     * @return void
     */
    public function boot()
    {
        //
    }
}
