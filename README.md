# Islamic Measures & Calculator

A WordPress plugin that presents the official Sharia standards approved by the
[Sharia Board of America](https://kanzooglobal.com/) alongside live, currency-aware
calculators for **Zakat, Qurbani, Sadaqat al-Fitr & Fidya, Mahr and Safar** — all from a
single shortcode.

Fixed Islamic standards stay authoritative and admin-editable; their monetary equivalents
update automatically from cached gold and silver prices.

```
[islamic_calculator]
```

## Features

- **Standards table** — Zakat Nisab (gold & silver), Qurbani Nisab, Sadaqat al-Fitr
  (wheat and dates/raisins), Fidya, Mahr Fatimi and the distance of Safar. Persistent,
  reorderable and editable from the admin screen.
- **Five calculators** — Zakat (Quick and Detailed), Qurbani, Fitr & Fidya, Mahr, Safar.
- **Currency aware** — 16 currencies out of the box (USD, CAD, GBP, EUR, AUD, SAR, AED,
  PKR, INR, BDT, IDR, MYR, ZAR, NGN, TRY, EGP) with per-country Fitr/Fidya overrides.
- **Privacy by design** — every Zakat calculation runs in the browser. Nothing a visitor
  enters is stored or transmitted.
- **Cost does not scale with traffic** — metal prices are fetched by WP-Cron and cached
  server-side. Visitors read the cache; the browser never calls an upstream feed. Ten
  visitors a day or a hundred thousand costs the same.
- **Free by default** — ships configured for gold-api.com plus frankfurter.dev, neither of
  which needs an API key.
- **RTL and translation ready** — RTL stylesheets are bundled and a `.pot` file ships in
  `languages/`.

## Requirements

| | |
|---|---|
| WordPress | 6.0 or newer |
| PHP | 7.4 or newer |
| Build step | none — the compiled frontend is bundled in `build/` |

## Installation

1. Download this repository as a ZIP (or clone it into `wp-content/plugins/`), making sure
   the plugin directory is named `islamic-measures-calculator`.
2. Activate **Islamic Measures & Calculator** from the Plugins screen.
3. Add `[islamic_calculator]` to any page or post.
4. Configure standards, pricing, regions and appearance under the **Islamic Calculator**
   admin menu.

There is no install step on the server: no Composer install, no `npm run build`. Composer's
PSR-4 autoloader is used when a `vendor/` directory happens to be present, and a small
built-in autoloader is used otherwise.

## Price sources

| Source | Key required | Notes |
|---|---|---|
| `goldapi_free` | no | Default metal source (gold-api.com) |
| `metalpriceapi` | yes | metalpriceapi.com |
| `goldapi` | yes | goldapi.io |
| `manual` | no | Admin enters gold/silver prices by hand |
| `fx_frankfurter` | no | Default FX source (frankfurter.dev) |
| `fx_erapi` | no | open.er-api.com |

The API key — the plugin's only secret — is stored server-side, masked in admin responses
and never included in anything sent to the browser (see `src/Support/Projector.php`).

## REST API

All routes live under the `islamic-calc/v1` namespace.

| Route | Method | Access |
|---|---|---|
| `/config` | GET | public (no secrets, no pricing block) |
| `/standards` | GET | public |
| `/pricing` | GET | public, cache-backed |
| `/admin/settings` | POST/PUT/PATCH | `manage_options` + `wp_rest` nonce |
| `/admin/standards` | POST | `manage_options` + `wp_rest` nonce |
| `/admin/standards/<id>` | PUT/PATCH, DELETE | `manage_options` + `wp_rest` nonce |
| `/admin/standards/reorder` | POST | `manage_options` + `wp_rest` nonce |
| `/admin/pricing/refresh` | POST | `manage_options` + `wp_rest` nonce |

## Architecture

```
provider → cached service → WP-Cron → REST → browser
```

The browser only ever talks to this plugin's own REST namespace, so upstream keys stay on
the server and caching is centralised in one place.

```
islamic-measures-calculator.php   Bootstrap: constants, autoloader, cron + lifecycle hooks
uninstall.php                     Data removal, only if the admin opted in
src/Plugin.php                    Composition root
src/Assets.php                    Registers bundles; enqueued only where the shortcode renders
src/Shortcode.php                 [islamic_calculator] + the IMC_BOOT payload
src/Cron.php                      The only scheduled path that talks upstream
src/Activator.php                 Install/upgrade, schema migrations
src/Admin/Menu.php                Admin screen
src/Rest/                         islamic-calc/v1 controllers
src/Services/                     Settings, standards and pricing repositories/services
src/Providers/                    Metal price and FX providers
src/Support/                      HTTP, units, sanitising, browser-payload projector
build/                            Compiled React frontend and stylesheets
languages/                        Translation template
```

A note on units: precious metals are quoted per **troy** ounce (31.1035 g), while the
ounce figures displayed in the standards table are **avoirdupois** (28.3495 g). All
monetary maths goes grams → troy ounces → price; using the displayed ounces would
overstate every Nisab by roughly 9.7%. See `src/Support/Units.php`.

## Data and privacy

- Visitor inputs are never stored or transmitted — Zakat maths runs entirely client-side.
- Cached prices live in transients; settings and standards live in the options table.
- Deleting the plugin keeps the board's standards by default. Enable *remove all data on
  uninstall* in the settings first if you want them purged.

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
