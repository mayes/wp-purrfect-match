# 05: Handle outcomes: adopted, died in care, returned, unknown

**What to build:** The outcome table in the spec as one mapping in code. Adopted: leave the listing, keep the page as a Success story. Died in care: unpublish quietly, flag open Applications that name the Pet (staff see the flag; the applicant is never contacted automatically), and let staff publish a memorial by choice. Returned to the rescue: list again automatically, leave the Adopted gallery, keep the old Success story as a draft. Anything else: unpublish and show it on a **Needs a decision** list for staff.

**Blocked by:** 04

**Status:** ready-for-agent

- [ ] Every row of the table verified, and an unknown outcome unpublishes and lists for staff
- [ ] An Application naming a Pet that died in care is flagged for staff; nothing is sent to the applicant
- [ ] A returned Pet is listed again with its Story, and its Success story is a draft
