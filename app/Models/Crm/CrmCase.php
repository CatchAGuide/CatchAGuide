<?php

namespace App\Models\Crm;

use App\Enums\Crm\CaseChannel;
use App\Enums\Crm\CaseStatus;
use App\Enums\Crm\ProcessType;
use App\Enums\Crm\ProductType;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One sales case (crm_cases). Legacy tables stay the source (D1): source_type / source_id
 * point to the legacy record once there is one. Layout and columns: docs/crm/crm-3-database.
 *
 * @property CaseStatus $status
 * @property ProductType $product_type
 * @property ProcessType $process_type
 * @property CaseChannel $channel
 */
class CrmCase extends Model
{
    protected $table = 'crm_cases';

    protected $fillable = [
        'case_number',
        'product_type',
        'process_type',
        'source_type',
        'source_id',
        'status',
        'status_changed_at',
        'lost_reason',
        'linked_case_id',
        'owner_id',
        'follow_up_date',
        'reminder_count',
        'opened_at',
        'channel',
        'customer_name',
        'customer_email',
        'customer_phone',
        'language',
        'listing_type',
        'listing_id',
        'travel_from',
        'travel_to',
        'guests',
        'request_details',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'status' => CaseStatus::class,
            'product_type' => ProductType::class,
            'process_type' => ProcessType::class,
            'channel' => CaseChannel::class,
            'status_changed_at' => 'datetime',
            'opened_at' => 'datetime',
            'follow_up_date' => 'date',
            'travel_from' => 'date',
            'travel_to' => 'date',
            'request_details' => 'array',
            'reminder_count' => 'integer',
            'guests' => 'integer',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'owner_id')->withTrashed();
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(Employee::class, 'created_by_id')->withTrashed();
    }

    public function linkedCase(): BelongsTo
    {
        return $this->belongsTo(self::class, 'linked_case_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class, 'case_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', CaseStatus::openValues());
    }

    /**
     * Search by name, email, phone, case number, listing title (tour, camp, trip) or the request text of a
     * hand-made case (the mockup's "Name, no., request").
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($term)).'%';

        return $query->where(function (Builder $q) use ($like) {
            $q->where('case_number', 'like', $like)
                ->orWhere('customer_name', 'like', $like)
                ->orWhere('customer_email', 'like', $like)
                ->orWhere('customer_phone', 'like', $like)
                // JSON compares case-sensitively (binary collation), so both sides are lowercased.
                ->orWhereRaw("lower(json_unquote(json_extract(request_details, '$.request'))) like ?", [mb_strtolower($like)]);
            foreach (ProductType::cases() as $product) {
                $model = $product->listingModel();
                if ($model !== null) {
                    $q->orWhere(fn (Builder $listing) => $listing
                        ->where('listing_type', $product->value)
                        ->whereIn('listing_id', $model::query()->select('id')->where('title', 'like', $like)));
                }
            }
        });
    }

    public function isOpened(): bool
    {
        return $this->opened_at !== null;
    }

    public function statusLabel(): string
    {
        return $this->status->label($this->product_type);
    }

    /**
     * email_logs.target of emails sent from this case.
     */
    public function emailTarget(): string
    {
        return 'crm_case_'.$this->id;
    }
}
