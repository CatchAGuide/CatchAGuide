<?php

namespace App\Presenters\Guide;

use App\Models\Booking;
use App\Models\FinanceItem;
use App\Presenters\Booking\GuideBookingPresenter;
use App\Services\Guide\Area\GuideEarningsService;

/**
 * One commission invoice (Guide Area › Invoices & commission and /api/guide/invoices).
 * Read-only from today's finance rows (plan D-1 is still open).
 */
class GuideInvoicePresenter
{
    public function __construct(
        private readonly GuideEarningsService $earnings,
        private readonly GuideBookingPresenter $money,
    ) {}

    /** @return array<string, mixed> */
    public function present(FinanceItem $item): array
    {
        $booking = $item->billable instanceof Booking ? $item->billable : null;
        $amounts = $this->earnings->amounts($item);
        $tourDate = $booking?->getBookingDate();
        $sent = $item->invoice_sent_at ?? $item->created_at;

        return [
            'id' => (int) $item->id,
            'number' => $item->invoice_number ?: '#'.$item->billable_id,
            'booking_id' => (int) $item->billable_id,
            'tour' => (string) ($booking?->guiding?->title ?? ''),
            'tour_date' => $tourDate?->toDateString(),
            'sent_at' => $sent?->toDateString(),
            'due_at' => $item->invoice_due_at?->toDateString(),
            'gross' => round($amounts['gross'], 2),
            'commission' => round($amounts['commission'], 2),
            'status' => $this->earnings->invoiceStatus($item),
            // The invoice page needs the site session (GuideInvoiceController).
            'view_url' => route('guide.area.invoices.show', $item->id),
            // Display strings in the current locale (page only).
            'tour_date_label' => $tourDate?->translatedFormat('j M Y'),
            'sent_label' => $sent?->translatedFormat('j M Y'),
            'due_label' => $item->invoice_due_at?->translatedFormat('j M'),
            'gross_label' => $this->money->money($amounts['gross']),
            'commission_label' => $this->money->money($amounts['commission']),
        ];
    }
}
