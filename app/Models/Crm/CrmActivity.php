<?php

namespace App\Models\Crm;

use App\Enums\Crm\ActivityType;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One timeline row of a case: note, call, status change, task done, follow-up or owner change.
 * Rows are never edited. employee_id empty = done by the system.
 */
class CrmActivity extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'crm_activities';

    protected $fillable = [
        'case_id',
        'type',
        'task_key',
        'body',
        'meta',
        'employee_id',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => ActivityType::class,
            'meta' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function crmCase(): BelongsTo
    {
        return $this->belongsTo(CrmCase::class, 'case_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class)->withTrashed();
    }
}
