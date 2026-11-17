# 0012: Approved Content IDs in the survey API

- Status: Accepted
- Date: 2026-11-17
- Decision owner: Study owner
- Source: The owner's answers on
  [#60](https://github.com/MBW-MGL-US-MediaTrials/Netflix-BrandXContent-2026-Laravel/issues/60),
  2026-11-17

## Context

The research team supplied the final list of ten approved Content IDs, such as
`love_is_blind`. The survey intake API identified Content by a `content` field
holding a numeric Vimeo video ID, which changes on every re-upload and is not
the team's vocabulary. Only five of the ten titles are in Vimeo's Approved
Content folder so far.

## Options considered

- **Keep the numeric Vimeo ID:** no change for the survey, but it ties survey
  programming to Vimeo uploads and accepts any Content in the catalog.
- **Accept both fields during a transition:** softer cut-over, but two
  identifiers to validate and document. Decipher is not connected yet
  ([#49](https://github.com/MBW-MGL-US-MediaTrials/Netflix-BrandXContent-2026-Laravel/issues/49)),
  so nothing depends on the old field.
- **Accept only `content_id` from the approved list:** one stable identifier,
  mapped to a Vimeo video in committed seed data.

## Decision

The intake API takes `content_id` instead of `content`, with no transition
period. Only the ten values in `App\ApprovedContent` are accepted. Numeric
Vimeo IDs and unknown values return 422. An approved ID with no active mapped
Content returns 422 saying it is not mapped yet.

Each approved ID maps to at most one Content row through `content_id` on
`media_assets` and in `010_media_assets.csv`, edited in `/dev/catalog`.

## Consequences

- The survey must send `content_id`.
- The five titles not yet in Vimeo (`the_ultimatum`, `his_and_hers`,
  `virgin_river`, `i_will_find_you`, `fool_me_once`) are rejected until they
  are uploaded and mapped. `/dev/catalog` lists unmapped IDs.
- Changing the approved list is a code change to `App\ApprovedContent`.
- Production needs `php artisan migrate --seed` to add the column and restore
  the mappings.
