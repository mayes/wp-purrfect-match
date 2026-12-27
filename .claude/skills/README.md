# Vendored skills: AI Hero (mattpocock/skills)

Editable copies of the [mattpocock/skills](https://github.com/mattpocock/skills) plugin (`mattpocock-skills` 1.3.2, commit `fe3b143`, 2026-11-30; MIT, see `LICENSE`). They are committed instead of installed as the auto-updating plugin, so every session (including offline cloud sessions) gets the same reviewed version, and so they can be adapted to this repo. Don't also install the plugin: every skill would load twice.

Copied: the 27 skills the plugin lists in `.claude-plugin/plugin.json`, minus each `agents/openai.yaml` (Codex-only). Repo-specific configuration the skills read lives in `docs/agents/`, not here.

## Updating

```bash
git clone --depth 1 https://github.com/mattpocock/skills /tmp/mpskills
# Re-copy each skill listed in /tmp/mpskills/.claude-plugin/plugin.json into
# .claude/skills/<name>/ (excluding agents/), then re-apply "Local changes"
# below and update the version and commit above.
```

Review the upstream diff before committing: these files steer every agent session in this repo.

## Local changes

Record each edit to a vendored skill here (skill, what changed, why), so an update can re-apply it.

- `implement`: reviews before committing, not after, so a commit is already reviewed.
- `code-review`: can review uncommitted work (needed by the change above), and uses one sub-agent for both axes when only tests or docs changed, where two cost more than they find.

## Name clash

`code-review` shares its name with Claude Code's built-in `/code-review`. In this repo the vendored two-axis version (Standards + Spec, via sub-agents) is the one the workflow uses.
