<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The theme's demo images, out of the slots the shop's own photos belong in.
 *
 * Since 15 Nov 2026 every photo slot on the public site shows the Claude
 * Design project's photo unless the shop has uploaded its own
 * (App\Support\SiteImage). These rows are not the shop's own: they came
 * with the theme on 31 Jan / 1 Feb 2026 — stock and generated pictures of
 * other barbershops, a restaurant theme's slider ("Truly exotic and
 * appetizing cuisine"), the theme's service icons. Left in place they would
 * keep winning over the design.
 *
 * Reviewed and approved row by row before it ran (see the deploy notes).
 * Not a seeder: data, changed once, by exact value.
 *
 * SAFE TO RUN TWICE, AND NEVER OVER AN EDIT. Every change matches the exact
 * value the theme left; a row the shop has changed since is left as it is.
 * down() puts back exactly what was there.
 *
 * Kept: work #19 "Low taper fade" (the shop's own photo, March 2026), the
 * barbers' photos, and the about/blog page sections' theme images, which no
 * current page shows.
 */
return new class extends Migration
{
    /** The theme's demo works, as they were (for down()). */
    private const WORKS = [
        ['id' => 4, 'title' => 'Signature Cut', 'slug' => 'signature-cut-8533', 'image' => '/uploads/store/works/697f29db32356.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-01-31 14:26:35', 'updated_at' => '2026-02-01 10:24:27'],
        ['id' => 5, 'title' => 'Beard Perfection', 'slug' => 'beard-perfection-2538', 'image' => '/uploads/store/works/697f2a43708fd.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-02-01 10:26:11', 'updated_at' => '2026-02-01 10:26:11'],
        ['id' => 6, 'title' => 'Gentleman Style', 'slug' => 'gentleman-style-6427', 'image' => '/uploads/store/works/697f2aa9ab133.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-02-01 10:27:53', 'updated_at' => '2026-02-01 10:27:53'],
        ['id' => 7, 'title' => 'Premium Cut', 'slug' => 'premium-cut-6750', 'image' => '/uploads/store/works/697f2bc9c4a1c.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-02-01 10:28:19', 'updated_at' => '2026-02-01 10:32:41'],
        ['id' => 8, 'title' => 'Fire Up Your Motivation', 'slug' => 'fire-up-your-motivation-3992', 'image' => '/uploads/store/works/697f2c14204f2.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-02-01 10:28:40', 'updated_at' => '2026-02-01 10:33:56'],
        ['id' => 9, 'title' => 'Low Cost Advertising', 'slug' => 'low-cost-advertising-7238', 'image' => '/uploads/store/works/697f2c35412a5.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-02-01 10:29:09', 'updated_at' => '2026-02-01 10:34:29'],
        ['id' => 10, 'title' => 'Elite Grooming', 'slug' => 'elite-grooming-5960', 'image' => '/uploads/store/works/697f2c4779fd9.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-02-01 10:29:33', 'updated_at' => '2026-02-01 10:34:47'],
        ['id' => 11, 'title' => 'Fresh Fade', 'slug' => 'fresh-fade-8589', 'image' => '/uploads/store/works/697f2c57ea8f7.jpg', 'category' => null, 'description' => null, 'is_featured' => 1, 'created_at' => '2026-02-01 10:35:03', 'updated_at' => '2026-02-01 10:35:03'],
        ['id' => 12, 'title' => 'gallery 1', 'slug' => 'gallery-1-6711', 'image' => '/uploads/store/works/697f2e8a31c0d.jpg', 'category' => null, 'description' => null, 'is_featured' => 0, 'created_at' => '2026-02-01 10:44:26', 'updated_at' => '2026-02-01 10:44:26'],
        ['id' => 13, 'title' => 'gallery2', 'slug' => 'gallery2-2535', 'image' => '/uploads/store/works/697f2f457ed42.jpg', 'category' => null, 'description' => null, 'is_featured' => 0, 'created_at' => '2026-02-01 10:47:33', 'updated_at' => '2026-02-01 10:47:33'],
        ['id' => 14, 'title' => 'gallery3', 'slug' => 'gallery3-5971', 'image' => '/uploads/store/works/697f2fb41c1bc.jpg', 'category' => null, 'description' => null, 'is_featured' => 0, 'created_at' => '2026-02-01 10:49:24', 'updated_at' => '2026-02-01 10:49:24'],
        ['id' => 15, 'title' => 'gallery4', 'slug' => 'gallery4-9530', 'image' => '/uploads/store/works/697f306ef1d70.jpg', 'category' => null, 'description' => null, 'is_featured' => 0, 'created_at' => '2026-02-01 10:52:31', 'updated_at' => '2026-02-01 10:52:31'],
        ['id' => 16, 'title' => 'gallery5', 'slug' => 'gallery5-5595', 'image' => '/uploads/store/works/697f32b2e5e65.jpg', 'category' => null, 'description' => null, 'is_featured' => 0, 'created_at' => '2026-02-01 10:59:46', 'updated_at' => '2026-02-01 11:02:10'],
        ['id' => 17, 'title' => 'gallery6', 'slug' => 'gallery6-3483', 'image' => '/uploads/store/works/697f336a63eb7.jpg', 'category' => null, 'description' => null, 'is_featured' => 0, 'created_at' => '2026-02-01 11:05:14', 'updated_at' => '2026-02-01 11:05:14'],
        ['id' => 18, 'title' => 'gallery7', 'slug' => 'gallery7-5834', 'image' => '/uploads/store/works/697f343adab71.jpg', 'category' => null, 'description' => null, 'is_featured' => 0, 'created_at' => '2026-02-01 11:08:42', 'updated_at' => '2026-02-01 11:08:42'],
    ];

    /** [table, id, column, the theme's value, emptied to] */
    private const FIELDS = [
        // sliders.image is NOT NULL: emptied, not nulled. The row's other
        // fields are no longer shown anywhere.
        ['sliders', 1, 'image', '/uploads/store/sliders/6986fe6802d24.png', ''],
        // abouts.image1 is NOT NULL as well.
        ['abouts', 1, 'image1', '/uploads/store/about/697f266a2c72d.jpg', ''],
        ['abouts', 1, 'image2', 'frontend_assets/images/about-img-2.jpg', null],
        ['sections', 18, 'image', '/uploads/store/sections/697f36129c2aa.jpg', null],
        ['services', 1, 'image', 'frontend_assets/images/icon-service-1.svg', null],
        ['services', 2, 'image', 'frontend_assets/images/icon-service-2.svg', null],
        ['services', 3, 'image', 'frontend_assets/images/icon-service-3.svg', null],
        ['services', 4, 'image', 'frontend_assets/images/icon-service-4.svg', null],
    ];

    public function up(): void
    {
        foreach (self::FIELDS as [$table, $id, $column, $theme, $empty]) {
            DB::table($table)->where('id', $id)->where($column, $theme)->update([$column => $empty]);
        }

        foreach (self::WORKS as $work) {
            DB::table('works')
                ->where('id', $work['id'])
                ->where('slug', $work['slug'])
                ->where('image', $work['image'])
                ->delete();
        }
    }

    public function down(): void
    {
        foreach (self::FIELDS as [$table, $id, $column, $theme, $empty]) {
            DB::table($table)->where('id', $id)
                ->where(fn ($q) => $empty === null ? $q->whereNull($column) : $q->where($column, $empty))
                ->update([$column => $theme]);
        }

        foreach (self::WORKS as $work) {
            if (! DB::table('works')->where('id', $work['id'])->exists()) {
                DB::table('works')->insert($work);
            }
        }
    }
};
