<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Make opening_hours the shop's real weekly hours.
 *
 * The table has existed since May 2025 and nothing has ever read it. What was
 * in it came with the theme: it said the shop was CLOSED on Tuesday, Thursday
 * and Sunday, and wrote the closing time as "07:30" — seven thirty in the
 * morning, three hours before it opens. Meanwhile BookingSlotService sold
 * slots from hard-coded constants that knew nothing about any of it, and
 * production carries confirmed bookings on both a Tuesday and a Thursday. The
 * rows were decoration; the constants were the shop.
 *
 * Now the table is the source of truth, so it has to be right. These are the
 * hours from the shop's Google Business Profile, which is what a customer
 * sees before they ever reach the site:
 *
 *     Mon–Fri  09:00–19:00      Sat  09:00–19:30      Sun  10:00–16:00
 *
 * Written as 24-hour HH:MM, because "07:30" is exactly the ambiguity that
 * made the old rows unusable.
 *
 * Upserted by day rather than inserted: this runs on a database that already
 * has seven rows, and it must correct them rather than make fourteen.
 */
return new class extends Migration
{
    private const HOURS = [
        'Monday'    => ['09:00', '19:00'],
        'Tuesday'   => ['09:00', '19:00'],
        'Wednesday' => ['09:00', '19:00'],
        'Thursday'  => ['09:00', '19:00'],
        'Friday'    => ['09:00', '19:00'],
        'Saturday'  => ['09:00', '19:30'],
        'Sunday'    => ['10:00', '16:00'],
    ];

    public function up(): void
    {
        /*
         * about_id was a required foreign key to the CMS "about" record,
         * which is an accident of where the theme put this table. The shop's
         * opening hours do not belong to a paragraph of marketing copy, and
         * a test database has no About row to hang them on.
         */
        Schema::table('opening_hours', function (Blueprint $table) {
            $table->foreignId('about_id')->nullable()->change();
        });

        $now = now();

        foreach (self::HOURS as $day => [$from, $to]) {
            DB::table('opening_hours')->updateOrInsert(
                ['day' => $day],
                [
                    'from' => $from,
                    'to' => $to,
                    'is_closed' => 0,
                    'updated_at' => $now,
                    'created_at' => $now,
                ]
            );
        }
    }

    /**
     * Deliberately does nothing.
     *
     * Neither half of this can be honestly reversed. The hours cannot:
     * rolling back would mean restoring rows that said the shop was shut on
     * three of the days it actually trades, and there is no record of which
     * rows were corrected. And the column cannot: the rows this migration
     * writes carry a NULL about_id, so putting the NOT NULL back throws —
     * which is how a rollback during an incident turns one problem into two.
     *
     * A nullable column and correct opening hours harm nothing on an older
     * release: the code that reads them simply is not there. So a rollback
     * leaves them alone and says so, rather than failing loudly or quietly
     * breaking the shop's week.
     */
    public function down(): void
    {
        // Intentionally empty. See above.
    }
};
