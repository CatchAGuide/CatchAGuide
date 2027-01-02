<?php

namespace App\Enums;

/** Switch on the Payment terms and Cancellation terms cards (Trello #1024). */
enum BookingTermsMode: string
{
    case Standard = 'cag_standard';
    case Custom = 'custom';
}
