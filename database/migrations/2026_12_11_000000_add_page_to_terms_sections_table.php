<?php

use App\Enums\LegalPage;
use App\Services\Legal\LegalPageStaticImporter;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('terms_sections', function (Blueprint $table) {
            $table->string('page', 20)->default(LegalPage::Terms->value)->after('id');
            $table->index(['page', 'sort_order']);
        });

        // Copy today's static Imprint and Privacy Policy text into the new tables,
        // so admins start from the live wording instead of an empty list.
        try {
            $importer = app(LegalPageStaticImporter::class);
            $importer->importIfEmpty(LegalPage::Imprint);
            $importer->importIfEmpty(LegalPage::Privacy);
        } catch (Throwable $e) {
            // The pages fall back to their static views while their tables are empty,
            // so a failed import never takes a page down. Re-run with `php artisan legal:import-static`.
            Log::warning('Legal page static import failed during migration', ['message' => $e->getMessage()]);
        }
    }

    public function down(): void
    {
        $ids = DB::table('terms_sections')
            ->where('page', '!=', LegalPage::Terms->value)
            ->pluck('id');
        DB::table('terms_sections')->whereIn('id', $ids)->delete();

        Schema::table('terms_sections', function (Blueprint $table) {
            $table->dropIndex(['page', 'sort_order']);
            $table->dropColumn('page');
        });
    }
};
