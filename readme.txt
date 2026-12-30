=== SimpleCMP – Consent Manager ===
Contributors: svewap
Tags: cookie consent, gdpr, dsgvo, consent mode, cookie banner
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source consent manager: blocks third-party content until consent, with a setup assistant, a service library, Consent Mode v2 and an audit trail.

== Description ==

SimpleCMP shows a consent banner and makes sure third-party content only loads after a visitor agreed to it. It is the WordPress version of the SimpleCMP consent manager for TYPO3 and uses the same open-source JavaScript bundle and service library.

= Setup assistant =

After activation, a six-step assistant takes you from nothing to a working banner: links to privacy policy and imprint, a scan of your pages for embeds and trackers, the matching services from the library, optional analytics tags, the design, and a final compliance check with a live preview before anything goes live.

= Blocking before consent =

* **Universal Blocking** rewrites the page HTML before it is sent: scripts, iframes, images and resource hints (preconnect, dns-prefetch, preload) of your services and of every provider in the service library wait for consent, optionally their stylesheets too. Content that JavaScript adds later is gated in the browser.
* Providers the library does not know are listed under *Detections*, where you add them as your own service.
* Blocked embeds (YouTube, Vimeo, Google Maps, …) show a placeholder with the service description and a button to load them.
* An allowlist keeps your own CDNs untouched.

= Service library and detection =

* 366 service definitions from the open SimpleCMP services library: vendor, country, purposes, cookies and origins.
* *Scan the website* opens your pages in a hidden frame and lists every cookie, script, iframe and request from other providers. The *Detections* page sorts them into curated, recognised (known to the library), unknown and dismissed, so you add only what your site really uses.

= Trackers and Google Consent Mode =

* Built-in setup for Google Analytics 4, Google Tag Manager, Matomo, Meta Pixel and Microsoft UET. The tags are released by the consent engine, not by the page.
* Google Consent Mode v2 signals (`default: denied`, `update` after consent) for Google, Meta and Microsoft UET.

= Draft, publish and proof of consent =

* Changes are saved as a draft. Visitors keep seeing the published configuration until you check the draft in a preview and publish it; a draft can be discarded.
* Every publish stores the complete configuration (settings, services, design, texts, tags) as an unchangeable version, with the user, time and an optional reason. *Versions & Audit* lists them, compares each with the one before and restores any of them as a draft.
* Consent log with the visitor's decision per service and the version of the configuration the visitor saw (Art. 7(1) GDPR). On by default; the visitor ID is stored only as a keyed hash.
* Compliance check of the draft: privacy and imprint links, declining on the first layer, no pre-ticked options, equal buttons, WCAG contrast and accessible names, run on your real page.
* Optional: visitors' browsers report unknown cookies and third-party requests to *Detections* (off by default; cookie names and URLs without query string, no personal data).
* Art. 15 lookup of a visitor's stored decisions by consent ID.
* Retention and export via WP-CLI; versions a consent decision refers to are never deleted.

= Editors and developers =

* Administrators manage SimpleCMP; the Editor role can be allowed to as well (capability `manage_simplecmp`).
* A floating button lets visitors change their decision at any time. The shortcode `[simplecmp_settings]` adds a "Cookie settings" link anywhere, e.g. in the footer.
* WP-CLI: `wp simplecmp status`, `wp simplecmp publish`, consent-log export and retention.

= Design =

* Adapters for Bootstrap 5, Tailwind 4, Bulma and Pico, or the built-in look.
* Brand and surface colour, banner position (corners, edges, centre, full-width bar), formal or informal German.
* The designer warns when button text would fall below WCAG AA contrast.

== Installation ==

1. Install the plugin via *Plugins → Add New* or upload the zip.
2. Activate it. Nothing is shown to visitors yet.
3. Open **SimpleCMP → Setup Assistant** (linked on the dashboard) and follow the six steps. The last one shows the banner on your home page, runs the compliance check and publishes.
4. Later changes are made on the SimpleCMP pages and published from **SimpleCMP → Overview**.
5. Remove tracking snippets you pasted into your theme before and set them up under **SimpleCMP → Analytics & Tags** instead, so they load only after consent.

== Frequently Asked Questions ==

= An embed stays blocked after consent =

The element is attributed to a service by its host (and path, e.g. `www.google.com/maps/`). If that service is not in your registry, the visitor cannot consent to it. Add it on the *Detections* or *Library* page and publish.

= My changes do not show on the website =

Changes are drafts until you publish them on **SimpleCMP → Overview**. Use *Preview* to see the draft first. If you use a page cache, purge it after publishing; developers can hook into the `simplecmp_published` action to do that automatically.

= Can editors manage the banner? =

Yes, if an administrator allows it under **SimpleCMP → Settings → Access and uninstall**. Editors can then change and publish the configuration; the access and uninstall options stay with administrators.

= Does the plugin contact external servers? =

Not by default. See *External services* below.

= What happens to my data when I delete the plugin? =

Nothing, by default: the consent log is your proof of consent and is kept. To remove all tables and options, enable *Delete all SimpleCMP data when the plugin is deleted* under **SimpleCMP → Settings** first.

== External services ==

SimpleCMP itself does not call external servers. The consent banner, its translations and the service library are part of the plugin.

* **Tracking tags you configure.** When you set up a tag under *Analytics & Tags*, its loader is fetched from the vendor after the visitor consented: Google (googletagmanager.com; [privacy policy](https://policies.google.com/privacy)), Meta (connect.facebook.net; [privacy policy](https://www.facebook.com/privacy/policy/)), Microsoft (bat.bing.com; [privacy statement](https://privacy.microsoft.com/privacystatement)), or your own Matomo server.
* **Optional library lookup.** Only if you set the option `simplecmp_library_upstream_url` (e.g. with `wp option update`), identifiers that the bundled library does not know — cookie names and resource URLs without query string — are sent to that server to classify them. No visitor data is sent.

== Source code ==

The consent banner (`assets/js/frontend/*.global.js`) is a minified build of the open-source SimpleCMP engine. Its TypeScript sources and build setup (pnpm, tsup) are at https://github.com/SimpleCMP/simplecmp — this release ships version 0.5.0, commit 9b5ba26. The plugin's own PHP code is developed at https://github.com/SimpleCMP/wp-simplecmp.

The plugin is licensed under the GPL, version 2 or later. The bundled engine (`assets/js/frontend/`) and the service library (`data/`, from https://github.com/SimpleCMP/services-library) are BSD-3-Clause, a GPL-compatible licence.

== Screenshots ==

1. The consent banner on a visitor's first visit. Embedded videos and maps stay blocked and show a placeholder with the provider's details.
2. The settings dialog: visitors decide per purpose or per service.
3. Each blocked embed can be unlocked on its own, once or for every visit.
4. Setup assistant: the scan found these providers on the site; the matching services are added with one click.
5. Before publishing: the draft on your own home page, next to the compliance check.
6. Detections: scripts, iframes, images and cookies found on the site, with their state against the service library.
7. Services on this site, adopted from the bundled library or added by hand.
8. The service library with more than 360 ready-made services.
9. Settings, grouped by banner, blocking, records and advanced options; changes are saved as a draft.
10. Versions & Audit: every published version with user, time and reason, compared with the one before.

== Changelog ==

= 0.1.0 =
* First public release.
