# 09: Site numbers from Pawlytics

**What to build:** The sync recomputes totals from Pet statuses and from event `type` and `date` only (never the people in events) and saves just the numbers. `[purrfect_match_stat]` prints one: adopted in a year or since a date, taken in since a date, available now, needing a foster, typical adoption fee. Options for rounding ("500+") and fallback text; never prints 0 or an error. Settings show "last updated".

**Blocked by:** 04

**Status:** ready-for-agent

- [ ] Each figure verified with worked examples from fixtures; the stored option holds only numbers
- [ ] No key, stale data or a non-Pawlytics source shows the editor's fallback text
