# Coding standards

What reviewers check by judgement in this repo. The checks CI already runs are not repeated here, and neither are the conventions in `CLAUDE.md`, the look in `DESIGN.md` or the decisions in `docs/adr/`.

## Tests

- Assert what the plugin decides: what it stores, sends or prints. Never assert what a stand-in in `tools/wp-stubs.php` does.
- A new test fails without the change it covers. Break the code on purpose once to see it fail.
- Say in the message what should be true, in glossary words: "a returned Pet leaves the Adopted gallery", not "count is 1".
- Every person, pet, rescue, figure and key in a test is invented.

## Words

- Text people read uses the glossary's terms, in plain, short sentences.
- An error says what happened and what to do next. It never shows a key, a response or a raw error.
- A setting's description says what visitors will see.
- Say only what is true. If something was not checked on a real site or with a real key, say so.

## Code

- One place decides each thing. Types ask `Purrfect_Match_Application_Types`, stored Pet fields go through `Purrfect_Match_Pets`, and outcomes belong to `Purrfect_Match_Pet_Outcomes`.
- A failed or partial read from Petfinder or Pawlytics changes nothing. Being missing from a list is never proof that a Pet has gone.
- Nothing about a Pet or an applicant becomes public, and nothing is deleted, unless staff chose it or a setting says so.
- Pages may be cached. New script must still work with the settings printed in an older page.
- Leave public names alone: shortcodes, attributes, CSS classes, option and meta names. Other sites use them.
- A comment says why. If it only repeats the code, delete it.
- A `phpcs:ignore` names what it silences and gives the reason.
