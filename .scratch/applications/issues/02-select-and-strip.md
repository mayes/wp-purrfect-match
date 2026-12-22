# 02: Select Pets and see them in the strip (Shortlist)

**What to build:** variant C's "Select <name>" on each **Card** and a strip above the grid naming the selected Pets with "Apply (n)" and Clear. The **Shortlist** lives in the visitor's browser for this site as Pet snapshots only (id, name, photo, breed, age, Organization), enforces the cap with a clear message, drops Pets missing from a listing the Widget has loaded with a neutral notice ("Milo is no longer available": the plugin can't tell an adoption from a death in care, so it never guesses), expires entries after 30 days, and announces changes politely. When the Adoption form is Off, the strip shows the paused message instead of Apply.

**Blocked by:** 01

**Status:** resolved

- [x] Selections survive reloads and other Widgets on the site; nothing about the visitor is stored
- [x] Cap, pruning, expiry and announcements verified at the Widget seam
- [x] Module off: no Select controls, no storage written

## Comments

- Test-first in `tools/verify-newest-sort.mjs` (five Shortlist tests) and `tools/verify-applications.php` (one strip per Widget, none with the module off). Mutation-checked: dropping the cap, the teaser guard, the "fresh listing" guard, the empty-listing prune, expiry on read, or the neutral wording each turns it red. Chromium check at 1280 and 390 px, Link and Off modes: no overflow, no errors, selections survive reload.
- Review fixes:
  - Cap and "no longer available" notices show in the strip as well as being announced.
  - Pruning runs only on a listing just fetched live, including an empty one; cached listings never prune.
  - Expired entries are hidden on read, even when the listing fails to load.
  - Plural "{names} are no longer available" string; `_x()` context for Select and Clear.
  - Apply opens like the Card's Apply to adopt (new tab, announced).
  - The strip is hidden until it has content.
  - Preview gained `?shortlist=1`.
- Decision: in Off mode the strip doesn't repeat the paused message. The note directly above the grid (ticket 01) already says it, and saying it twice was noise. The strip keeps the selection and Clear, with no Apply.
- Snapshots record the Widget's Organization set (Petfinder Cards don't carry their own), so only a Widget showing the same set prunes. That's conservative: it can keep a gone Pet a little longer, but never drops one wrongly. Pet-level Organizations come with the Pawlytics source.
- Amended 2026-12-22 (audit finding 3): the Organization set alone still dropped picks wrongly. A snapshot now also records its listing (Animal type and status), and only that same listing, loaded whole, prunes. Never a Featured strip, a set with a failed lookup, or a list that came back short. A Pawlytics page may be a cached copy, so it carries the time it was printed and drops only picks older than that. Picks stored before this change are kept until they expire.
- Built-in mode's Apply (to `#apply`) arrives with ticket 04, which also makes that mode selectable.
