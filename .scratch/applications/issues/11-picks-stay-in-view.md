# 11: Keep the picks and Apply in view

**Status:** resolved

**Why:** audit finding 24. The strip sits above the grid, so on a phone it was 1,730 px away after ticking the fourth Pet. Choosing one gave no visible sign that it worked.

**What was built**

- Nothing picked: unchanged. The strip above the grid says how many Pets can be picked.
- Something picked: a bar after the grid lists the **Shortlist** with Apply (n) and Clear. It sticks to the bottom of the screen while the Pets are on it, then rests below them. The full-Shortlist notice shows there too.
- The strip above keeps its hint while the bar is up. Removing it would move the Pets under the visitor's finger.
- Bottom, not top: many themes have a sticky header that would cover it.
- The bar can't stick when an element around the **Widget** clips or scrolls, or without `overflow: clip` (Safari before 16). The picks then show in the strip, as before.
- Focused controls in the grid scroll clear of the bar. Screens under 18rem high (heavy zoom) get it in place, not stuck.

**Not checked:** Safari and Firefox. The changelog line waits for the next release.

