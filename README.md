# SimpleCMP — WordPress Consent Manager

Open-source consent manager for WordPress. Auto-detects trackers, provides a consent banner with service toggles, blocks third-party embeds before consent, and maintains a DSGVO-compliant audit trail.

WordPress port of the [t3-simplecmp](https://github.com/SimpleCMP/t3-simplecmp) TYPO3 extension.

## Features

- **Setup Assistant** — links, site scan, services, tags, design, compliance check, publish
- **Draft / Publish** — edits are drafts; publishing stores a complete, versioned snapshot (user, time, reason); preview, diff, restore, discard
- **Compliance Check** — the engine's `audit()` + `auditDom()` run on the real home page in an admin iframe
- **Consent Banner** — SimpleCMP JS bundle v0.5.0 with Bootstrap 5, Tailwind, Bulma, Pico adapters
- **366 bundled service definitions** from `simplecmp/services-library`
- **4-State Detection Triage** — Curated / Recognised / Unknown / Dismissed
- **Universal Blocking** — Pre-consent HTML rewriting of third-party scripts, iframes, images, resource hints and (opt-in) stylesheets
- **Click-to-Enable Placeholders** — Contextual notices on blocked embeds with "Show once" / "Always show"
- **Service Registry** — Admin-curated services with vendor data, purposes, cookies, origins
- **Library Browser** — Browse, search, and adopt from 366 library services
- **Theme Designer** — CSS framework adapter, brand and surface colour, banner position, tone (Sie/Du)
- **Tracker Setup** — GA4, GTM, Matomo, Meta Pixel, Microsoft UET with Consent Mode v2
- **DSGVO Audit** — Published versions, consent log tied to the live version, Art. 15 lookup, retention CLI
- **Editor access** — capability `manage_simplecmp`, optionally granted to the Editor role

## Requirements

- WordPress 6.3+
- PHP 8.1+

## Installation

1. Upload the plugin folder to `/wp-content/plugins/simplecmp/` (or install the zip via *Plugins → Add New → Upload*)
2. Activate the plugin — Composer is not required (`composer install` only adds dev tools)
3. Follow **SimpleCMP → Setup Assistant**; it ends with publishing the first version

## Configuration

All settings are stored in `wp_options`:

```bash
wp option update simplecmp_enabled 1
wp option update simplecmp_storage_name 'my-site'
wp option update simplecmp_privacy_policy_url 'https://example.com/privacy'
wp option update simplecmp_imprint_url 'https://example.com/imprint'
wp option update simplecmp_universal_blocking_enabled 1
wp option update simplecmp_universal_blocking_allowlist 'cdn.example.com'
```

### Bridge Secret (Webhook Auth)

```bash
wp simplecmp generate-bridge-secret
```

Or add to `wp-config.php`:
```php
define('SIMPLECMP_BRIDGE_SECRET', 'your-64-char-hex-secret');
```

The secret signs the bridge nonces of detections and consent-log entries
and can be rotated at any time. Visitor UUIDs in the consent log are
hashed with a separate key (option `simplecmp_visitor_hash_key`, created
once and never rotated), so a new bridge secret does not make earlier
decisions unfindable for an Art. 15 request.

## API Endpoints

| Method | Endpoint | Purpose |
|---|---|---|
| `GET` | `/wp-json/simplecmp/v1/health` | Protocol health |
| `GET` | `/wp-json/simplecmp/v1/services` | Paginated registry |
| `POST` | `/wp-json/simplecmp/v1/lookup` | Batch classifier |
| `POST` | `/wp-json/simplecmp/webhook` | CMS bridge (HMAC) |
| `POST` | `/wp-json/simplecmp/v1/consent-log` | Visitor consent (HMAC) |
| `GET` | `/wp-json/simplecmp/v1/bridge-nonce` | Fresh HMAC nonce |

## WP-CLI Commands

```bash
wp simplecmp generate-bridge-secret
wp simplecmp status
wp simplecmp publish --note="Vimeo added"
wp simplecmp audit-retention --target=all --keep-days=1095 --reason="DSGVO Art. 5 (1) (e)" --i-know-what-i-do
wp simplecmp export-audit --site=default --format=json
```

## Admin Pages

| Page | Purpose |
|---|---|
| **Overview** | Live status, unpublished changes, preview + compliance check, publish / discard |
| **Setup Assistant** | Six-step setup for a fresh install |
| **Detections** | 4-state triage: Curated / Recognised / Unknown / Dismissed |
| **Services** | Full registry index (Custom / From Library / Orphaned) |
| **Library** | Browse 366 bundled services, adopt into the registry |
| **Design** | CSS framework, colours, position, tone |
| **Analytics & Tags** | GA4, GTM, Matomo, Meta Pixel, Microsoft UET |
| **Versions & Audit** | Publish log, snapshot view, diff, restore as draft |
| **DSGVO Auskunft** | Art. 15 visitor data lookup |
| **Settings** | Banner content, bridge secret, blocking config |

## How It Works

1. Admin adopts services from the bundled library (or via detection triage) — into the draft (the plugin tables)
2. Frontend: SimpleCMP JS bundle renders consent banner with service toggles
3. Universal Blocker rewrites third-party `<script src>`, `<iframe>`, `<img>` and resource-hint `<link>`s to `data-*` attributes before page output
4. Blocked embeds show click-to-enable placeholder cards with service description
5. On consent, the engine restores original sources
6. CMS bridge webhook records detected cookies/origins for triage
7. Publishing stores the draft as a canonical JSON snapshot (sha256-deduplicated, append-only) plus a publish event; the frontend renders only from the live snapshot (`LiveConfig`), `?simplecmp_preview=1` from the draft; `do_action('simplecmp_published', $hash)` fires after each publish

## Test Shortcodes

Development only, not part of release archives. Enable with
`define('WP_SIMPLECMP_TEST_SHORTCODES', true);` in `wp-config.php`.

```html
[simplecmp_test type="youtube|vimeo|googlemaps|spotify"]
[simplecmp_tracker type="ga4|facebook|hotjar"]
```

## Security

See the security audit summary in the repository. Key protections:

- HMAC-SHA256 with `hash_equals()` for webhook auth
- Bridge secret auto-generated on activation
- `wp_json_encode()` on tracker inline scripts (XSS prevention)
- SQL whitelist for dynamic ORDER BY clauses
- CSP header: **opt-in only** (disabled by default)
- Rate limiting on webhook, consent-log, and bridge-nonce endpoints

## Uninstall

Deleting the plugin keeps all data by default — the consent log is your
proof of consent (Art. 7(1) GDPR). To remove tables, options and
transients as well, enable *Delete all SimpleCMP data when the plugin is
deleted* under **SimpleCMP → Settings** before deleting.

## License

GPL-2.0-or-later, see [LICENSE](LICENSE). The bundled SimpleCMP engine (`assets/js/frontend/`) and the service library (`data/`) are BSD-3-Clause, which is GPL-compatible.
