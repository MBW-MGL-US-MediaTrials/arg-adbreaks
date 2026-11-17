# DEC-20261117T214511Z-cork-doorway: Creative breaks and reusable Creative pods

- Status: Proposed
- Date: 2026-11-17
- Decision owner: Study owner

## Context

Every test cell will now play the same Creatives: the same number of breaks,
and the same Creatives in the same order within each break. The test controls
only which pause Creative a participant sees. The current design is a
pre-roll and four mid-rolls of one to three Creatives each, all already in
Vimeo.

[Decision 0001](0001-creative-pod-and-test-cell-model.md) used "Creative pod"
for a marked time in a Content and had each test cell list its own Creatives
for every position. Repeating one rotation in every test cell means copying it
and then checking that the copies still match.

The owner asked for reusable pods: a pod is an ordered sequence of one or more
Creatives, and a Content break can later hold one or more pods. Which pods play
at each Content break is assigned per Content, after the final Content list is
in Vimeo.

## Options considered

- **Keep "Creative pod" for marked times and name the sequences something
  else:** no rename, but the owner's word for the sequence would mean
  something different in the code.
- **Rename marked times to "Creative breaks" and use "Creative pods" for the
  sequences:** matches how the owner and the study design talk about them, at
  the cost of a rename across code, routes and docs.
- **Key pods by a hand-typed slug:** readable in CSVs, but someone has to
  invent and police each one.
- **Key pods by a generated ULID, with a required description:** keys never
  need choosing or changing, and the description gives each pod a name the
  team recognises.

## Decision

- A marked time in a Content is a **Creative break**. The `/dev` page, tables,
  routes and code use that name.
- A **Creative pod** is a reusable, ordered sequence of one or more Creatives.
  Its key is a lowercase ULID generated when it is created. Its description is
  required and unique, ignoring case.
- Pods are approved setup: they are saved to `060_creative_pods.csv` and
  `070_creative_pod_creatives.csv` and restored by `CreativePodSeeder`
  ([decision 0006](0006-ordered-csv-seeds-and-playback-refresh.md)).
- The rename and the reusable pods ship in one pull request, stacked on the
  record-ID pull request.

## Consequences

- The five pods from the current design are committed: Pre-roll and Mid-roll 1
  to 4. The `/dev/creative-pods` page creates, reorders, edits and deletes
  pods.
- Follow-up pull requests assign pods to each Content's breaks on
  `/dev/break-pods` (`080_creative_break_pods.csv`) and play them in order.
  They remove the per-test-cell Creative lineups (the
  `test_cell_break_creatives` table and `050_test_cell_break_creatives.csv`),
  so a test cell sets only its pause Creative. A Content whose break count
  differs from most study Content, pods saved for a break the Content no
  longer has, and a break with no pods are warnings on `/dev/preview`, not
  blockers.
- When this record is accepted, mark decisions 0001 and 0008 as partly
  superseded by it.
