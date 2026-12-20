# 05: Handle outcomes: adopted, died in care, returned, unknown

**What to build:** The outcome table in the spec as one mapping in code. Adopted: leave the listing, keep the page as a Success story. Died in care: unpublish quietly, flag open Applications that name the Pet (staff see the flag; the applicant is never contacted automatically), and let staff publish a memorial by choice. Returned to the rescue: list again automatically, leave the Adopted gallery, keep the old Success story as a draft. Anything else: unpublish and show it on a **Needs a decision** list for staff.

**Blocked by:** 04

**Status:** resolved (pending review)

- [ ] Every row of the table verified, and an unknown outcome unpublishes and lists for staff
- [ ] An Application naming a Pet that died in care is flagged for staff; nothing is sent to the applicant
- [ ] A returned Pet is listed again with its Story, and its Success story is a draft

## Comments

- `includes/class-pet-outcomes.php` holds the table (`TABLE`), `classify()` (reads only a record's status; events are never read, so an unfamiliar status is unknown) and `apply()`. Adopted keeps the page, died and anything else comes down; nothing is emailed.
- The full sync looks up each missing published Pet (up to 25 a run, before writing anything; a failed look-up fails the run). A 404 is "removed from Pawlytics": unpublished, no decision. A Pet whose outcome is already settled isn't looked up again, so a memorial staff publish stays up.
- Returned: an adopted Pet listed again clears its outcome, is a Card again, gets `_pm_pl_success_held` and a history entry. **Ticket 11 (Adopted gallery) must treat `_pm_pl_success_held` as "keep this Success story as a draft"** and use `_pm_pl_outcome = adopted` for the gallery.
- Needs a decision: Pets list view with a count, a notice there, and the decision closes when staff publish or trash the page. Open Applications that name a Pet that died show "(no longer available: check before replying)" in the staff list and review screen; closed ones don't.
- **Needs a live key:** the real `status` and event type names. `TABLE` is a guess for died/transferred/returned-to-owner wording; anything it doesn't know is unknown and goes to staff, so a wrong guess is safe, and a one-line fix.
- Pet statuses are stored in the table's wording (lower case, words joined by "-").
- Review fixes: the died flag clears when the Pet is listed again or its outcome is corrected; a look-up that fails with a 5xx or timeout skips that one Pet (it stays live, tried next run) while a 429, 401 or 403 stops the run; a Pet screen box shows the outcome, what Pawlytics said and any return to the rescue.
- Deliberate: a record with no status at all is left exactly as it is (never unpublish on doubt); a memorial is staff publishing the page, and a dedicated tribute section is ticket 11.
