# The Shortlist hands off to the shelter's own Adoption form

_Status: accepted 2026-12-04._

Visitors can collect several **Pets** into a **Shortlist** and apply for them together. "Apply" opens the **Organization**'s existing hosted **Adoption form** (for example an Airtable form) with the Shortlist filled in through the form's own prefill parameters. The plugin never collects, relays, or stores anything about the applicant: the Shortlist lives in the visitor's browser and holds only public **Pet** fields (no **Story**, nothing about the visitor), and applicant details go straight from the browser to the form's host.

## Considered Options

- A form built into the plugin that writes to the form host's API (for example Airtable's), with an access token kept on the server: full control of the form's look and flow, but applicant personal data would pass through every site running the plugin (spam handling, privacy text, logging), the token becomes a stored secret, and field changes in the form host would need matching plugin changes. Deferred, not ruled out; revisit if the hosted form's own limits are the real pain.

## Consequences

- The plugin's privacy promise ("no form or account data") still holds.
- The Shortlist never makes its own Petfinder request: it shows saved snapshots, and prunes adopted Pets only when a **Widget** has loaded the listing anyway.
- The Organization's form must accept prefill parameters for the field that names the Pets; free-text fields work without changes on the form host.
