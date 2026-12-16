# 01: Choose Pawlytics, store the key, test the connection

**What to build:** Settings → Listing gains a **Listing source** choice (Petfinder by default, Pawlytics) and a Pawlytics API key field. The key is entered in a password field that never prints it back (it shows the last four characters); a `PURRFECT_MATCH_PAWLYTICS_KEY` constant in wp-config overrides it. A "Test connection" button calls only `GET /rest/organization` and reports the organization's name, or a friendly reason (key rejected, rate limited, unreachable). Saving the source changes nothing visible until ticket 03.

**Blocked by:** None (can start immediately).

**Status:** ready-for-agent

- [ ] Default source is Petfinder and the Widget's HTML and config are byte-identical to the previous release
- [ ] The key never appears in the page HTML, the Widget config, the REST cache, errors or logs; uninstall deletes it
- [ ] Test connection verified at its callback with HTTP stood in: success, 401/403, 429, network failure
