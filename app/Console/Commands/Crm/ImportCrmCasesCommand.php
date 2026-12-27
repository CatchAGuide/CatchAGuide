<?php

namespace App\Console\Commands\Crm;

use App\Services\Crm\CaseSources;
use App\Services\Crm\CaseSync;
use Illuminate\Console\Command;

/**
 * Takes legacy records over as cases (D2), through the same sync as daily operation. Runs once,
 * after all phases are accepted and the test cases are deleted (D42). Try it with --dry-run first.
 */
class ImportCrmCasesCommand extends Command
{
    protected $signature = 'crm:import
        {source : Source type from config(crm.sources), e.g. booking}
        {--dry-run : Count what would be imported per status, write nothing}';

    protected $description = 'Create or update CRM cases for every record of one legacy source';

    public function handle(CaseSources $sources, CaseSync $sync): int
    {
        $adapter = $sources->forType($this->argument('source'));
        if ($adapter === null) {
            $known = implode(', ', array_keys($sources->all())) ?: 'none yet';
            $this->error('Unknown source "'.$this->argument('source').'". Known sources: '.$known.'.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $counts = [];

        $adapter->importQuery()->chunkById(200, function ($records) use ($adapter, $sync, $dryRun, &$counts) {
            foreach ($records as $record) {
                $status = $dryRun ? $adapter->statusFor($record, null) : $sync->sync($record)?->status;
                $key = $status?->value ?? 'skipped';
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        });

        ksort($counts);
        $this->table(['Status', 'Records'], collect($counts)->map(fn (int $n, string $status) => [$status, $n])->values()->all());
        $this->info(($dryRun ? 'Dry run: nothing written. ' : '').array_sum($counts).' records.');

        return self::SUCCESS;
    }
}
