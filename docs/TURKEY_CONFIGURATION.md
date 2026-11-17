# Turkey configuration

Country settings live apart from language: `config('yolgo.country')` =
`TR`, `+90`, `TRY`, `Europe/Istanbul`.

## Provinces (81)

- **Single dataset:** `resources/data/turkey-provinces.json` — `id` (stable
  lowercase ASCII, e.g. `istanbul`, `sanliurfa`), `plate` (1–81), `name_tr`
  (with İ ı Ş ş Ğ ğ Ç ç Ö ö Ü ü), `name_en`, `lat`/`lng` of the provincial
  capital.
- **Mobile copy:** `yolgo-mobile/src/data/turkeyProvinces.json` must be
  byte-identical. When both repos are checked out side by side, the mobile
  test `src/geo/__tests__/datasetSync.test.js` fails on any difference; both
  repos test the same invariants (81 provinces, plates 1–81, unique ids,
  coordinates inside Turkey).
- **Storage:** trips keep the id in the existing `origin_city` /
  `destination_city` columns (no schema change). New trips are validated
  against the whitelist and must use two different provinces. Trips created
  before the whitelist keep their free-text value and still display.
- **API:** `origin_city_name` / `destination_city_name` (additive) carry the
  localized display name. Search filters use ids:
  `GET /v1/trips?origin_city=izmir&destination_city=ankara`.
- **Code:** `App\Support\Geo\TurkeyProvinces` (`ids()`, `exists()`,
  `name($id, $locale)`).

To change the dataset: edit the backend JSON, copy it to the mobile app,
run both test suites.

## Currency (TRY)

- `Trip::CURRENCIES = ['TRY']`; new trips default to TRY (model default and
  column default). Legacy `SYP`/`USD` rows stay readable; no data was
  rewritten.
- Prices are **whole lira as integers** (no kuruş, no floats), 1 …
  `Trip::PRICE_MAX` (100 000) per seat.
- The mobile app shows `₺` with grouping in the UI language (`1.250 ₺` in
  Turkish, `1,250 ₺` in English).

## Phone numbers (+90)

- Stored and transported as E.164 Turkish mobiles: `+905XXXXXXXXX`.
- `App\Support\Phone\TurkishPhone::normalize()` accepts `+90 532 123 45 67`,
  `0090…`, `90…`, `0532 123 45 67`, `5321234567` (spaces, dashes, dots,
  parentheses ignored) before validation, so uniqueness sees one form.
  Landlines and foreign numbers are rejected.
- Login is by email, so phone normalization never affects sign-in or
  password recovery.

## Trip timing

`config/trips.php`: published trips that never start expire 12 h after
departure; `in_progress` trips are auto-completed 36 h after departure
(Turkey's longest provincial routes, e.g. Edirne → Hakkari, take about 21 h
of driving plus breaks). Override with `TRIPS_EXPIRE_GRACE_HOURS` /
`TRIPS_ZOMBIE_COMPLETE_HOURS`. The mobile app mirrors the 36 h rule
(`src/utils/tripExpiry.ts`).
