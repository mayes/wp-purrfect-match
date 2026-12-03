# No build step: hand-written ES5 JavaScript and CSS, no dependencies

_Status: backfilled (recorded 2026-12-03 from code and history; since 1.0)._

The plugin ships the files it is edited from: plain PHP, ES5 JavaScript without a framework or transpiler, and hand-written CSS under the `.pm-` namespace. It has no package manifest or bundler, so anyone can edit it directly on a WordPress site and it runs in any browser WordPress supports. The JS verifier enforces the ES5 rule (no `let`/`const`, arrow functions, classes, or optional chaining).

## Consequences

- Development tooling (verifiers, linters) must not become a runtime dependency; it lives in `tools/` and is excluded from the release ZIP.
