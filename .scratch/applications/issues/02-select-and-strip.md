# 02: Select Pets and see them in the strip (Shortlist)

**What to build:** variant C's "Select <name>" on each **Card** and a strip above the grid naming the selected Pets with "Apply (n)" and Clear. The **Shortlist** lives in the visitor's browser for this site as Pet snapshots only (id, name, photo, breed, age, Organization), enforces the cap with a clear message, drops Pets missing from a listing the Widget has loaded with a neutral notice ("Milo is no longer available": the plugin can't tell an adoption from a death in care, so it never guesses), expires entries after 30 days, and announces changes politely. When the Adoption form is Off, the strip shows the paused message instead of Apply.

**Blocked by:** 01

**Status:** ready-for-agent

- [ ] Selections survive reloads and other Widgets on the site; nothing about the visitor is stored
- [ ] Cap, pruning, expiry and announcements verified at the Widget seam
- [ ] Module off: no Select controls, no storage written
