<?php

namespace App\Console\Commands;

use App\Enums\LegalPage;
use App\Services\Legal\LegalPageStaticImporter;
use Illuminate\Console\Command;

class ImportStaticLegalPages extends Command
{
    protected $signature = 'legal:import-static';

    protected $description = 'Copy the static Imprint and Privacy Policy text into the admin-editable sections (skips pages that already have sections)';

    public function handle(LegalPageStaticImporter $importer): int
    {
        foreach ([LegalPage::Imprint, LegalPage::Privacy] as $page) {
            $created = $importer->importIfEmpty($page);
            $this->line(sprintf('%s: %s', $page->value, $created > 0 ? "{$created} section(s) imported" : 'already has sections, skipped'));
        }

        return self::SUCCESS;
    }
}
