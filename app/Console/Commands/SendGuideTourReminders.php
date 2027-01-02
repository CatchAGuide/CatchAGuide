<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

use App\Models\Booking;
use App\Models\EmailLog;

class SendGuideTourReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'bookings:send-guide-reminders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send reminder emails to guides 24 hours before their booking requests expire';

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        // Remind when ~24 hours remain, only on the 48h response window (D39): a request with
        // the short 24h window (tour 3 days away or less) never had 24h "left" to remind about,
        // and would otherwise get this mail a few hours before it expires.
        $now = Carbon::now();
        $twentyFourHoursLater = Carbon::now()->addHours(24);

        $query = Booking::where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '>', $now)
            ->where('expires_at', '<=', $twentyFourHoursLater)
            ->where('created_at', '<=', $now->copy()->subHours(20));

        $bookings = $query->with(['guiding.user', 'registeredUser', 'guestUser'])->get()
            ->filter(fn (Booking $booking) => $booking->created_at
                && $booking->created_at->diffInHours($booking->expires_at, true) > 24);
        
        $count = 0;
        foreach ($bookings as $booking) {
            // Get the guide from the guiding relationship
            $guide = $booking->guiding?->user;
            if (! $guide) {
                $this->warn("Skipping booking #{$booking->id}: missing guide.");
                continue;
            }
            
            // Define language and type for logging
            $language = $guide->language ?? config('app.locale');
            $type = 'guide_reminder';
            $target = 'booking_' . $booking->id;
            
            // Send the reminder email (one per guide/booking within 24h window)
            app()->setLocale($language);

            // Use the guide's email address for duplicate check so that
            // the CheckEmailLog helper matches what is stored by LogSentEmail
            if (!CheckEmailLog('guide_reminder', 'booking_' . $booking->id, $guide->email)) {
                Mail::send('mails.guide.guide_reminder', [
                    'guide' => $guide,
                    'booking' => $booking,
                    'guideName' => $guide->name,
                    'language' => $language,
                    'type' => $type,
                    'target' => $target,
                ], function ($message) use ($guide) {
                    $message->to($guide->email)
                        ->subject(__('emails.guide_reminder_to_respond_24hrs_title'));
                });
            }
            
            // Log the email
            $this->info("Sent guide reminder email to {$guide->email} for booking #{$booking->id} in {$language}");
            
            $count++;
        }

        $this->info("Sent {$count} reminder emails to guides.");
        return 0;
    }
} 