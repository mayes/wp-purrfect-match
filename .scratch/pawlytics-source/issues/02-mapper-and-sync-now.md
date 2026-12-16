# 02: Copy allow-listed Pets into Pet posts (Sync now)

**What to build:** A pure `map_pet( array $record )` keeps only the allow-listed fields (spec, Implementation Decisions) and drops everything else. A "Sync now" button reads the rescue's adoptable and in-foster Pets page by page and creates or updates `pm_pet` posts by Pawlytics id, with the Story as the post content, the other allow-listed fields as meta, and a slug of name plus a short id suffix. The sync owns the title, its meta and the post status; it writes the content only if staff haven't changed it since the last sync (it keeps a hash). A Pet no longer returned is unpublished, never deleted. Adds `tools/verify-pawlytics.php` (and lists it in `checks.yml`, CLAUDE.md, CONTRIBUTING and `tools/README.md`) with fixtures built from the OpenAPI schema with invented Pets.

**Blocked by:** 01

**Status:** ready-for-agent

- [ ] A fixture whose sensitive fields hold sentinel strings: none survive in posts, post meta, the cache or any output
- [ ] Running the sync twice changes nothing; a staff edit to the Story survives; a removed Pet is unpublished, not deleted
- [ ] Pet page address base is a setting (default `pets`)
