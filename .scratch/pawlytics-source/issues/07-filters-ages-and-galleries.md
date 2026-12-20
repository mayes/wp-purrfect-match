# 07: Good-with and Sex filters, real ages, photo galleries

**What to build:** The Widget gains Good-with (dogs, cats, children) and Sex Filters, real ages from the estimated birth date ("2 years, 3 months"), and a gallery on the Pet page and a good first photo on the Card. Photos are loaded from Pawlytics or copied to the Media Library, whichever the photo decision settles.

**Blocked by:** 03 (and the photo decision)

**Status:** resolved (pending review)

- [x] Filters narrow the grid and appear as Chips like the existing ones; flags that are unknown never exclude a Pet wrongly
- [ ] Ages computed on the server from a fixed date in tests; a Pet with no birth date falls back to its age group
- [x] Galleries accessible: alt text, keyboard, no layout shift

## Comments

- **Photo decision (2026-12-20, user):** load photos from Pawlytics' own URLs, as Cards already do; copying to the Media Library waits for a live-key check of whether those URLs expire.
- Filters: a Pawlytics Widget offers Age, Sex and Good with (and Breed unless hidden); it has no Size filter, because Pawlytics has no sizes. Good with keeps every Pet not known to be bad with the group, so an unknown flag never hides a Pet. Chips work as for the other filters. The script gained two filter keys and list-valued matching; the Petfinder Widget's HTML is byte-identical.
- Ages: computed on the server from the estimated birth date ("2 years, 3 months"; "Under 1 month"); the age group (Baby under 1, Young 1–2, Adult 3–7, Senior 8+) feeds the Age filter and the real age shows on the Card and the Pet page. Pawlytics has no age-group field, so a Pet with no birth date shows no age and isn't in any age group; tested against a fixed date.
- Pet page gallery: every photo, in order, each a link to its largest size with alt text "Photo 1 of 2 of Name", all sizes in `srcset`, fixed 640×640 boxes with `object-fit: cover` (no layout shift), lazy loading after the first, a visible focus ring.
- The age-group boundaries are a guess; adjust in `Purrfect_Match_Pet_Pages::age_group()`.
- Review fixes: the dropdown order for Age, Sex and Good with is sent by the server in the site's language; "Any"/"Anyone" carry translator context; the template names its Pawlytics check once.
- **Needs the user's OK:** "a Pet with no birth date falls back to its age group" can't be met as written (Pawlytics has no age group); such a Pet shows no age and matches no Age filter value. Unknown sex likewise matches no Sex value; only Good with keeps unknowns.
- Not done here: a `srcset` on the Card photo (it keeps the 640px first photo from ticket 03), and a Pawlytics version of the `preview/` page (the preview shows the Petfinder Widget, which is unchanged).
