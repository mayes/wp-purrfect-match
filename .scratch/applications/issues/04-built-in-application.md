# 04: Apply through the built-in form, end to end

**What to build:** in Built-in mode, Apply swaps the grid for a four-step application (Pets, About you, Home, Review) inside the Widget, reachable at `#apply`. Submitting validates against the Adoption question set, runs the spam checks (honeypot, minimum fill time, nonce, per-IP limit), stores a private **Application** (type Adoption, status New, the Pets as submitted, the answers), clears the Shortlist, and shows a confirmation. A failure stores nothing and shows a friendly error.

**Blocked by:** 02

**Status:** ready-for-agent

- [ ] Question set defined in one module per Application type, with default Adoption questions
- [ ] REST submission verified at its callbacks: validation, spam checks, stored record shape, failure paths
- [ ] Nothing about applicants reaches logs, the Shared cache, or the Widget config
