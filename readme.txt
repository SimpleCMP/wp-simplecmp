=== SimpleCMP – Consent Manager ===
Contributors: svewap
Tags: cookie consent, gdpr, dsgvo, consent mode, cookie banner
Requires at least: 6.3
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Open-source consent manager: blocks third-party content until consent, with a service library, Consent Mode v2 and a GDPR audit trail.

== Description ==

SimpleCMP shows a consent banner and makes sure third-party content only loads after a visitor agreed to it. It is the WordPress version of the SimpleCMP consent manager for TYPO3 and uses the same open-source JavaScript bundle and service library.

= Blocking before consent =

* **Universal Blocking** rewrites third-party scripts, iframes, images and (optionally) stylesheets in the page HTML before it is sent. Nothing from a blocked host loads until the visitor consents.
* Blocked embeds (YouTube, Vimeo, Google Maps, …) show a placeholder with the service description and a button to load them.
* An allowlist keeps your own CDNs untouched.

= Service library and detection =

* 366 service definitions from the open SimpleCMP services library: vendor, country, purposes, cookies and origins.
* The banner reports the cookies, scripts and requests it sees on your pages. The *Detections* page sorts them into curated, recognised (known to the library), unknown and dismissed, so you can adopt what is really used.

= Trackers and Google Consent Mode =

* Built-in setup for Google Analytics 4, Google Tag Manager, Matomo, Meta Pixel and Microsoft UET. The tags are released by the consent engine, not by the page.
* Google Consent Mode v2 signals (`default: denied`, `update` after consent) for Google, Meta and Microsoft UET.

= Proof of consent =

* Consent log with the visitor's decision per service, tied to a snapshot of the configuration that was live at the time (Art. 7(1) GDPR). On by default; the visitor ID is stored only as a keyed hash.
* Optional: visitors' browsers report unknown cookies and third-party requests to *Detections* (off by default; cookie names and URLs without query string, no personal data).
* Append-only configuration snapshots with diff view.
* Art. 15 lookup of a visitor's stored decisions by consent ID.
* Retention and export via WP-CLI.

= Design =

* Adapters for Bootstrap 5, Tailwind 4, Bulma and Pico, or the built-in look.
* Brand and surface colour, banner position (corners, edges, centre, full-width bar), formal or informal German.
* The designer warns when button text would fall below WCAG AA contrast.

== Installation ==

1. Install the plugin via *Plugins → Add New* or upload the zip.
2. Activate it.
3. Open **SimpleCMP → Settings**, enter the URLs of your privacy policy and imprint and enable SimpleCMP.
4. Open **SimpleCMP → Library** and adopt the services your site uses, or adopt them from **SimpleCMP → Detections** after a few page views.
5. Optional: configure analytics and marketing tags under **SimpleCMP → Tracker Setup** instead of pasting their snippets into the theme.

== Frequently Asked Questions ==

= An embed stays blocked after consent =

The element is attributed to a service by its host (and path, e.g. `www.google.com/maps/`). If that service is not in your registry, the visitor cannot consent to it. Adopt it on the *Detections* or *Library* page.

= Does the plugin contact external servers? =

Not by default. See *External services* below.

= What happens to my data when I delete the plugin? =

Nothing, by default: the consent log is your proof of consent and is kept. To remove all tables and options, enable *Delete all SimpleCMP data when the plugin is deleted* under **SimpleCMP → Settings** first.

== External services ==

SimpleCMP itself does not call external servers. The consent banner, its translations and the service library are part of the plugin.

* **Tracking tags you configure.** When you set up a tag under *Tracker Setup*, its loader is fetched from the vendor after the visitor consented: Google (googletagmanager.com; [privacy policy](https://policies.google.com/privacy)), Meta (connect.facebook.net; [privacy policy](https://www.facebook.com/privacy/policy/)), Microsoft (bat.bing.com; [privacy statement](https://privacy.microsoft.com/privacystatement)), or your own Matomo server.
* **Optional library lookup.** Only if you set the option `simplecmp_library_upstream_url` (e.g. with `wp option update`), identifiers that the bundled library does not know — cookie names and resource URLs without query string — are sent to that server to classify them. No visitor data is sent.

== Source code ==

The consent banner (`assets/js/frontend/*.global.js`) is a minified build of the open-source SimpleCMP engine. Its TypeScript sources and build setup (pnpm, tsup) are at https://github.com/SimpleCMP/simplecmp — this release ships version 0.5.0, commit 9b5ba26. The plugin's own PHP code is developed at https://github.com/SimpleCMP/wp-simplecmp.

The plugin is licensed under the GPL, version 2 or later. The bundled engine (`assets/js/frontend/`) and the service library (`data/`, from https://github.com/SimpleCMP/services-library) are BSD-3-Clause, a GPL-compatible licence.

== Screenshots ==

1. The consent banner on a visitor's first visit. Embedded videos and maps stay blocked and show a placeholder with the provider's details.
2. The settings dialog: visitors decide per purpose or per service.
3. Each blocked embed can be unlocked on its own, once or for every visit.
4. Detections: scripts, iframes and cookies found on the site, with their state against the service library.
5. Services on this site, adopted from the bundled library or added by hand.
6. The service library with more than 360 ready-made services.
7. Settings: consent regime, cookie lifetime, privacy policy links and Universal Blocking.

== Changelog ==

= 0.1.0 =
* First public release.
