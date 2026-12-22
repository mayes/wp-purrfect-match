# 04: The Needs-foster list and "Apply to foster"

**What to build:** `[purrfect_match needs_foster="1"]` (Pawlytics only) lists just the Pets flagged as needing a foster, served from Pet posts like the rest of the Widget. Their Cards offer Apply to foster, which opens the Foster form (Built-in) or the hosted foster form (Link) with that Pet named. An empty list shows a friendly panel with the general Apply to foster.

**Blocked by:** 02 (and step 2, PR #25)

**Status:** ready-for-human (built on `feature/foster`; waiting for maintainer review)

- [x] Only `needs_foster` Pets are listed; ignored on Petfinder; the count matches `[purrfect_match_stat show="needing_foster"]`
- [x] Apply to foster names the Pet; the Adoption Apply is not offered on that list

## Notes from the build

- **`[purrfect_match needs_foster="1"]`** lists, newest first, the Pets that need a foster, from the same Pet posts as every other Card. It's ignored on Petfinder, and a `featured` strip keeps its own pick.
- **The count** matches the "needing a foster" Site number when the Widget shows every species. With an Animal type set, the list shows that species only, while the Site number counts them all.
- **Apply to foster:**
  - Built-in: opens the Foster form in place of the list, with that Pet named on a "Pet" step. The visitor can remove the Pet, and the form then says it names none.
  - Link: the hosted foster form, with `pet`, `pet_id` and the Foster prefill field.
  - Off: the Foster paused message, and Cards offer only "Meet {name}".
  - Closing the form returns focus to the button that opened it.
- **Nothing adoption-related on the list:** no Shortlist, no Apply to adopt, no `#apply`.
- **Also left off the list:** the no-script list of every Pet. Its results, filters and no-script note say "pets needing a foster". The banner text is the site's own and can be set per shortcode (`title`, `eyebrow`, `subtitle`).
- **Empty list:** "No pets need a foster right now", with a general "Offer to foster" (Built-in or Link). With no Foster form to offer, it says to check back instead, with no button. The copy says "pets", so it fits any Animal type.
- **The shared form** now decides its Pets step each time it opens, so a general offer has no Pet step and answers carry over from a cancelled form. The adoption Widget's form is unchanged (always a Pets step).
- **Adoption-only and ordinary Pawlytics Widgets:** byte-identical output in all four render modes.
