# 07: Good-with and Sex filters, real ages, photo galleries

**What to build:** The Widget gains Good-with (dogs, cats, children) and Sex Filters, real ages from the estimated birth date ("2 years, 3 months"), and a gallery on the Pet page and a good first photo on the Card. Photos are loaded from Pawlytics or copied to the Media Library, whichever the photo decision settles.

**Blocked by:** 03 (and the photo decision)

**Status:** ready-for-agent

- [ ] Filters narrow the grid and appear as Chips like the existing ones; flags that are unknown never exclude a Pet wrongly
- [ ] Ages computed on the server from a fixed date in tests; a Pet with no birth date falls back to its age group
- [ ] Galleries accessible: alt text, keyboard, no layout shift
