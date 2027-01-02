<?php

namespace App\Models\Crm;

use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One saved version of the Rules & logic page (App\Services\Crm\Rules\RuleSetStore).
 * The CRM workflow doesn't read it yet.
 */
class CrmRuleSet extends Model
{
    protected $fillable = ['rules', 'changes', 'employee_id'];

    protected $casts = [
        'rules' => 'array',
        'changes' => 'array',
    ];

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
