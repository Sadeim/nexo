<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The Claude Design project's barber portraits, titles and bios, on the real
 * barbers with the same first name.
 *
 * Reviewed and approved barber by barber before it ran (see the deploy
 * notes). Matched on slug AND name, and each field only while it still holds
 * the value it had when this was written — anything the shop has set since
 * is left alone. down() empties exactly what this set.
 *
 * Nobody is created: the design's barbers with no real employee (Muse) are
 * not added, and real barbers with no design portrait keep the initials.
 *
 * Eddie's title is the shop's answer to the design calling him "Owner" over
 * a bio that calls him "the master barber": both.
 *
 * MEDHI is the design's Mehdi (the shop confirmed it): his name is spelled
 * the design's way, and he gets the portrait and "Barber". He stays hidden
 * (public_profile is not touched), and his slug stays "medhi" — nothing
 * public links to it while he is hidden, and the portal and the dashboard
 * find him by id.
 *
 * The portrait path points at a committed design file
 * (frontend_assets/media/barbers/…); App\Support\SiteImage serves it at the
 * sizes the page needs. Replacing it from the dashboard uploads a new file
 * and never deletes this one.
 */
return new class extends Migration
{
    /** [slug, name, column, value it must still have, design value] */
    private const CHANGES = [
        ['kate', 'Kate', 'photo_path', null, 'frontend_assets/media/barbers/kate-960.webp'],
        ['kate', 'Kate', 'title', null, 'Barber'],
        ['eddie', 'EDDIE', 'bio', null, 'Eddie is the master barber at Nexo. He is known for clean fades, sharp lineups and straight-razor work. Tell him what you want, or let him recommend a shape that fits your hair and face.'],
        ['eddie', 'EDDIE', 'title', 'Master barber', 'Owner & Master Barber'],
        ['medhi', 'MEDHI', 'photo_path', null, 'frontend_assets/media/barbers/mehdi-820.webp'],
        ['medhi', 'MEDHI', 'title', null, 'Barber'],
    ];

    /** [slug, name as it is, name as the design spells it] — applied after CHANGES. */
    private const RENAMES = [
        ['medhi', 'MEDHI', 'Mehdi'],
    ];

    public function up(): void
    {
        foreach (self::CHANGES as [$slug, $name, $column, $before, $design]) {
            $this->where($slug, $name, $column, $before)->update([$column => $design]);
        }

        foreach (self::RENAMES as [$slug, $from, $to]) {
            DB::table('employees')->where('slug', $slug)->where('name', $from)->update(['name' => $to]);
        }
    }

    public function down(): void
    {
        foreach (self::RENAMES as [$slug, $from, $to]) {
            DB::table('employees')->where('slug', $slug)->where('name', $to)->update(['name' => $from]);
        }

        foreach (self::CHANGES as [$slug, $name, $column, $before, $design]) {
            $this->where($slug, $name, $column, $design)->update([$column => $before]);
        }
    }

    /**
     * The barber by slug and name — the name as it was, or as this renames
     * it, so a second run still finds him.
     */
    private function where(string $slug, string $name, string $column, ?string $value)
    {
        $names = [$name];
        foreach (self::RENAMES as [$renamedSlug, $from, $to]) {
            if ($renamedSlug === $slug && $from === $name) {
                $names[] = $to;
            }
        }

        $query = DB::table('employees')->where('slug', $slug)->whereIn('name', $names);

        return $value === null ? $query->whereNull($column) : $query->where($column, $value);
    }
};
