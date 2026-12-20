# 04: The Needs-foster list and "Apply to foster"

**What to build:** `[purrfect_match needs_foster="1"]` (Pawlytics only) lists just the Pets flagged as needing a foster, served from Pet posts like the rest of the Widget. Their Cards offer Apply to foster, which opens the Foster form (Built-in) or the hosted foster form (Link) with that Pet named. An empty list shows a friendly panel with the general Apply to foster.

**Blocked by:** 02 (and step 2, PR #25)

**Status:** ready-for-agent

- [ ] Only `needs_foster` Pets are listed; ignored on Petfinder; the count matches `[purrfect_match_stat show="needing_foster"]`
- [ ] Apply to foster names the Pet; the Adoption Apply is not offered on that list
