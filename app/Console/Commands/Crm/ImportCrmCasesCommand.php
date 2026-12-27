<?php

namespace App\Console\Commands\Crm;

use App\Services\Crm\CaseSources;
use App\Services\Crm\CaseSync;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Takes legacy records over as cases (D2), through the same sync as daily operation. The full
 * import runs once, after all phases are accepted and the test cases are deleted (D42); --limit
 * takes only the newest records, for a phase's 20 test cases. Try it with --dry-run first.
 */
class ImportCrmCasesCommand extends Command
{
    protected $signature = 'crm:import
        {source : Source type from config(crm.sources), e.g. booking}
        {--limit= : Only the newest N records (test cases of a phase)}
        {--closed-before= : Y-m-d: Booked/Completed records created before this date start as Closed (D2)}
        {--dry-run : Count what would be imported per status, write nothing}';

    protected $description = 'Create or update CRM cases for the records of one legacy source';

    public function handle(CaseSources $sources, CaseSync $sync): int
    {
        $adapter = $sources->forType($this->argument('source'));
        if ($adapter === null) {
            $known = implode(', ', array_keys($sources->all())) ?: 'none yet';
            $this->error('Unknown source "'.$this->argument('source').'". Known sources: '.$known.'.');

            return self::FAILURE;
        }

        $closedBefore = $this->option('closed-before') ? Carbon::parse($this->option('closed-before'))->startOfDay() : null;
        $limit = $this->option('limit') !== null ? max(1, (int) $this->option('limit')) : null;
        $dryRun = (bool) $this->option('dry-run');
        $counts = [];

        $handle = function (Collection $records) use ($adapter, $sync, $dryRun, $closedBefore, &$counts) {
            foreach ($records as $record) {
                if (! $adapter->syncs($record)) {
                    $status = null;
                } else {
                    $status = $dryRun ? $adapter->statusFor($record, null) : $sync->sync($record, true, $closedBefore)?->status;
                }
                $key = $status?->value ?? 'skipped';
                $counts[$key] = ($counts[$key] ?? 0) + 1;
            }
        };

        $query = $adapter->importQuery();
        if ($limit !== null) {
            $handle($query->reorder()->latest($query->getModel()->getKeyName())->limit($limit)->get());
        } else {
            $query->chunkById(200, $handle);
        }

        ksort($counts);
        $this->table(['Status', 'Records'], collect($counts)->map(fn (int $n, string $status) => [$status, $n])->values()->all());
        $this->info(($dryRun ? 'Dry run: nothing written. ' : '').array_sum($counts).' records.');

        return self::SUCCESS;
    }
}
