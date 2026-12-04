# Backfill progress

Workflow: mattpocock/skills (cloned read-only at `fe3b143` into the session scratchpad; not vendored). Branch: `chore/backfill`. Stop after step: 10.

| Step | Status | Notes |
| --- | --- | --- |
| 0 Baseline | done | `docs/backfill/baseline.md`: build, syntax lint, 4 verifiers pass; no CI, no style lint, pwsh absent |
| 1 setup-matt-pocock-skills | done | `docs/agents/*`, `CLAUDE.md` Agent skills block; new dev paths export-ignored (ZIP still 20 files) |
| 2 Survey | done | `docs/backfill/survey.md`: no CI, no style lint, no pre-commit; REST cache, uninstall, explorer untested |
| 3 grill-with-docs | done | `GLOSSARY.md` (19 terms); ADRs 0001–0005 marked backfilled. No CONTEXT.md existed to fold in |
| 4 writing-for-agents | done | `CLAUDE.md`: check commands, shipped layout, unwritten conventions, pointers to GLOSSARY/ADRs/CONTRIBUTING (48 lines) |
| 5 improve-codebase-architecture + inventory | done | `docs/backfill/inventory.md` (2 low security, 12 ranked items, 5 architecture candidates); HTML report in session scratchpad |
| 6 to-spec | done | `.scratch/backfill/spec.md` (22 user stories; feedback loops before refactors) |
| 7 to-tickets | done | `.scratch/backfill/issues/01–07`: 01→02, {01,03,04}→05, 05→07; 06 needs-info |
| 8 implement (≤5 tickets) | done | 01 `5a32df3`, 02 `525be7d` (TDD red→green), 03 `22cc197`, 04 `0d376e8`, 05 `19a5059`. Open: 06 (needs-info), 07 |
| 9 Verify | done | `docs/backfill/verify.md`: build, lint, 7 verifier commands pass; 3 new loops + CI vs baseline |
| 10 retro + draft PR | done | `docs/backfill/retro.md` (7 findings); draft PR #22 (not merged) |

## Round 2 (AI Hero skills vendored; retro improvements)

| Step | Status | Notes |
| --- | --- | --- |
| Vendor skills | done | `.claude/skills/` (27 skills, mattpocock/skills 1.3.2 @ fe3b143), commit `a4b69a0` |
| to-spec | done | `.scratch/backfill-2/spec.md` (retro items 2, 3, 4, 6, 7) |
| to-tickets | done | `.scratch/backfill-2/issues/01–05`; 04 blocked by 01; round-1 07 moved to 02 |
| implement | parked | paused for the adoption-basket exploration (user request); tickets 01–05 open, order 01, 04, 02, 03, 05 |

## Parked

- Inventory #3 (Story cut to 600 characters only on the Shared cache path): needs a product decision (cap everywhere vs. store full Stories); question for the user.

## Assumptions

- A13 Tickets 01, 03, 04 add tests for behaviour that already exists, so they have no red-first step; each was instead mutation-checked (reverting the guarded behaviour turns the new verifier red). Ticket 02 changed behaviour and was done red→green.
- A14 Code review ran before each commit (user rule), not after as the implement skill orders it; findings were fixed, then committed. Fix-ups made after a review were not re-reviewed.
- A15 Ticket 02's changelog line was deferred to the next release: CONTRIBUTING's lockstep Versioning rule outranks the ticket's "(unreleased)" heading.
- A16 Ticket 03 keeps an approved pattern list (cross-checked with export-ignore) rather than deriving the shipped set from export-ignore alone, so a forgotten rule can't ship a dev file.

- A11 to-spec asks to confirm test seams and to-tickets asks the user to approve the breakdown: both answered from the code (highest existing seams: REST callbacks, settings sanitize callback, built ZIP, CI) and recorded here instead of stopping.
- A12 Spec out-of-scope items the spec says are tracked (style lint, Story length) were ticketed as 06 (needs-info) and 07 so they stay visible in the tracker.

- A9 improve-codebase-architecture asks which candidate to explore: picked its top recommendation (Shared cache module). The run's rule puts feedback loops first, so the spec covers tests/guardrails and leaves the deepening refactors as later tickets instead of grilling an interface now.
- A10 Security scan was pattern-based (current tree and full history) plus manual review of the REST permission path; no external scanner was run.

- A7 Grilling answered from code (no question was hard to reverse): canonical **Pet** over cat/animal (UI says pets; plugin supports all animal types), **Story** over bio/description (UI wording), **Organization** over shelter/rescue (settings wording), **Refresher** names the page-editor role that writes the Shared cache.
- A8 ADRs written only for decisions meeting the skill's three-part bar; the release-ZIP-via-git-archive choice was left out as easy to reverse.

- A1 Skills unavailable locally; fetched mattpocock/skills read-only and followed each SKILL.md as written (user approved "Recommend").
- A2 Issue tracker: local markdown, using the skill's own convention `.scratch/<feature>/` (not `docs/backfill/tickets/` as first suggested), so `to-tickets`/`implement` read it unmodified.
- A3 Docs location: `docs/` (ADRs in `docs/adr/`, `GLOSSARY.md` at repo root per the skill's single-context layout).
- A5 Setup skill says to ask which agent file to create when neither exists; chose `CLAUDE.md` (Claude Code is the agent here; trivially reversible).
- A6 Setup Section B ran because the `triage` skill exists in the cloned skill set; default labels kept, recorded as `Status:` lines (no GitHub labels created, since the tracker is local).
- A4 "Build, lint, tests" for this repo = `bin/build.sh`, `php -l`/`node --check`/`bash -n`, and the four `tools/verify-*` scripts (there is no package manifest).
