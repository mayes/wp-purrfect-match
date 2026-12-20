# 01: Choose Pawlytics, store the key, test the connection

**What to build:** Settings → Listing gains a **Listing source** choice (Petfinder by default, Pawlytics) and a Pawlytics API key field. The key is entered in a password field that never prints it back (it shows the last four characters); a `PURRFECT_MATCH_PAWLYTICS_KEY` constant in wp-config overrides it. A "Test connection" button calls only `GET /rest/organization` and reports the organization's name, or a friendly reason (key rejected, rate limited, unreachable). Saving the source changes nothing visible until ticket 03.

**Blocked by:** None (can start immediately).

**Status:** resolved

- [x] Default source is Petfinder and the Widget's HTML and config are byte-identical to the previous release
- [x] The key never appears in the page HTML, the Widget config, the REST cache, errors or logs; uninstall deletes it
- [x] Test connection verified at its callback with HTTP stood in: success, 401/403, 429, network failure

## Comments

- **Setting:** Settings → Listing gains "Listing source" (Petfinder by default, Pawlytics) and "Pawlytics API key". Managed in WordPress isn't offered until roadmap step 6. Choosing Pawlytics changes nothing visible until ticket 03.
- **The key:** a password box that never shows the saved key (the placeholder shows its last four characters, and only for keys of eight or more).
  - A blank box keeps the saved key; "Remove the saved key" clears it; a newly typed key replaces it.
  - A key is saved exactly as typed (trimmed): any printable ASCII up to 200 characters. A bad paste (spaces, non-ASCII, too long) is refused with a notice and the saved key stays, rather than being altered into a key that would just be rejected.
  - A `PURRFECT_MATCH_PAWLYTICS_KEY` constant in wp-config.php overrides it; the field then shows a note and no input.
  - It lives in the settings option row, which uninstall already deletes; uninstall also now sweeps the `pm_pawlytics_*` transients.
- **Test connection:** a link with a nonce (`admin-post.php?action=pm_pawlytics_test`), for users who can manage options. It makes one `GET /organization`, with a 10 s timeout and no redirects, and keeps the answer for that user's next settings page view.
  - Results: connected (names the organization), key rejected (401), API access off (403), busy (429, with Retry-After), unreachable, or an unexpected answer.
  - Every message is a fixed sentence: never the key, the response body or the transport error (which can contain the key).
  - The organization's name is found at the top level or inside an `organization` object; the live response shape is confirmed with a key.
- **Parity, checked for real:** the Widget's HTML and config were rendered from the previous commit and from this one with the same settings (default, Built-in and Link modes) and compared: byte-identical. The verifier also asserts the Widget doesn't change when a source and key are set.
- **Verifier added here, not in 02:** `tools/verify-pawlytics.php` is in `checks.yml`, CLAUDE.md, CONTRIBUTING and `tools/README.md`; ticket 02 extends it.
- **Tests:** test-first. Mutation-checked: redirects off, the Bearer header, the endpoint, capability and nonce, each failure code, Retry-After, no-key, name cleaning, the last-four display, never printing the key, once-only results, the constant override, Remove, keep-when-blank, key validation and the allowed sources.
- **Not done:** a settings-page screenshot, and the live response shape. Both need a real WordPress and a key.
