# 0007: Nuevo vendor files and license

- Status: Accepted
- Date: 2026-11-13
- Decision owner: Jonathan Jusczyk

## Context

The player uses Video.js with the proprietary, domain-licensed Nuevo plugin
(issue #8). The owner supplied two Nuevodevel distributions:

| Archive | Contents | SHA-256 |
|---|---|---|
| `storage/plugins/videojs.nuevo.gold_technologyfocusgroups.com.zip` | Nuevo 15.7.0, Video.js 8.24.0, skins, plugins, examples | `a6a30373858a806747c96b0ba28196f643c304cb7e86d445f8e45c4d0b03d434` |
| `storage/plugins/vastpro.zip` | VAST-PRO plugin | `acd6945c7e1d9c0e74f9a49252332aa62821ff167e25c7e5d28fbf6ad649d36b` |

The Nuevo archive's `README.txt` says 15.5.0, but the bundled `nuevo.min.js`
header says 15.7.0. The file header is authoritative. The archive name shows
the license is issued for `technologyfocusgroups.com` and its subdomains.

## Options considered

- **Commit the vendor files:** pages and production work from a plain
  checkout, with no Vite or provisioning step. The proprietary files live in a
  private repository.
- **Provision at deploy:** keeps proprietary files out of Git, but every
  environment needs a separate, undocumented download step.

## Decision

- Commit the runtime files unmodified to `public/vendor/videojs-nuevo/`:
  `video.min.js`, `nuevo.min.js`, and each skin's `videojs.min.css`. Pages load
  them as static files, so production does not depend on Vite.
- Keep both original archives in `storage/plugins/` as the source record.
  Add plugins from the archive only when a feature needs one, and leave them
  unmodified. `plugins/vroll.js` (vroll 5.0.0, SHA-256
  `61c014abd5577c3569a7ceb54b8d356d24bc99ff92d4a87904c17625446d2c71`) plays
  Creative pods ([decision 0009](0009-creative-playback-and-pause-creative.md)).
- Do not use VAST-PRO. Creative is configured by test cells in this app, not
  by VAST tags. The archive is kept for completeness.
- Each deployment sets one `NUEVO_LICENSE_KEY` in `.env`, the key for its
  `APP_URL` hostname. It feeds `config('services.nuevo.license_key')`.
  `GET /nuevo/license.js` serves it as `window.nuevoLicenseKey` with
  `Cache-Control: no-store`, and returns 503 when the key is unset.
- The licensed keys (`127.0.0.1`, `technologyfocusgroups.com`,
  `agileresearchgroup.com`, `magna-skunkworks.com`) are committed in
  `.env.example`, with `127.0.0.1` active. Each key works only on its domain
  and every browser can see it, so it is not a secret like the Vimeo token.
  (Amended 2026-11-13 by the owner on #8; this record first said to keep the
  key out of Git.)

## Deployment correction (2026-11-17)

The endpoint is now `GET /nuevo/license`, superseding the `.js` URL above.
The deployment's Nginx configuration handles `.js` requests as static files
before Laravel. The extensionless route follows the verified approach in
`va_nr_26` without changing server configuration. Its named route, JavaScript
response, configuration source, and cache policy are unchanged.

## Consequences

- Upgrading Nuevo means adding the new archive, replacing the files in
  `public/vendor/videojs-nuevo/`, and updating this record's versions.
- The skin is not chosen yet. All skins are available until one is selected.
- A test server must use a hostname under one of the licensed domains, or the
  player will not accept the key. The player page (#21) verifies the
  `127.0.0.1` key first.
- Plugin file names such as `videojs.banner.js` may match ad-blocker filter
  lists. The Nuevo spike (#22) checks this before any plugin is loaded.
