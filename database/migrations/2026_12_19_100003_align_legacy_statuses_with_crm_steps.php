<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

// Step 1.6: legacy status values follow the CRM steps (D30), tours get "expired" (D33).
// Old values are kept in crm_legacy_status_backup, so down() restores them exactly.
// Ships in the same release as the code that reads the new values.
return new class extends Migration
{
    private const BACKUP = 'crm_legacy_status_backup';

    public function up(): void
    {
        if (Schema::hasTable(self::BACKUP)) {
            return; // already done
        }
        Schema::create(self::BACKUP, function (Blueprint $table) {
            $table->id();
            $table->string('table_name', 40);
            $table->unsignedBigInteger('row_id');
            $table->string('status')->nullable();
            $table->string('done_reason', 20)->nullable();
            $table->unique(['table_name', 'row_id']);
        });

        // A hand-made camp or trip case may have no phone yet when its first offer creates the record.
        foreach (['camp_vacation_bookings', 'trip_bookings'] as $t) {
            Schema::table($t, function (Blueprint $table) {
                $table->string('phone_country_code', 10)->nullable()->change();
                $table->string('phone', 20)->nullable()->change();
                $table->string('status', 20)->default('new')->change();
            });
        }
        Schema::table('trip_bookings', function (Blueprint $table) {
            $table->date('preferred_date')->nullable()->change();
            $table->text('message')->nullable()->change();
        });
        Schema::table('contact_submissions', fn (Blueprint $table) => $table->string('status', 20)->default('new')->change());

        try {
            DB::transaction(fn () => $this->convert());
        } catch (\Throwable $e) {
            Schema::drop(self::BACKUP); // so the migration can run again after a fix
            throw $e;
        }
    }

    private function convert(): void
    {
        $today = Carbon::today()->toDateString();
        $map = [];

        // Tours: "cancelled" without cancelled_by was set by the expiry job -> expired.
        foreach (DB::table('bookings')->whereIn('status', ['cancelled', 'storniert'])->get(['id', 'status', 'cancelled_by']) as $b) {
            if ($b->status === 'storniert') {
                $map['bookings'][$b->id] = 'cancelled';
            } elseif ($b->cancelled_by === null) {
                $map['bookings'][$b->id] = 'expired';
            }
        }

        // Camps and trips.
        foreach (['camp_vacation_bookings' => 'camp_request', 'trip_bookings' => 'trip_request'] as $t => $source) {
            $sentOffer = DB::table('sales_documents')->where('source_type', $source)
                ->whereIn('status', ['sent', 'viewed', 'accepted'])->pluck('source_id')->flip();
            $offerEnd = DB::table('sales_documents')->where('source_type', $source)
                ->whereIn('status', ['accepted', 'confirmed'])->whereNotNull('travel_to')
                ->orderBy('id')->pluck('travel_to', 'source_id');
            $nights = $t === 'trip_bookings' ? DB::table('trips')->pluck('duration_nights', 'id') : collect();
            foreach (DB::table($t)->get() as $r) {
                $map[$t][$r->id] = match (true) {
                    $r->status === 'open' => 'new',
                    $r->status === 'in_process' => isset($sentOffer[$r->id]) ? 'offer_sent' : 'clarifying',
                    $r->status === 'done' && $r->done_reason === 'booked' => $this->bookedOrClosed($r, $t, $offerEnd, $nights, $today),
                    $r->status === 'done' && $r->done_reason === 'no_reply' => 'lost',
                    $r->status === 'done' => 'closed',    // no reason recorded: finished before the CRM (decided 27 Dec 2026)
                    default => null,
                };
            }
        }

        // Vouchers: for orders the marks decide, not the old status.
        foreach (DB::table('voucher_orders')->get() as $v) {
            $map['voucher_orders'][$v->id] = $v->kind === 'order'
                ? ($v->is_cancelled ? 'lost' : ($v->is_paid && $v->is_sent ? 'closed' : 'booked'))
                : match ($v->status) {
                    'open' => 'new',
                    'in_process' => 'clarifying',
                    'done' => $v->done_reason === 'no_reply' ? 'lost' : 'closed',
                    default => null,
                };
        }

        // Contact messages: dealt with before the CRM -> closed; no_reply -> lost.
        foreach (DB::table('contact_submissions')->get(['id', 'status', 'done_reason']) as $c) {
            $map['contact_submissions'][$c->id] = match (true) {
                $c->status === 'in_process' => 'clarifying',
                $c->status === 'done' && $c->done_reason === 'no_reply' => 'lost',
                in_array($c->status, ['open', 'done'], true) => 'closed',
                default => null,
            };
        }

        foreach ($map as $t => $rows) {
            $hasReason = Schema::hasColumn($t, 'done_reason');
            $old = DB::table($t)->whereIn('id', array_keys($rows))->get(array_merge(['id', 'status'], $hasReason ? ['done_reason'] : []))->keyBy('id');
            foreach (array_chunk(array_filter($rows), 500, true) as $chunk) {
                DB::table(self::BACKUP)->insert(array_map(fn ($id) => [
                    'table_name' => $t, 'row_id' => $id, 'status' => $old[$id]->status,
                    'done_reason' => $hasReason ? $old[$id]->done_reason : null,
                ], array_keys($chunk)));
            }
            foreach (collect(array_filter($rows))->groupBy(fn ($s) => $s, true) as $status => $ids) {
                foreach ($ids->keys()->chunk(500) as $part) {
                    DB::table($t)->whereIn('id', $part->all())->update(['status' => $status]);
                }
            }
        }
    }

    private function bookedOrClosed(object $r, string $t, $offerEnd, $nights, string $today): string
    {
        $end = $offerEnd[$r->id] ?? null;
        if ($end === null && $r->preferred_date) {
            $days = $t === 'camp_vacation_bookings' ? $r->nights : ($r->preferred_date_to ? null : ($nights[$r->source_id] ?? null));
            $end = $t === 'trip_bookings' && $r->preferred_date_to ? $r->preferred_date_to
                : ($days ? Carbon::parse($r->preferred_date)->addDays($days)->toDateString() : null);
        }

        return $end !== null && $end < $today ? 'closed' : 'booked'; // old finished stays -> Closed (D2)
    }

    public function down(): void
    {
        if (! Schema::hasTable(self::BACKUP)) {
            return;
        }
        DB::transaction(function () {
            foreach (DB::table(self::BACKUP)->orderBy('id')->cursor() as $b) {
                $values = ['status' => $b->status];
                if (Schema::hasColumn($b->table_name, 'done_reason')) {
                    $values['done_reason'] = $b->done_reason;
                }
                DB::table($b->table_name)->where('id', $b->row_id)->update($values);
            }
            // Rows created after the change have no backup: map them back.
            DB::table('bookings')->where('status', 'expired')->update(['status' => 'cancelled']);
            $back = ['new' => ['open', null], 'clarifying' => ['in_process', null], 'offer_sent' => ['in_process', null],
                'booked' => ['done', 'booked'], 'completed' => ['done', 'booked'], 'closed' => ['done', 'booked'], 'lost' => ['done', 'no_reply']];
            foreach (['camp_vacation_bookings', 'trip_bookings', 'voucher_orders', 'contact_submissions'] as $t) {
                foreach ($back as $new => [$status, $reason]) {
                    DB::table($t)->where('status', $new)->update(['status' => $status, 'done_reason' => $reason]);
                }
            }
        });
        foreach (['camp_vacation_bookings', 'trip_bookings', 'contact_submissions'] as $t) {
            Schema::table($t, fn (Blueprint $table) => $table->string('status', 20)->default('open')->change());
        }
        // The columns made nullable stay nullable: harmless, and they may hold empty values by now.
        Schema::drop(self::BACKUP);
    }
};
