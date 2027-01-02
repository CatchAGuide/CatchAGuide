<?php

namespace Tests\Feature\CrmOn;

use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Assert;
use Throwable;

/**
 * Reruns an existing test class with the CRM switched on. The CRM syncs on every save of a
 * booking, request, voucher order or contact message and only reports its own errors (it never
 * blocks the save, D1), so a passing flow could still hide a broken sync: an exception reported
 * from CRM code fails the test. (The fake also records expected 403/404s; those are not the CRM's.)
 */
trait RunsWithCrmOn
{
    protected function setUp(): void
    {
        parent::setUp();

        config(['crm.enabled' => true]);
        Exceptions::fake();
    }

    protected function assertPostConditions(): void
    {
        parent::assertPostConditions();

        $crm = array_filter(
            Exceptions::reported(),
            fn (Throwable $e) => str_contains($e->getFile().' '.$e->getTraceAsString(), DIRECTORY_SEPARATOR.'Crm'.DIRECTORY_SEPARATOR),
        );

        Assert::assertSame([], array_map(fn (Throwable $e) => $e::class.': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine(), array_values($crm)), 'The CRM reported errors.');
    }
}
