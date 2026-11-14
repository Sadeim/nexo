<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Five Google reviews, and the rating they sit under, as ordinary rows.
 *
 * Copied by hand from the shop's Google Business Profile on 14 Nov 2026 —
 * there is no Google integration and none is wanted. They go into the same
 * `testimonials` table the dashboard's Testimonials screen edits, so Ahmed
 * can change or remove any of them like any other review; the rating and the
 * review count go into `settings`, beside the shop's phone and address, for
 * him to update when Google's numbers move.
 *
 * A MIGRATION, NOT A SEEDER. Seeders do not run on production. This runs once,
 * with the deploy, and it is idempotent: a review whose text is already there
 * is not added again, and a setting that already has a value is left alone —
 * so running it on a database where Ahmed has since edited the count does not
 * put 243 back.
 *
 * The theme's own demo rows (a "John Smith" review, a refund-policy FAQ) were
 * deleted from production by hand on 14 Nov 2026, with a JSON copy kept at
 * storage/app/backups/theme-seed-rows-2026-11-14.json. That is not this
 * migration's business; it only adds.
 */
return new class extends Migration
{
    private const REVIEWS = [
        'Great experience at this barbershop. Ahmed hooked me up with a clean taper fade and perfectly shaped my beard. Super professional and attention to detail was on point. 10/10, definitely coming back.',
        "I've been coming here since they opened and have always had a great experience. Everyone is friendly, the shop has a great atmosphere, and I've always been happy with my haircut. Definitely a place I trust and would recommend.",
        'This place is extremely clean and very professional. Eddie does a great job. Very detailed work. Great cut every time.',
        'This place is great! I walked in with just a picture and they knew exactly what I was looking for! Super happy with my cut!',
        "This is our second time here, and once again, we had a great experience! Staff was very attentive to my son's requests and made sure he got exactly the haircut he wanted. The staff is professional, friendly, and welcoming, and the shop is always clean with a great atmosphere. We're definitely happy to have found this place and will be coming back!",
    ];

    private const SETTINGS = [
        'google_rating' => '5.0',
        'google_review_count' => '243',
    ];

    public function up(): void
    {
        $now = Carbon::now();

        // In the order given, so the homepage shows them in that order.
        foreach (self::REVIEWS as $message) {
            if (DB::table('testimonials')->where('message', $message)->exists()) {
                continue;
            }

            DB::table('testimonials')->insert([
                'name' => 'Google review',
                'position' => null,
                'message' => $message,
                'rating' => 5,
                'photo' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        foreach (self::SETTINGS as $key => $value) {
            if (DB::table('settings')->where('key', $key)->exists()) {
                continue;
            }

            DB::table('settings')->insert([
                'key' => $key,
                'value' => $value,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }

    /**
     * Takes back only what is still exactly as it went in. A review Ahmed has
     * edited, or a count he has updated, is his now and stays.
     */
    public function down(): void
    {
        DB::table('testimonials')
            ->where('name', 'Google review')
            ->whereIn('message', self::REVIEWS)
            ->delete();

        foreach (self::SETTINGS as $key => $value) {
            DB::table('settings')->where('key', $key)->where('value', $value)->delete();
        }
    }
};
