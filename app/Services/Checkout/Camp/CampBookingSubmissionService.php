<?php

namespace App\Services\Checkout\Camp;

use App\Mail\Admin\CampCheckoutAdminMail;
use App\Mail\Guest\CampCheckoutGuestMail;
use App\Models\Camp;
use App\Models\CampVacationBooking;
use App\Models\User;
use App\Presenters\Vacation\CampQuotePresenter;
use App\Services\Legal\TermsConsentRecorder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Turns a validated camp checkout into a camp request (CampVacationBooking, handled in the
 * admin's camp request list) with the server-side estimate, and notifies the guest (camp checkout
 * confirmation) and the admin (camp request notification), both in the guest's language.
 */
class CampBookingSubmissionService
{
    public function __construct(
        private readonly CampQuotePresenter $presenter,
        private readonly TermsConsentRecorder $consents,
    ) {}

    /**
     * @param  array{first_name: string, last_name: string, email: string, country_code: string, phone: string}  $contact
     */
    public function submit(
        Camp $camp,
        CampCheckoutQuote $quote,
        ?string $arrivalDate,
        array $contact,
        string $guestMessage,
        ?User $currentUser,
        string $locale,
        array $tourDays = [],
        array $boatDays = [],
    ): CampVacationBooking {
        $total = $quote->total();
        $summary = $this->presenter->summary(
            $arrivalDate,
            $quote->nights,
            $quote->persons,
            $quote->lines,
            $total,
            $guestMessage,
            $tourDays,
            $boatDays,
        );

        $booking = CampVacationBooking::create([
            'source_type' => CampVacationBooking::SOURCE_CAMP,
            'source_id' => $camp->id,
            'preferred_date' => $arrivalDate !== null && $arrivalDate !== '' ? $arrivalDate : null,
            'nights' => $quote->nights,
            'number_of_persons' => $quote->persons,
            'accommodation_id' => $quote->lineId('accommodation'),
            'rental_boat_id' => $quote->lineId('boat'),
            'guiding_id' => $quote->lineId('tour'),
            'special_offer_id' => $quote->lineId('special'),
            'estimated_total' => $total > 0 ? $total : null,
            'currency' => $quote->currency,
            'price_breakdown' => $quote->lines,
            'name' => trim($contact['first_name'].' '.$contact['last_name']),
            'first_name' => $contact['first_name'],
            'last_name' => $contact['last_name'],
            'email' => $contact['email'],
            'user_id' => $currentUser?->getKey(),
            'language' => $locale,
            'phone_country_code' => $contact['country_code'],
            'phone' => $contact['phone'],
            'message' => $summary,
            'status' => CampVacationBooking::STATUS_NEW,
        ]);

        $booking->setRelation('user', $currentUser);
        $this->consents->record($booking, $locale);

        if (! app()->environment('local')) {
            $this->notify($booking, $camp, $guestMessage);
        }

        return $booking;
    }

    private function notify(CampVacationBooking $booking, Camp $camp, string $guestMessage): void
    {
        $locale = $booking->customerLocale();

        $mails = [
            [$booking->email, (new CampCheckoutGuestMail($booking, $camp, $guestMessage))->locale($locale)],
            [config('mail.admin_email'), (new CampCheckoutAdminMail($booking, $camp, $guestMessage))->locale($locale)],
        ];

        foreach ($mails as [$recipient, $mail]) {
            try {
                Mail::to($recipient)->send($mail);
            } catch (Throwable $e) {
                Log::error('Camp checkout mail failed', [
                    'camp_vacation_booking_id' => $booking->id,
                    'mail' => $mail::class,
                    'error' => $e->getMessage(),
                ]);
            }
        }
    }
}
