# 10: "Adoption pending" badge once an Application is approved

**What to build:** when staff move an Application to Approved (ticket 05), each Pet on it shows an "Adoption pending" badge on its Card (and later its Pet page).
- **While pending:**
  - Select and Apply stay available, with a note that an application is already approved, so visitors can still express interest.
  - Staff can turn this off per site, which makes pending Pets unselectable.
- **When the badge clears:** the badge goes away when the Application moves to Withdrawn or Declined. It also goes away when the Pet leaves the listing (adopted), which needs no action.
- **What reaches the Widget:** only the pending Pet ids, a public fact with nothing about the applicant. Each id is plain text, and no Application data is included.

**Blocked by:** 05

**Status:** ready-for-agent

- [ ] Approving an Application marks its Pets pending; withdrawing or declining clears them, unless another approved Application names the same Pet
- [ ] The Widget shows the badge for pending ids only, and the config carries nothing else about Applications
- [ ] The "pending Pets can't be selected" setting is honoured by Select and by the submission route
