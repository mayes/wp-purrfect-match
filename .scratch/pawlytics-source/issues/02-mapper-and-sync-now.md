# 02: Copy allow-listed Pets into Pet posts (Sync now)

**What to build:** A pure `map_pet( array $record )` keeps only the allow-listed fields (spec, Implementation Decisions) and drops everything else. A "Sync now" button reads the rescue's adoptable and in-foster Pets page by page and creates or updates `pm_pet` posts by Pawlytics id, with the Story as the post content, the other allow-listed fields as meta, and a slug of name plus a short id suffix. The sync owns the title, its meta and the post status; it writes the content only if staff haven't changed it since the last sync (it keeps a hash). A Pet no longer returned is unpublished, never deleted. Extends `tools/verify-pawlytics.php` (added in ticket 01) with fixtures built from the OpenAPI schema with invented Pets.

**Blocked by:** 01

**Status:** resolved (pending review)

- [ ] A fixture whose sensitive fields hold sentinel strings: none survive in posts, post meta, the cache or any output
- [ ] Running the sync twice changes nothing; a staff edit to the Story survives; a removed Pet is unpublished, not deleted
- [ ] Pet page address base is a setting (default `pets`)

## Comments

- Built in `includes/class-pawlytics-sync.php`: `map_pet()` (allow-list), `run()` (read everything first, write only after a complete read, transient lock, 50-page cap), `register_post_type()` (only while Pawlytics is the source), `maybe_flush_rewrites()` (once per change), Sync now, and the last-result line.
- The Pawlytics client now has one `request()` used by Test connection and the sync; `message_for()` gives the fixed sentence per failure code.
- Keyed on the record `id`, with the animal's own id kept as `_pm_pl_alt_id` until a live key shows which one the change feed uses (ticket 04).
- A staff-drafted Pet that drops out of Pawlytics is left alone (not marked), so it never re-publishes by itself.
- Follow-up (2026-12-20): Pet names are stored as escaped post titles (`esc_html`), like the Story, so a theme printing `the_title()` can't output markup and kses (scheduled runs, multisite) leaves them unchanged, so the sync settles; every reader decodes with `Purrfect_Match_Pet_Pages::title()` and escapes on output. Tested with a kses mode in the stand-ins.
