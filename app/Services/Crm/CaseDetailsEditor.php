<?php

namespace App\Services\Crm;

use App\Enums\Crm\ActivityType;
use App\Models\Crm\CrmCase;
use App\Models\Employee;
use InvalidArgumentException;

/**
 * Customer and request data of a case entered by hand, until it has its legacy record (first offer
 * or voucher order). From then on the record is the source (D1) and the sync keeps the case in step.
 */
class CaseDetailsEditor
{
    public const FIELDS = ['customer_name', 'customer_email', 'customer_phone', 'language', 'listing_id', 'guests', 'travel_from', 'travel_to'];

    public function __construct(private CaseWorkflow $workflow)
    {
    }

    public static function editable(CrmCase $case): bool
    {
        return $case->source_id === null && $case->status->isOpen();
    }

    /**
     * @param  array<string, mixed>  $data  validated FIELDS
     */
    public function update(CrmCase $case, array $data, Employee $by): CrmCase
    {
        if (! self::editable($case)) {
            throw new InvalidArgumentException(__('crm.details.errors.has_record'));
        }

        $case->fill(array_intersect_key($data, array_flip(self::FIELDS)));
        $changed = array_keys($case->getDirty());
        if ($changed === []) {
            return $case;
        }

        $case->save();
        $this->workflow->log($case, ActivityType::Note, $by, __('crm.details.changed', [
            'fields' => implode(', ', array_map(fn (string $field) => __('crm.details.fields.'.$field), $changed)),
        ]));

        return $case;
    }
}
