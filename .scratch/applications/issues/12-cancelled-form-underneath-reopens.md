# 12: A cancelled form underneath another one reopens

**Status:** resolved

**Why:** found in the 1.9.3 review and reproduced in Chromium. Minor: it needs two forms open at once, and no answers are lost.

On a page with an adoption list and a needs-foster list:

1. Open the adoption form from a Card, then a foster form from a Card in the other list.
2. Cancel the adoption form, the one opened first.
3. Cancel the foster form.

The adoption form opens again, because the browser steps back to its `#apply` address.

**Expected:** a cancelled form stays closed.

**Where:** `leaveHash()` and `followApplyHash()` in `assets/js/purrfect-match.js`. `testAdoptionBesideFoster` in `tools/verify-newest-sort.mjs` has the setup for a test.

## Comments

**What was built:** a form cancelled while another form's step lies on top is remembered, and stays closed when the browser steps back onto its address. One dead Back press can remain in that case. The changelog line waits for the next release.
