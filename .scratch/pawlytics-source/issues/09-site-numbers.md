# 09: Site numbers from Pawlytics

**What to build:** The sync recomputes totals from Pet statuses and from event `type` and `date` only (never the people in events) and saves just the numbers. `[purrfect_match_stat]` prints one: adopted in a year or since a date, taken in since a date, available now, needing a foster, typical adoption fee. Options for rounding ("500+") and fallback text; never prints 0 or an error. Settings show "last updated".

**Blocked by:** 04

**Status:** resolved (pending review)

- [x] Each figure verified with worked examples from fixtures; the stored option holds only numbers
- [x] No key, stale data or a non-Pawlytics source shows the editor's fallback text

## Comments

- `includes/class-site-numbers.php`: a daily job (and Sync now) reads the adoptable, in-foster and adopted lists, reading only each record's status, `needs_foster`, `adoption_fee` and its events' type and date, and keeps `purrfect_match_site_numbers`: available now, needing a foster, the median of the listed Pets' fees in the most common currency (other currencies aren't mixed in), and per-day counts of adoptions and intakes (an event without a usable date isn't counted). Nothing is saved unless every page was read; a rate-limit wait is honoured.
- `[purrfect_match_stat show="adopted|taken_in|available|needing_foster|fee" year="2026" since="2025-01-01" round="100" cents="0" fallback="…"]`. Adopted/taken in default to this calendar year. `round` floors to a multiple and adds "+" ("537" → "500+"). Zero, missing, more than three days old, no key or a Petfinder site all print the fallback (or nothing). Settings show "Site numbers updated … ago".
- Worked example and a leaf-by-leaf check that the stored option holds only numbers, dates, a currency code and its own key names.
- **Limits, need a live key:** "taken in" counts intake events on Pets in the adoptable, in-foster and adopted lists only (Pets later transferred or that died aren't read). Intake event type names are a guess (`INTAKE_TYPES`), adoption types come from the outcome table. The fee unit is unknown: `cents="1"` divides by 100.
- Review fixes: the fee median uses one currency; a 429 while counting sets the shared wait; Sync now queues the count as an immediate background job instead of making the admin wait; ADRs 0008 and 0010 record the reads and the derived copies.
- The regular 15-minute change-feed run doesn't recount (it reads only what changed); the daily job does.
