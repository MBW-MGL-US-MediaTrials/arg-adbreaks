# DEC-20261118T193700Z-pine-doorway: Control and standard pause Creatives

- Status: Proposed
- Date: 2026-11-18
- Decision owner: Jonathan Jusczyk

## Context

The study needs three pause Creatives that show no show content: one control
that both brands use (Little Caesars), one standard Ulta Beauty Creative and one
standard L'Oréal Paris Midnight Cream Creative. They use the composed frame from
[decision 0010](0010-composed-pause-creative-and-vite-images.md): a 921×768
artwork, with a dark fill colour in the left fade.

The project brief, "Netflix - Pause Ad Experience", sets these requirements:

- **Ulta:** the pink shopping bag on Ulta's signature orange, with the headline
  "The magic starts with you."
- **L'Oréal:** the Midnight Cream jar on a white gradient, because black and
  white are L'Oréal's core colours, with the headline "Get the skin of your
  dreams."
- **Little Caesars:** the Amazon commercial (`Little_Caesars_15.mp4`): a key
  product image on the commercial's orange, with its original "$9.99 Stuffed
  Pretzel Crust" headline.

Netflix's pause Creative specs do not allow light gradient colours. White text
over the gradient needs a contrast ratio above 3:1. No client packshots or
brand font files were available.

## Options considered

The owner chose the following before the work started:

- **L'Oréal background:** use the same dark shade as the approved L'Oréal Fusion
  artwork, not a white background. The brief's white background conflicts with
  Netflix's rule against light gradients.
- **Product images:** cut the jar and the bag out of Netflix's 5184×4320 Fusion
  composites now, and replace them with client packshots if any arrive.
  Waiting for client files would have blocked the work.
- **Little Caesars headline:** use the original price lockup, taken from the
  video, rather than retyping it in a similar font.
- **Fonts:** Ulta uses the serif style from its banner; L'Oréal uses the same
  sans-serif as its Fusion headlines. Brand logos are included.
- **Little Caesars image:** review two mockups.
  - **Option A:** the whole pizza from about 7.57 s.
  - **Option B:** the pizza in the open box from about 2.3 s. This matches the
    brief's description more closely, but the box is cut off at the right edge.
- **L'Oréal shade:** two dark shades are used in the approved Fusion artwork:
  - **#091125**, used for His & Hers and I Will Find You.
  - **#1f214b**, used for Bridgerton.
- **Ulta headline colour:** the banner's magenta, or white. Magenta on the
  orange has about 2.0:1 contrast, below Netflix's 3:1 minimum; white has
  about 4.6:1.

## Decision

The work follows the owner's choices above. The owner was unavailable to review
the mockups, so the agent made three provisional choices. Each one is
**pending the owner's review**:

- **Little Caesars: option A.** It is the only whole-pizza frame with no price
  or legal text over the crust, and nothing in it is cut off at the edge.
- **L'Oréal: #091125.** Two approved L'Oréal Fusion artworks use it.
- **Ulta: a white headline.** Magenta does not meet Netflix's contrast minimum.

The seeded Creatives are:

| Key | Label | Fill colour |
|---|---|---|
| `ulta-standard` | Ulta Beauty (standard) | #7d2a06 |
| `loreal-standard` | L'Oréal Paris Midnight Cream (standard) | #091125 |
| `littlecaesars-control` | Little Caesars (control) | #7e1a00 |

Ulta and Little Caesars use darkened versions of their brand oranges as fill
colours. The headlines use Fraunces (Ulta) and Montserrat (L'Oréal) from Google
Fonts, standing in for the brand fonts.

## Consequences

- The rows are in `database/seeders/data/030_pause_creatives.csv`, and the
  artworks are in `resources/images/pause-creatives/`.
- The editable HTML source, the extracted images, their provenance and the
  render script are in
  [pause-creative sources](../reference/pause-creative/sources/README.md).
  To switch to option B, use a different shade or swap in client packshots:
  update `art.html` or its assets, re-render, and update this record.
- The cutouts and the Little Caesars frame come from compressed composites and
  video, so they are not studio quality. Client packshots or brand font files
  would replace them.
- Test cells do not use these Creatives yet.
- When the owner approves, set the status to `Accepted`. If the owner chooses
  differently, update the artwork and the seed row before accepting.
- To verify: seed a fresh database and check that the three rows load. Then
  review each Creative in the app's pause frame.
