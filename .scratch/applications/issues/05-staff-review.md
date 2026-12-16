# 05: Review Applications in wp-admin

**What to build:** a list of **Applications** (type, Pets, applicant, date, **Application status**) with status and per-Pet filters, a single Application view with every answer, the status control (New, In review, Approved, Declined, Withdrawn) and private notes with author and date, all behind a dedicated "review applications" capability granted to administrators.

**Blocked by:** 04

**Status:** resolved

- [x] Users without the capability can't list, view, or change Applications (screens and REST)
- [x] Status changes and notes verified at their seam

## Comments

- **Approach:** built on WordPress's own screens for the private `pm_application` post type, giving search, paging and trash for free. `includes/class-application-admin.php` adds:
  - **List columns:** Applicant (the title, now just the name), Type, Pets, Status, Date.
  - **Filters:** a status filter, and a per-Pet filter where each Pet name links to every Application for that Pet (story 23). This uses one `_pm_pet_id` meta row per Pet, written at submission.
  - **Single view:** every answer under its question, with choices shown by label and line breaks kept. It also shows the Pets with links to the per-Pet list and to their listing, where Cards link today.
  - **Review box:** the status control, private notes with author and date, and Save review. The Publish box is removed and the post is forced private, though trash and restore still work.
  - **No Quick Edit or bulk Edit**, and nobody creates an Application by hand (`create_posts` is `do_not_allow`).
- **Capability:** `pm_review_applications`.
  - Every post capability of the type maps to it (`map_meta_cap` false).
  - It's given to the administrator role once, recorded in the option `purrfect_match_caps_granted`, so a site can remove it and the plugin won't re-add it. Other roles get it only when granted.
  - Uninstall removes it.
  - Applications stay out of the REST API (`show_in_rest` false; tested in ticket 04's section).
- **Recorded for later tickets:**
  - `_pm_status_log` (status, user, time) records review times and history.
  - The action `purrfect_match_application_status` ($post_id, $new, $old) fires once per status change; tickets 06 and 10 hook it.
  - Status and meta-key constants live on `Purrfect_Match_Applications`.
- **Decision: staff can delete Applications** (trash, then delete permanently), for spam that gets past the checks and for manual erase requests. Retention and the eraser come in ticket 07.
- **Tests and checks:** test-first in `tools/verify-applications.php`.
  - Covers: the capability grant (once, removable), the post type's caps, columns and escaping, the filters (allow-listed, merged, this list only), the single view, nonce (per Application) and capability gates, status allow-list and log, the status action, plain-text notes (ADR 0004: stored as typed, escaped when shown), Publish box removal, forced-private including restore, and the Quick Edit and bulk Edit removal.
  - The nonce stand-in now checks the action.
  - Mutation-checked: 24 guards, each turning a test red.
- **Not done: a real-WordPress smoke test.** Installing WordPress here was blocked by the session's permissions. Before release, check the Applications menu, list, filters and review box on a staging site.
