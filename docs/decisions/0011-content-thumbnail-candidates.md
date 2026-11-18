# 0011: Content thumbnail candidates per approved Content

- Status: Accepted
- Date: 2026-11-17
- Decision owner: Study owner
- Source: The owner's answers while reviewing 2:3 artwork for the pause Creative,
  2026-11-17

## Context

[Decision 0010](0010-composed-pause-creative-and-vite-images.md) gave each
Content one thumbnail, stored in `thumbnail_file` on the Vimeo row and named by
Vimeo video ID. Two facts made that insufficient:

- Not every approved Content is on Vimeo yet, but the research team needs to
  pick artwork for all of it now.
- Most official key art carries its title, tagline or Netflix credit near the
  bottom, where the pause Creative draws its play button and progress bar. The
  team needs to compare several posters per title and change its mind.

## Options considered

- **Keep one file per Vimeo row:** simplest, but cannot hold artwork for
  Content that is not on Vimeo, and discards the alternatives.
- **Candidates per approved Content ID, one assigned:** every collected
  poster is kept and reviewable; the assignment survives Vimeo re-uploads
  because it is keyed by the stable approved Content ID.

## Decision

Keep thumbnail candidates per approved Content ID, with exactly one assigned.

- Candidates are rows in `content_thumbnails` (`content_id`, `file`,
  `source_url`, `is_assigned`) and committed seed data in
  `015_content_thumbnails.csv`. Images live in
  `resources/images/content-thumbnails/{content_id}/`.
- The latest action wins: an upload adds a candidate and assigns it; assigning
  another candidate later replaces it. The assigned candidate cannot be removed
  until another is assigned.
- Content mapped to an approved Content ID uses its assigned candidate. Its
  per-row `thumbnail_file` upload is rejected. Content without an approved ID,
  such as the Big Buck Bunny test clip, keeps `thumbnail_file`.
- `/dev/catalog` lists every approved Content with its candidates, including
  Content not yet on Vimeo.
- Imported artwork records its `source_url`. The owner confirmed usage rights
  for the study; Netflix may also supply artwork.

This supersedes only decision 0010's provision that a thumbnail belongs directly
to the Content row and is named by Vimeo ID. Missing thumbnails still block
preview and participant playback with a setup error.

## Consequences

- The initial import has 31 candidates from TMDB for all ten approved Content,
  preferring posters without text near the bottom. The Ultimatum has no
  textless poster; its initial assignment has text at the top only, and
  textless key art should be requested from Netflix.
- Images are downscaled to at most 1200 px wide. Production needs
  `npm run build` after candidates change, as for all Vite images.
- Saves follow the seed-file transaction and read-back rules: a failed CSV or
  image write rolls back the database and files.
