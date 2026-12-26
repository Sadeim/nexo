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

## Introduce an `edit_pos_orders` permission

Moving a sale to another employee (Transactions → Edit, `PUT
admin/transactions/{id}/employee`) and the duplicate-order lock's manager PIN
(Booking & Hours) carry no `permission:` middleware either: there is no
`edit_pos_orders` permission yet, so they sit behind the same `admin.role`
gate as every dashboard route and the other POS screens. Every reassignment is
written to `pos_order_audits` with the admin who made it. When dashboard access
is widened, add `edit_pos_orders` alongside `manage_schedule` (same steps: a
migration that creates it and grants it, `permission:edit_pos_orders` on the
route, the Edit button shown only to those who hold it).

The tablet's own reassign and delete (`PATCH`/`DELETE api/pos/v1/orders/{id}`)
are behind `config('nexo_pos.edit_order_pin')`, which falls back to a PIN
written in the code when the setting is absent; they write no audit row. Worth
moving onto the hashed manager PIN and `pos_order_audits` with the next app
update.

Noted 26 Dec 2026.

## Sync hours and reviews from Google daily

Google Business Profile is the source of truth for opening hours and for the
review count. Today both are copied by hand: the hours into `opening_hours`
(see the 2026_11_14 migration, editable in Booking & Hours), the rating and
count into the `google_rating` / `google_review_count` settings (dashboard →
Settings), and five reviews into `testimonials`.

On 14 Nov 2026 the decision was **no Google integration** for now. If that
changes, a daily Places API job would write the same rows — hours through
`ShopSettings::saveWeek()` so the cache is dropped, the numbers into the two
settings — and nothing on the page would need to change.

- Place ID: `ChIJiaQjffO7D4gRegZBolwe58o`
- Needs a Places API key with a quota cap, kept in `.env`.
- Must not overwrite a closure or a barber's own hours — only the shop's
  weekly rows.

Agreed 13 Nov 2026.
