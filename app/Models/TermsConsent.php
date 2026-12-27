<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Proof that the customer agreed to the terms (AGB) when booking or requesting (CRM D41). One row
 * per booking, camp or trip request and voucher order or request; written by TermsConsentRecorder.
 */
class TermsConsent extends Model
{
    public const METHOD_SUBMIT_NOTICE = 'submit_notice';

    public const METHOD_CHECKBOX = 'checkbox';

    public $timestamps = false;

    protected $fillable = ['consentable_type', 'consentable_id', 'method', 'terms_version', 'language', 'accepted_at'];

    protected $casts = ['accepted_at' => 'datetime'];

    public function consentable(): MorphTo
    {
        return $this->morphTo();
    }
}
