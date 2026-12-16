# 10: "Adoption pending" badge once an Application is approved

**What to build:** when staff move an Application to Approved (ticket 05), each Pet on it shows an "Adoption pending" badge on its Card (and later its Pet page).
- **While pending:**
  - Select and Apply stay available, with a note that an application is already approved, so visitors can still express interest.
  - Staff can turn this off per site, which makes pending Pets unselectable.
- **When the badge clears:** the badge goes away when the Application moves to Withdrawn or Declined. It also goes away when the Pet leaves the listing (adopted), which needs no action.
- **What reaches the Widget:** only the pending Pet ids, a public fact with nothing about the applicant. Each id is plain text, and no Application data is included.

**Blocked by:** 05

**Status:** resolved

- [x] Approving an Application marks its Pets pending; withdrawing or declining clears them, unless another approved Application names the same Pet
- [x] The Widget shows the badge for pending ids only, and the config carries nothing else about Applications
- [x] The "pending Pets can't be selected" setting is honoured by Select and by the submission route

## Comments

- **Server:** `Purrfect_Match_Applications::refresh_pending()` rebuilds the option `purrfect_match_pending_pets`, a sorted list of Pet ids from Approved, untrashed Applications.
  - It runs on the status action when Approved is entered or left, and on trash, restore and delete of an Application.
  - `pending_pet_ids()` reads the option.
  - Uninstall removes it.
- **Setting:** "Adoption pending: stop visitors selecting them", key `pending_locked`, off by default.
  - Deliberate inversion of the ticket's wording: the repo's checkboxes save an unticked box as 0, so "off by default = still selectable".
  - With it on, the server refuses Applications naming a pending Pet ("Mochi already has an approved application.").
- **Widget:** config gains `pendingIds` (ids only) and `pendingSelectable`.
  - **Every pending Pet:** cards show an "Adoption pending" badge in the card body. It isn't in the photo link, which is hidden from screen readers.
  - **Selectable:** Select and Apply stay. The application's Pets step notes "(an application is already approved)".
  - **Locked:** no Select, and no Apply in Built-in or Link mode. A Pet selected before it was locked leaves the Shortlist with a notice. A re-entry guard keeps a refused storage write from looping.
- **Preview:** `?pending=1`.
- **Glossary:** adds "Adoption pending".
- **Tests:** test-first in both verifiers. The PHP stand-ins now register and fire hooks, so the wiring is tested through a real status change in the review box.
  - Mutation-checked: approved-only, untrashed-only, the status trigger (entering and leaving Approved), the post-type check, the server lock, the Select, add and Apply locks (both modes), malformed ids, the form note, the stale-Shortlist drop, and the loop guard.
