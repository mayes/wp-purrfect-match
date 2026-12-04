# 09: Edit the Adoption questions' wording in settings

**What to build:** Settings → Applications lists each question in the Adoption question set (`includes/class-questions.php`), with its label and help text editable. Options can be relabelled; keys and kinds can't change. Saved wording replaces the defaults through the existing `purrfect_match_questions` filter point, so the built-in form and the submission route keep using one set. A "Reset to default" per question. Adding new questions remains out of scope (spec, Out of Scope). This is spec story 32 ("labels editable in settings"); split out of ticket 04, which shipped the question module with the filter only.

**Blocked by:** 04

**Status:** resolved

- [x] Labels, help text and option labels save through the sanitize callback as plain text, with blanks falling back to the defaults
- [x] The Widget's form and the server's validation both read the saved wording (one set, verified at both seams)
- [x] A site's own question list (grilling Q24) can be entered here without touching code, as wording for the recommended questions (`question-sets.md`). Questions beyond that set remain out of scope (spec, Out of Scope).

## Comments

- **Settings field:** Settings → Applications → "Adoption questions" groups the questions by step, one fieldset per question.
  - Each fieldset has text boxes for the question, help text, and each choice. The defaults show as placeholders.
  - A "Reset this question to its default wording" box clears that question's saved wording on save.
  - The field's description is linked to every fieldset.
- **Saving:** `Purrfect_Match_Settings::sanitize_wording()` keeps overrides only, in question order. Only known questions and choices are kept, as plain text (ADR 0004), capped at 200 characters for questions, 300 for help and 100 for choices. Blank boxes and reset questions are dropped.
- **Reading:** `Purrfect_Match_Questions::for_type()` is now defaults → saved wording → the `purrfect_match_questions` filter, so code can still override.
  - Keys, kinds and choices never change, and stale saved choices (removed in a later version) are ignored.
  - The Widget's form and the server's validation read this one set.
- **Tests:** test-first in `tools/verify-applications.php`.
  - Covers: sanitize, rewording, the Widget config, the server accepting and refusing at the reworded set, field rendering and escaping, and stale choices.
  - Mutation-checked: reset, plain-text cleaning, the choice allow-lists (save and read), value escaping, and rewording itself.
  - The older settings and shared-cache verifiers now load the question set, since saving settings reads it.
