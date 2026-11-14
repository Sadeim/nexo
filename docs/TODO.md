# Later

Agreed, not scheduled. Each item says why it is waiting.

## Introduce a `manage_schedule` permission

The dashboard's **Booking & Hours** and **Employees → Schedule** screens carry
no `permission:` middleware. Today they rely on the `admin.role` gate that
fronts every dashboard route, plus `App\Policies\SchedulePolicy`, which every
write goes through — the same arrangement as POS Settings.

That is fine while the only dashboard account with the `admin` role is the
owner. Before anyone else is given dashboard access:

- add `manage_schedule` (guard `admin`) to `PermissionSeeder` and to the roles
  that should have it — on production this is a migration, not a seeder;
- put `permission:manage_schedule` on the `booking_settings.*` and
  `schedule.*` route groups in `routes/admin.php`;
- have `SchedulePolicy::manageShop()` / `manage()` check it for an `Admin`
  instead of returning true;
- gate the two sidebar entries in `admin/layouts/aside.blade.php` on it.

Agreed 14 Nov 2026.

## Sync hours and reviews from Google daily

Google Business Profile is the source of truth for opening hours and for the
review count. Today both are copied by hand: the hours into `opening_hours`
(see the 2026_11_14 migration), the rating into `GOOGLE_RATING` /
`GOOGLE_REVIEW_COUNT` in `.env`.

A daily Places API job would read both and write them — hours through
`ShopSettings::saveWeek()` so the cache is dropped, the rating into a
setting rather than `.env` so it needs no deploy.

- Place ID: `ChIJiaQjffO7D4gRegZBolwe58o`
- Needs a Places API key with a quota cap, kept in `.env`.
- Must not overwrite a closure or a barber's own hours — only the shop's
  weekly rows.

Agreed 13 Nov 2026.
