# DEC-20261118T201044Z-basalt-pavilion: Serve new study images before the next Vite build

- Status: Proposed
- Date: 2026-11-18
- Decision owner: Jonathan Jusczyk

## Context

[Composed pause Creative and Vite images](0010-composed-pause-creative-and-vite-images.md)
established that the study's image files live with the seed data and are built
by Vite. With no Vite development server running, uploading a new pause Creative
caused a 500 because the image was not in the existing manifest.

## Options considered

- **Rebuild on upload:** Keeps fingerprinted URLs but requires Node and build
  directory access from the web server and coordination between uploads.
- **Serve study images from a public folder:** Removes the build dependency but
  changes the source and deployment layout.
- **Prefer Vite with a source fallback:** Preserves the existing layout and
  fingerprinted URLs while allowing uploads to appear before the next build.

## Decision

Use the Vite URL when available, otherwise serve the source image through a
Laravel route limited to the pause Creative and content thumbnail directories.
Uploads do not start a build.

## Consequences

New filenames work without a rebuild. A same-name replacement for an image
already in the manifest shows the built copy until the next build. Deployments
still build normally, and images and their seed CSVs are committed together.
The fallback returns 404 for missing files and disallows paths outside the
requested image directory.
