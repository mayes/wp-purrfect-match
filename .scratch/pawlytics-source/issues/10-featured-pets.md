# 10: Featured Pets strip

**What to build:** A Widget variant picks the newest, longest-waiting, needs-foster or staff-picked Pets and falls back to the newest, so a page's fixed row of cats is replaced by live ones. Adopted or gone Pets drop out on their own.

**Blocked by:** 03

**Status:** resolved (pending review)

- [x] Each pick rule verified against fixtures; an empty pool shows nothing rather than an error
- [x] Cards match the Widget's Cards (one template)

## Comments

- `[purrfect_match featured="newest|longest|foster|staff" limit="4"]` (Pawlytics only; ignored on Petfinder) turns the Widget into a strip: no banner, filters or link list, the same JS Card template, all Pets shown at once (limit, default 4, at most 12). An empty pool prints nothing.
- Picks (`Purrfect_Match_Pet_Pages::featured()`): the pick first, filled with the newest. Newest/longest use the date the Pet came in: the mapper's new `since` (latest intake event date; type and date only), or the Pet page's date when Pawlytics has none. Needs-foster from the synced flag; staff picks from a "Feature this Pet" box on the Pet screen (`_pm_featured`, staff-owned, nonce and edit right checked, never touched by the sync). Adopted and unpublished Pets drop out because the pool is the Widget's Cards.
- The sorting facts stay on the server; a Featured Card has exactly the Widget's Card fields.
- Petfinder and the full Pawlytics Widget: unchanged bytes (parity diff of both against the previous commit); the shortcode help lists `featured`.
- Review fixes: the strip is named by its title (`aria-label`; its heading isn't printed), its results heading is an h2, it has its own live region, its no-script note doesn't promise a list, same-day Pets are in name order, and a fake-DOM test drives a strip with no controls.
- Not done: a Featured variant in `preview/` (the preview shows the Petfinder Widget).
