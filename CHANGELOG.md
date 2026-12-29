# Changelog

All notable changes to `quiet-metrics/symfony-metrics` are documented here.
Format: [Keep a Changelog](https://keepachangelog.com/en/1.1.0/); versioning: [SemVer](https://semver.org).

## [0.8.2] - 2026-12-29

### Added
- **Symfony 8 support** (`^6.4 || ^7.4 || ^8.0`), tested on 8.2. Symfony 8 itself requires PHP 8.4; the bundle still runs on PHP 8.3 with Symfony 6.4 or 7.4.

No change in the code: nothing changes in what is sent or counted.

## [0.8.1] - 2026-12-29

### Added
- **A security policy** ([SECURITY.md](SECURITY.md)): how to report a flaw privately.

No change in the code: upgrading is safe and changes nothing in what is sent or counted.

## [0.8.0] - 2026-12-10

### Added
- **Render proof (optional).** Put `{{ quiet_metrics_proof() }}` in the `<head>` of your base template: the page carries a one-time token, the server page view carries the same token, and the visitor's browser sends it back when it loads the page. Your dashboard then shows how many page views were confirmed by a browser, next to the usual figures, which do not change.
- The Twig function is registered only when Twig is installed; without Twig, call the public `QuietMetrics\Symfony\Proof` service (`tag()`). Needs the secret key; without it, or for a visitor who opted out, nothing is written. One token per request. No cookie, nothing stored in the browser.

### Changed
- Requires `quiet-metrics/php-metrics` `^0.8`.

## [0.7.0] - 2026-10-26

### Changed
- **Breaking: PHP 8.3 minimum** (versions below are no longer security-supported: PHP 8.1 since 31 December 2025, PHP 8.2 from 31 December 2026). Symfony 7.0 to 7.3 are dropped as well (out of support): Symfony 6.4 and 7.4 LTS only (`^6.4 || ^7.4`). On an older PHP, Composer keeps resolving 0.6.x.
- Requires `quiet-metrics/php-metrics` `^0.7`.

## [0.6.0] - 2026-09-28

### Added
- **SEO crawl.** New `seo_crawl` boolean option, `false` by default, typically `'%env(bool:QUIET_METRICS_SEO_CRAWL)%'`. When it is `true` and `secret_key` is set, the bundle serves the site ownership proof the Quiet Metrics SEO tab requires before crawling, at `/.well-known/quietmetrics.json` (`GET` and `HEAD`, `application/json`, `Cache-Control: no-store`). Otherwise every request goes through untouched.
- `SiteVerificationListener` on `kernel.request`, priority 200 (before the session, the router and the firewall), main request only. It is registered whatever the configuration, because an `%env()%` value is only known at runtime: the client decides per request.

### Changed
- Requires `quiet-metrics/php-metrics` `^0.6`.

## [0.5.0] - 2026-09-24

### Added
- Public `QuietMetrics\Tracker` alias of the client service. `TrackRequestListener` depends on it, so redefining `QuietMetrics\Tracker` in `config/services_test.yaml` replaces the client in tests. The previous documentation replaced `QuietMetrics\Client` with a stub, which a `final` class cannot accept.

### Changed
- Requires `quiet-metrics/php-metrics` `^0.5`: the page address and referrer are minimized before sending (see the core changelog). No figure changes.

## [0.4.0] - 2026-09-15

### Documentation
- Platform 1.8.0 now lists the top ten paths reported by events named `404`, with counts and previous-period changes. The dashboard uses the event URL's normalized path, dashboard filters and retained history; enabling tracking does not reconstruct older errors. The collection diagnostic keeps rejection and quota counts visible when collapsed.

### Changed
- Automatic pageviews now include rendered HTML/XHTML 4xx/5xx error pages, matching the JavaScript tracker. Redirects, 204/205 responses, non-HTML content and attachments are excluded, along with AJAX, prefetch and opt-out requests.
- Requires `quiet-metrics/php-metrics` `^0.4` for the shared response policy. HTML error pages may increase pageview counts after upgrading; historical data is unchanged.

### Added
- Opt-in `track_404: true`: sends a `404` event with the path alongside the error pageview. Disabled by default; enabling it consumes an additional quota event per 404. Use either this option or JavaScript `data-404` for a given page, not both.

## [0.3.0] - 2026-08-28

### Added
- **Visit continuity cookie.** The visitor fingerprint is recomputed on every hit from the subscriber network and the browser. When that network changes MID-VISIT (switching from mobile data to wifi), the fingerprint changes and the same person was counted as two unique visitors on the same day. `qm_visit` closes that: a first-party cookie of the tracked site, value `1`, sliding ten-minute window refreshed on each hit (`path=/`, `samesite=lax`, `secure` over https). It holds no identifier, its value being the same for everyone, and it is never set for someone who has opted out. Only its presence travels, as the `c` boolean of the payload.

### Changed
- New `VisitListener` on `kernel.response`. Unlike `OptOutListener`, it is registered only when `auto_pageview` is on: a refusal does not depend on a measurement option, a measurement cookie does.
- Requires `quiet-metrics/php-metrics` `^0.3`.

## [0.2.0] - 2026-08-28

Full pre-publication review pending (the core PHP SDK and the Laravel bridge already went through theirs).

### Added
- Opt-out marker: a visitor loading any page of the tracked site with `?qm_ignore=1` stops being counted, and `?qm_ignore=0` puts them back into measurement. The marker is a first-party `qm_ignore` cookie of that site (`path=/`, `samesite=lax`, `secure` over https, five years); it holds no identifier, is never transmitted to Quiet Metrics, and exists only to stop measurement. Nothing is sent while it is present.

### Changed
- **The opt-out marker no longer depends on `auto_pageview`.** It used to travel in the same listener as the automatic pageview, so `auto_pageview: false` disabled it too: on those applications `?qm_ignore=1` did nothing, while reading the refusal kept working. A visitor could therefore stay excluded if they had opted out elsewhere, but could no longer opt out here. A refusal mechanism does not depend on a measurement option. The marker now lives in its own `OptOutListener`, registered on `kernel.response` whatever `auto_pageview` is set to.
- Requires `quiet-metrics/php-metrics` `^0.2`: under 0.x, `^0.1` excludes 0.2.
- The published promise is now "no identification or tracking cookies" rather than "cookie-free". Nothing is stored on the visitor's device in order to measure them; the one exception is the opt-out marker, which they store themselves and which is exempt from consent as an expression of refusal.

## [0.1.1] - 2026-08-27

Documentation and artwork only. The bundle code is unchanged since 0.1.0.

### Changed
- Banner redrawn to the current brand: product typefaces instead of webfonts that were never part of the design system, the damped wave instead of the pre-redesign bars, title in ink rather than in the accent colour.
- Install instructions: `quiet-metrics/php-metrics` is on Packagist, so only this repository needs a VCS entry.

## [0.1.0] - 2026-07-24

First tagged snapshot (private beta).

### Added
- `QuietMetricsBundle` (Symfony 6.4 / 7.x): automatic pageviews on `kernel.terminate` for successful HTML `GET`s, semantic configuration (`quiet_metrics` alias), core SDK `Client` wired as a service.
- `auto_pageview: false` mode for manual control.

### Fixed
- Default endpoint documentation now `https://quietmetrics.dev/api/v1/collect`.
