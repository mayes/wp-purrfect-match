# Spec: backfill round 2 — close the remaining feedback-loop gaps and tune the workflow

**Status:** ready-for-agent

## Problem Statement

Round 1 put lint, six verifiers, the build and a ZIP check into CI, but the retro (`docs/backfill/retro.md`) left gaps. The design and markup contracts that guarded past UI regressions run only in a Windows PowerShell gate, so CI and Linux sessions never run them. The coding standard CONTRIBUTING claims (WordPress Coding Standards) is unenforced. Each PHP verifier carries its own WordPress stand-ins, which have already drifted, and reviews twice caught assertions that tested a stand-in instead of the plugin. `.distignore` must be kept in step with `.gitattributes` by hand. And the workflow itself spent two reviewers on every ticket, including test-only ones.

## Solution

Port the design and contract gate to a cross-platform verifier and run it in CI. Add WordPress Coding Standards lint in CI from a baseline. Give the PHP verifiers one shared set of WordPress stand-ins. Check `.distignore` against `.gitattributes` automatically. Write down the judgement rules reviewers apply in a `CODING_STANDARDS.md`, and record the workflow adjustments as local changes to the vendored skills.

## User Stories

1. As a maintainer, I want the widget's design and markup contracts checked on every pull request, so that UI regressions (lost crossfade, broken focus, theme bleed) are caught before release.
2. As an agent in a Linux session, I want to run the design and contract checks with the tools installed here, so that I don't need PowerShell.
3. As a Windows contributor, I want the existing PowerShell gate to keep working, so that my local routine doesn't break.
4. As a maintainer, I want the code style CONTRIBUTING promises enforced, so that reviewers stop flagging style by eye.
5. As a maintainer, I want existing style violations baselined, not mass-reformatted, so that the lint lands without a huge diff.
6. As a maintainer, I want lint tooling kept out of the release ZIP and out of runtime, so that ADR 0005 holds.
7. As an agent writing a verifier, I want one shared set of WordPress stand-ins, so that stand-ins can't drift between verifiers.
8. As a reviewer, I want a written rule that verifiers assert what the plugin decides, never what a stand-in does, so that tautological tests are rejected consistently.
9. As a maintainer, I want CI to fail when `.distignore` and `.gitattributes` disagree about what ships, so that `wp dist-archive` and `bin/build.sh` produce the same plugin.
10. As a maintainer, I want the workflow's review step sized to the ticket, so that test-only tickets don't cost two reviewers each.
11. As an agent, I want local changes to vendored skills recorded beside them, so that an upstream update can re-apply them.

## Implementation Decisions

- **Seams:** the design/contract verifier reads the shipped source files and the preview page's rendered HTML, as the PowerShell gate does; the style lint runs over shipped PHP; the shared stand-ins are a test-support file only verifiers include; the `.distignore` check compares two committed files.
- The design/contract port is a Node script, keeping the gate's assertions one-for-one (same patterns, same labels) so the two stay comparable; it renders preview fixtures with the installed PHP.
- Style lint uses PHPCS with the WordPress Coding Standards, installed as dev-only tooling (Composer, export-ignored), with a baseline of existing violations; CI fails only on new ones.
- The shared stand-ins file holds the WordPress functions the PHP verifiers stub; each verifier keeps only scenario-specific state.
- `CODING_STANDARDS.md` holds judgement rules for reviewers; mechanical rules become checks.
- Workflow adjustments are edits to the vendored `implement` and `code-review` skills, each logged in `.claude/skills/README.md`.

## Testing Decisions

- Each new or ported check is mutation-tested: breaking the guarded property turns it red.
- The Node port must pass on the current tree, and fail on the same doctored inputs the PowerShell gate would.
- Prior art: the round-1 verifiers in `tools/` and the PowerShell gate itself.

## Out of Scope

- Pawlytics support (separate spec once the user confirms the design).
- Story length consistency (round-1 ticket 06, needs a product decision).
- Environment changes (installing PowerShell via a setup script) — needs the user's approval prompt.
- The deepening refactors from round 1's inventory.

## Further Notes

Source: `docs/backfill/retro.md` items 2, 3, 4, 6, 7. Round-1 ticket 07 (style lint) moves here as ticket 02.
