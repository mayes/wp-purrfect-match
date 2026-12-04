# 09: Edit the Adoption questions' wording in settings

**What to build:** Settings → Applications lists each question in the Adoption question set (`includes/class-questions.php`), with its label and help text editable. Options can be relabelled; keys and kinds can't change. Saved wording replaces the defaults through the existing `purrfect_match_questions` filter point, so the built-in form and the submission route keep using one set. A "Reset to default" per question. Adding new questions remains out of scope (spec, Out of Scope). This is spec story 32 ("labels editable in settings"); split out of ticket 04, which shipped the question module with the filter only.

**Blocked by:** 04

**Status:** ready-for-agent

- [ ] Labels, help text and option labels save through the sanitize callback as plain text, with blanks falling back to the defaults
- [ ] The Widget's form and the server's validation both read the saved wording (one set, verified at both seams)
- [ ] A site's own question list (grilling Q24) can be entered here without touching code
