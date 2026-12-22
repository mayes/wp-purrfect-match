# 11: Adopted gallery and Success stories

**What to build:** Adopted Pets stay as Success stories on their Pet pages, shown in an **Adopted gallery** (a shortcode and a page section), and a "Recently adopted" strip on Pet pages. Staff can add a short story to an adopted Pet.

**Blocked by:** 03, 05

**Status:** resolved (pending review)

- [x] Gallery lists only adopted Pets with a published page; returned Pets leave it
- [x] A returned Pet's old Success story stays a draft until staff publish it

## Comments

- `includes/class-success-stories.php`: `[purrfect_match_adopted show="adopted|memorial" limit="12" title="" fallback=""]` prints a photo wall of published Pet pages whose outcome is adopted (newest adoption first, by Pawlytics' latest adoption event; a Pet with no adoption date says just "Adopted" and comes last: no month is made up), each linking to its Success story with "Adopted in Month Year". `show="memorial"` lists only pages of Pets that died which staff chose to publish, labelled "In memory". Password-protected pages are left out; nothing about who adopted exists to show.
- Pet pages: an adopted Pet's page shows "Adopted in …" and its published Success story, with no Apply; a memorial page shows its tribute only (no facts, no labels); every listed Pet's page ends with a "Recently adopted" strip (up to four).
- Staff box "Success story" on the Pet screen: plain text (2000 characters), shown only when ticked; nonce and edit right checked; the sync never touches it. A Pet that returns to the rescue leaves the gallery and its published story goes back to a draft, with a note in the box, until staff publish it again (also after a later adoption).
- Mapper gains `adopted_on` (ADR 0008 updated).
- Review fixes: memorial pages show the tribute only; the adopted badge has its own style; gallery photos are decorative (the link names the Pet); entries are read once per request (at most 500) and refreshed after a sync; `Success_Stories::hold()` owns sending a story back to a draft; GLOSSARY's Adopted gallery wording matches the shortcode.
- Known: the gallery title is an h2; a dedicated Widget layout for the gallery wasn't built (the shortcode and the Pet-page strip cover the stories).
