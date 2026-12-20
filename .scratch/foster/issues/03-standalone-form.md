# 03: A standalone application form shortcode

**What to build:** `[purrfect_match_form type="foster"]` shows the built-in form without a grid (Off: the paused message; Link: a button to the hosted form). The form code gets a small mount function that the Widget and the shortcode share.

**Blocked by:** 02

**Status:** ready-for-human (built on `feature/foster`; waiting for maintainer review)

- [x] The form works the same in a Widget and standalone (fake-DOM test for both)
- [x] Unknown `type` prints nothing; Adoption works too

## Notes from the build

- **One form, two places.** The form code moved out of the Widget into a shared `createApplyForm`. The Widget's form tests pass unchanged, and Widget output is byte-identical in all four modes.
- **`[purrfect_match_form type="foster"]`.** `type` defaults to Foster, and `type="adoption"` works too. An unknown type, the module off, or Link mode with no form URL prints nothing.
  - **Off:** that type's paused message.
  - **Link:** a button to that type's hosted form, opening in a new tab.
  - **Built-in:** the step-by-step form, with the site's brand colours and its own live region.
- **Standalone Foster.** It names no pet, so there's no Pets step. It never reads or clears the adoption Shortlist. Its thanks reads "We received your application." There's no Cancel or "Back to pets", since there's no grid to return to. Loading the page doesn't move focus.
- **Standalone Adoption.** It applies for the visitor's Shortlist from the site's Listing source, as the Widget does. With an empty Shortlist it says to choose pets first.
- **Per-type tokens.** The token route takes `?type=`, and Foster tokens are signed separately, so one type's token can't send another's form. Adoption tokens are signed exactly as before, so open Adoption forms keep working across the upgrade.
- **Brand colour:** a stored brand colour that isn't a hex colour falls back to the default, as in the Widget. `type` must name a type exactly (case and surrounding spaces aside).
- **Not yet:** a `preview/` page for the standalone form, and its axe check. Both are listed for the WCAG audit in `.scratch/roadmap.md`.
