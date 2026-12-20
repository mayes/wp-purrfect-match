# 01: The "choices" question kind

**What to build:** A question kind for "tick any that apply": a labelled fieldset of checkboxes in the built-in form, server validation against the listed values (required = at least one), stored as a list, and shown joined in staff review, emails, CSV and the privacy export.

**Blocked by:** None (can start immediately).

**Status:** ready-for-human (built on `feature/foster`; waiting for maintainer review. It doesn't depend on the spec's five questions.)

- [x] Only listed values are accepted; an unknown value or none ticked (when required) is an inline error
- [x] The group has a legend, each box a label, and errors are announced
- [x] Review screen, emails, CSV (values joined with "; ") and privacy export show the answer

## Notes from the build

- Emails carry no answers, by design (only the applicant's name and email), so there was nothing to change there.
- The privacy export now shows labels for every kind: Yes/No for a checkbox and the option's label for a select, where it showed `1` and keys before. Staff review and the CSV already did this.
- An answer stored before a question became "choices" shows as a list of one.
- In the browser, the boxes carry `aria-invalid` and the error, not the fieldset, so focus lands on the first box and the error is read with it.
- Option keys should be words, not numbers. Browsers list number-like keys (`'10'`, `'2'`) in number order, PHP in the order written.
