# Keep the proven default query; new query shapes are opt-in with fallback

_Status: backfilled (recorded 2026-12-03 from code and history; 1.8.0–1.8.1)._

The default request sends the exact query shape proven in production (an inline `animal_type` sort, no sort variable). Petfinder's endpoint is undocumented and can't be probed from development machines (ADR 0001), so 1.8.0's switch of every request to a new variable-based shape was reverted in 1.8.1. New shapes, such as the **Newest sort**, are opt-in per **Widget**, and if Petfinder rejects one the **Widget** restarts with the default query instead of failing.

## Considered Options

- One query shape for every mode (1.8.0): simpler, but put every existing **Widget** at risk on an unverifiable change. Dropped in 1.8.1.
