<?php

namespace App\Services\Crm\Rules;

use App\Contracts\Crm\CaseRules;
use App\Enums\Crm\ProductType;
use Illuminate\Contracts\Container\Container;

/**
 * Picks a product's rules from config('crm.rules'); products without their own use the shared rules.
 */
class CaseRulesRegistry
{
    /** @var array<string, CaseRules> */
    private array $resolved = [];

    public function __construct(private Container $container)
    {
    }

    public function for(ProductType $product): CaseRules
    {
        return $this->resolved[$product->value] ??= $this->container->make(
            config('crm.rules.'.$product->value, SharedCaseRules::class)
        );
    }

    /**
     * @return array<string, CaseRules>
     */
    public function all(): array
    {
        $rules = [];
        foreach (ProductType::cases() as $product) {
            $rules[$product->value] = $this->for($product);
        }

        return $rules;
    }
}
