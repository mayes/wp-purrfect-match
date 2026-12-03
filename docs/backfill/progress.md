# Backfill progress

Workflow: mattpocock/skills (cloned read-only at `fe3b143` into the session scratchpad; not vendored). Branch: `chore/backfill`. Stop after step: 10.

| Step | Status | Notes |
| --- | --- | --- |
| 0 Baseline | done | `docs/backfill/baseline.md`: build, syntax lint, 4 verifiers pass; no CI, no style lint, pwsh absent |
| 1 setup-matt-pocock-skills | done | `docs/agents/*`, `CLAUDE.md` Agent skills block; new dev paths export-ignored (ZIP still 20 files) |
| 2 Survey | in progress | |
| 3 grill-with-docs | todo | |
| 4 writing-for-agents | todo | |
| 5 improve-codebase-architecture + inventory | todo | |
| 6 to-spec | todo | |
| 7 to-tickets | todo | |
| 8 implement (≤5 tickets) | todo | |
| 9 Verify | todo | |
| 10 retro + draft PR | todo | |

## Parked

(none yet)

## Assumptions

- A1 Skills unavailable locally; fetched mattpocock/skills read-only and followed each SKILL.md as written (user approved "Recommend").
- A2 Issue tracker: local markdown, using the skill's own convention `.scratch/<feature>/` (not `docs/backfill/tickets/` as first suggested), so `to-tickets`/`implement` read it unmodified.
- A3 Docs location: `docs/` (ADRs in `docs/adr/`, `GLOSSARY.md` at repo root per the skill's single-context layout).
- A5 Setup skill says to ask which agent file to create when neither exists; chose `CLAUDE.md` (Claude Code is the agent here; trivially reversible).
- A6 Setup Section B ran because the `triage` skill exists in the cloned skill set; default labels kept, recorded as `Status:` lines (no GitHub labels created, since the tracker is local).
- A4 "Build, lint, tests" for this repo = `bin/build.sh`, `php -l`/`node --check`/`bash -n`, and the four `tools/verify-*` scripts (there is no package manifest).
