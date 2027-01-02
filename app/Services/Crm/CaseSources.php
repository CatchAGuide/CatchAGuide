<?php

namespace App\Services\Crm;

use App\Contracts\Crm\CaseSourceAdapter;
use App\Models\Crm\CrmCase;
use Illuminate\Contracts\Container\Container;
use Illuminate\Database\Eloquent\Model;

/**
 * The legacy record adapters listed in config('crm.sources'), found by source type or model.
 */
class CaseSources
{
    /** @var array<string, CaseSourceAdapter>|null */
    private ?array $adapters = null;

    public function __construct(private Container $container)
    {
    }

    /**
     * @return array<string, CaseSourceAdapter> keyed by source type
     */
    public function all(): array
    {
        if ($this->adapters === null) {
            $this->adapters = [];
            foreach (config('crm.sources', []) as $class) {
                /** @var CaseSourceAdapter $adapter */
                $adapter = $this->container->make($class);
                $this->adapters[$adapter->sourceType()] = $adapter;
            }
        }

        return $this->adapters;
    }

    public function forType(?string $sourceType): ?CaseSourceAdapter
    {
        return $sourceType === null ? null : ($this->all()[$sourceType] ?? null);
    }

    public function forRecord(Model $record): ?CaseSourceAdapter
    {
        foreach ($this->all() as $adapter) {
            if ($record instanceof ($adapter->modelClass())) {
                return $adapter;
            }
        }

        return null;
    }

    /**
     * The case's legacy record, or null for a case without one (or without an adapter yet).
     */
    public function recordOf(CrmCase $case): ?Model
    {
        $adapter = $this->forType($case->source_type);
        if ($adapter === null || $case->source_id === null) {
            return null;
        }

        return $adapter->modelClass()::query()->find($case->source_id);
    }
}
