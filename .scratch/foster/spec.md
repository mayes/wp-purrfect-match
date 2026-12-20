# Spec: Foster (roadmap step 3): a Needs-foster list and the Foster Application type

**Status:** needs-triage (drafted while the maintainer was away; the decisions in "Questions for the maintainer" need an answer before building)

Roadmap step 3 (`.scratch/roadmap.md`). Builds on step 1 (Applications engine, ADR 0007) and step 2 (Pawlytics Listing source, ADR 0008–0010). Question set: `.scratch/applications/question-sets.md` → Foster. Glossary: **Application type**, **Application**, **Shortlist**, **Needs a decision**, **Site number**.

## Problem Statement

A rescue that runs on foster homes has to recruit fosters as hard as adopters, but its site can only say "we need fosters" in hand-typed copy. Visitors can't see which Pets need a foster today, and the foster form is an embedded third-party form whose answers land outside the site, with no link to the Pets and none of the staff review, privacy and retention the Adoption form now has.

## Solution

Two pieces, each useful alone:

1. **Needs-foster list.** With Pawlytics as the Listing source, a Widget can list only the Pets Pawlytics flags `needs_foster`, with a live count (the existing `needing_foster` Site number). Their Cards offer **Apply to foster** instead of Apply to adopt.
2. **Foster Application type.** A second Application type on the step-1 engine: its own form mode (Off, Link to a hosted form, Built-in), question set, wording, staff recipients, and the same staff review, emails, privacy export and erase, retention and CSV export. A Foster Application may name Pets (from the needs-foster list) or none (a general offer to foster). A standalone form shortcode lets a Foster page show the form without a grid.

Petfinder sites get piece 2 only: Petfinder has no needs-foster flag.

## User stories

1. As a visitor, I want to see which cats need a foster right now, so that I know my help is needed for a particular cat.
2. As a visitor, I want "Apply to foster" on those Cards, which starts a foster application with that cat named, so that I don't retype it.
3. As a visitor, I want to offer to foster without picking a cat, so that I can help with whoever comes in next.
4. As a visitor, I want the foster form to ask only what changes a decision (space, which fosters I can take, for how long, transport), so that it's quick.
5. As a visitor using a keyboard or screen reader, I want the "which fosters could you take" choices as a labelled group of checkboxes, so that I can answer without a mouse.
6. As a site admin, I want the Foster form's own mode (Off with a message, Link to our hosted form, Built-in), independent of the Adoption form, so that I can pause one without the other.
7. As a site admin, I want new Foster applications emailed to our foster coordinator, not the adoption team, so that the right person sees them.
8. As a site admin, I want to reword the Foster questions, so that they use our terms.
9. As staff, I want Foster applications in the same list as Adoption ones, filterable by type, so that I review them where I already work.
10. As staff, I want a Foster application's answers, Pets (if any), status, notes and history, so that I can follow up.
11. As an applicant, I want my foster application covered by the same export, erase and automatic deletion as adoption ones, so that my data is handled the same way.
12. As an editor, I want a "cats needing a foster" count on the Foster page that never shows 0 or an error, so that the copy stays true.

## Implementation decisions

- **Types.** `Purrfect_Match_Questions::TYPE_FOSTER = 'foster'` with the question set from `question-sets.md`; `Application_Admin::types()` gains Foster. Everything keyed by type (wording, recipients, mode) follows the pattern already used for Adoption: `foster_form_mode`, `foster_form_url`, `foster_prefill_param`, `foster_recipients`, `foster_paused_message`, and wording under the existing wording setting.
- **New question kind `choices`** (tick any that apply): a fieldset with a legend and checkboxes; the server accepts only listed values, stores a list, and shows it joined in review, emails, CSV and the privacy export. Required means at least one ticked.
- **Pets on a Foster application are optional.** The Shortlist stays an adoption tool; "Apply to foster" on a needs-foster Card opens the Foster form with that one Pet named (removable). At most 1 Pet per Foster application (maintainer's decision).
- **Needs-foster list** (Pawlytics only): `[purrfect_match needs_foster="1"]` filters the Widget's Cards to `_pm_pl_needs_foster = 1` on the server (no second data path, ADR 0010). Ignored on Petfinder. Cards in that list get `fosterCta` and render Apply to foster (Built-in: opens the Foster form; Link: the hosted foster form with `pet` and `pet_id`). Empty list: a friendly "No cats need a foster right now" panel with the general Apply to foster.
- **Standalone form:** `[purrfect_match_form type="foster"]` renders the built-in form outside a Widget (the form code moves behind a small mount function the Widget also uses). Off: the paused message. Link: a button to the hosted form.
- **REST:** the existing `/applications` route takes `type`; validation, spam checks (token, fill time, honeypot, hourly limit), emails and retention are shared. The token is per type.
- **Staff:** list filter by type; per-type email recipients; CSV export columns per type (choices joined with "; ").
- **Count:** the existing `[purrfect_match_stat show="needing_foster"]`.

## Testing decisions

- Extend `tools/verify-applications.php`: the `choices` kind (valid, invalid value, none ticked when required, stored list, shown joined), Foster submissions with and without Pets, per-type mode/recipients, type filter, CSV and privacy export for Foster.
- Extend `tools/verify-pawlytics.php`: `needs_foster="1"` lists only flagged Pets; ignored on Petfinder; empty list panel.
- Extend `tools/verify-newest-sort.mjs`: Apply to foster on needs-foster Cards; the standalone form mounts without a grid; the choices group's keyboard and labelling.
- Petfinder and default Adoption-only output stay byte-identical (parity renders, as in step 2).

## Out of scope

- Volunteer and Rehoming types (steps 4–5), which reuse `choices`.
- Matching fosters to Pets, foster calendars, or anything written back to Pawlytics (the API is read-only).
- Time-in-foster figures (needs `location_history`, which carries foster carers' details).

## Questions for the maintainer (each with a recommendation)

1. **Pets on a Foster application:** optional, at most 1 (recommended), or up to the Shortlist cap?
   - **Answer (maintainer):** optional, at most 1.
2. **Needs-foster list on Petfinder sites:** leave it Pawlytics-only (recommended; Petfinder has no such flag)?
   - **Answer (maintainer):** Pawlytics only.
3. **One retention period for all types** (recommended), or a separate one for Foster?
   - **Answer (maintainer):** one retention period for all types.
4. **The Foster question set** in `question-sets.md`: use as drafted (recommended), or adjust?
   - **Answer (maintainer):** use as drafted.
5. **Staff capability:** the same "review applications" capability for both types (recommended), or a separate one for foster coordinators?
