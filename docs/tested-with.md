# Tested with

[Version française](tested-with.fr.md) · [Documentation](README.md) · [Versions](../CHANGELOG.md)

This table is filled in from real installations, one row per combination of hosting, mail server and agent. Tried another combination? [Become a beta tester](beta.md). Each result applies only to the version shown.

✅ works · ⚠️ works with caveats · ❌ does not work

| Hosting | Type | Mail server | Agent | Version | Result | Tested by |
|---|---|---|---|---|---|---|
| O2Switch | Shared, cPanel, zip archive | cPanel | ChatGPT (web and iPhone) | 0.4.0-alpha | ✅ Everything works, alerts included | maintainer, Dec. 2026 |
| O2Switch | Shared, cPanel, zip archive | cPanel | Claude (claude.ai) | 0.4.0-alpha | ✅ Everything works except alerts, which Claude does not handle yet | maintainer, Dec. 2026 |
| OVH | VPS Ubuntu 24.04, Docker | Zimbra | ChatGPT | 0.5.1-alpha | ✅ Everything works, alerts included | maintainer, Dec. 2026 |

## 1.0.0-rc.9 · public ZIP

[Prerelease](https://github.com/charlydsly/estafette-mcp/releases/tag/v1.0.0-rc.9) · revision `975e8c3` · SHA-256 `de669eda78219957d45a2ed39af87aca142d80d46a54ed077799c612280e4caf`.

**Provisional decision — defer stable release.** The public ZIP includes CommonMark 2.11.5. Ship the signature fix below and complete the [field protocol](validation.md).

- **Network upgrade.** An isolated public RC8 installation detected RC9 on GitHub, checked the expected digest, downloaded through the development proxy, installed and rolled back to RC8. The configuration and storage marker remained identical across both steps. Installed source matched the public ZIP.
- **Container.** ZIP mounted read-only on PHP/Apache. Replacing the container with the same volume preserved configuration, signature, permissions and token. OAuth discovery returned HTTP 200 and unauthenticated MCP returned 401 before and after. VPS testing is pending.
- **GreenMail polling.** 101 folders and 1,000 synthetic messages. 49 events before downtime, 951 on restart, then zero. Polling in pages of 17 returned 1,000 distinct test subjects, no losses or duplicates. Peak PHP memory was 14 MiB. This local run does not cover seven days or live webhook delivery.
- **Browser.** Chromium with two isolated sessions on a local PHP server, French at 390 px and English at 320 px. Invalid code rejected, valid code accepted, previous settings session invalidated and new signature saved. Repeat with `python3 tests/Browser/live.py` from the repository root.

### Tag HTTP incident

The [first attempt](https://github.com/charlydsly/estafette-mcp/actions/runs/52088751258/attempts/1) accepted login and returned a cookie. The settings test then saw an empty body and the MCP test saw cURL status zero, with no HTTP response. The [rerun](https://github.com/charlydsly/estafette-mcp/actions/runs/52088751258/attempts/2) passed on the same commit. The tests shared a server on port 8766, cast cURL failures to empty strings and recorded neither transport errors nor server state in CI.

Stopping the server immediately after login reproduces both failures exactly. This explains a possible cascade. The original trigger remains unknown. All 40 runs of the original shared server setup without fault injection passed on PHP 8.2.36 and 8.3.37. The GitHub runners used 8.2.37 and 8.3.38.

With separate servers, ports and files per scenario, the same interruption reports cURL 7 and signal 15 for settings, then MCP passes. No automatic retries. All 24 shuffled runs on PHP 8.2 and 8.3 and four simultaneous suites on PHP 8.4 passed. On recurrence, check method, path, duration, cURL code and process state before rerunning.

### Signature and sender identity

On the public ZIP, two simultaneous forms changed the signature while another process held the lock. An unavailable lock returned HTTP 400 but left the new signature with the old name. The local fix waits for the lock. Write failure tests check HTML and plain text restoration on creation, replacement and removal. This rollback does not cover abrupt process termination between file writes.

**Local follow-up outside the public ZIP** — revisions `98c3cd5` and `c718597`. 232 tests and 1,605 assertions on PHP 8.4 with GreenMail, 191 unit tests on PHP 8.2 and 8.3, six channel tests and Chromium checks across nine widths in both languages with and without JavaScript. The recovery flow also passed on the patched version. Verify the next archive and its GitHub checks before release.

## 1.0.0-rc.9 · local candidate

Revision `9e4c286` · local ZIP · SHA-256 `f2bd6aae22fbd3bebef80f29c5d28b212b699c679e197574e030132c74b40ad9`.

- **Code and interface.** 230 tests on PHP 8.4 with GreenMail, including 41 integration tests. 189 unit tests on PHP 8.2 and 8.3. Six Node tests for the Claude Code channel. Chromium in English and French at nine widths with and without JavaScript. 104 WebKitGTK layout checks.
- **Installation and recovery.** Archive checks and round trips from 0.7.0-alpha, 0.9.0-alpha, RC6, RC7, RC7.1 and the public RC8 ZIP. Legacy web approvals tested separately from RC7. The RC9 ZIP mounted in the local PHP/Apache Docker runtime retained settings, signature, permissions and token after container replacement.
- **Polling.** 40 messages followed by 60 during downtime. Recovery yielded 100 unique events in total and no duplicates on the next pass.
- **Dependencies.** Following these local tests, Composer audit on GitHub Actions reported `PKSA-pfdn-kcbw-n4m7`. The prerelease updates `league/commonmark` from 2.10.11 to 2.11.5. Verify the public download against the checksum attached to the prerelease.
- **Pending.** Shared hosting, OVH VPS, real mailbox, ChatGPT, Claude, network update, seven days of monitoring and independent review remain in the [field protocol](validation.md).

Two GreenMail runs per version, reversing ZIP order. Both versions peaked at 14 MiB with identical command counts. Timings in milliseconds are indicative.

| Operation | Commands | RC8 (ms) | RC9 (ms) |
|---|---:|---:|---:|
| 101 folders without counts | 3 | 91.4 / 89.6 | 97.9 / 90.0 |
| 101 folders with counts | 104 | 4623.5 / 4635.2 | 4568.1 / 4714.0 |
| List 20 messages | 5 | 195.3 / 185.2 | 191.9 / 184.7 |
| Search 20 messages | 6 | 232.8 / 226.6 | 232.6 / 248.6 |
| 100-message thread | 9 | 358.1 / 395.3 | 406.2 / 378.9 |
| Thread excerpts | 13 | 553.4 / 547.6 | 569.5 / 593.9 |

## 1.0.0-rc.8

**Prerelease.** For each run, replace “Pending” with date, revision or SHA-256, client and version, outcome and limitations. Add a row per device if results differ. Keep private addresses out of reports.

| Installation | ChatGPT | Claude | Claude routine | Seven-day observation |
|---|---|---|---|---|
| Shared hosting · ZIP | Pending | Pending | Pending | Pending |
| VPS · Docker | Pending | Pending | Pending | Pending |

[Procedure and criteria](validation.md). Local GreenMail tests do not count as evidence for this table.

### Local checks of the public ZIP

Revision `4da46de` · SHA-256 `42825026a8ea651b35930f3c7ce4ed350782ab522c5d1a30c1209e976331ea20`.

- **Integration** — 40 tests and 292 assertions passed with PHP 8.4 and GreenMail using classes extracted from the ZIP and PHPUnit from the checkout.
- **Network upgrade** — 0.7.0-alpha detected RC8 on GitHub, downloaded and installed the ZIP, then restored 0.7.0-alpha. The test harness supplied the HTTPS proxy to PHP streams. Direct hosting network access still needs testing.
- **Local Docker** — PHP 8.3 and Apache with the public ZIP contents. Replacing the container with the same volume preserved configuration, signature, test token and restrictions. OAuth discovery returned 200 and unauthenticated MCP returned 401 both times. This test used ZIP dependencies because the Composer download inside Docker failed on the Cloud TLS certificate chain.
- **IMAP monitoring** — Isolated GreenMail received 40 messages, then 60 during a pause. After restart, polling in batches of 17 returned 100 distinct events, none missing and no new events on the next watcher run. This short run does not cover external webhooks or seven days of reliability.
- **Performance** — With 101 folders and no LIST-STATUS, counts took 104 commands and 4.69 s. Names alone took 3 commands and 97 ms. Use `list_folders` with `include_counts=false` for discovery. A 100-message thread took 9 commands and 407 ms for summaries. These are single local observations to repeat on real hosts.

## 1.0.0-rc.7.1

Local PHP 8.4 with GreenMail, PHP 8.2 and 8.3 unit tests, Chromium in both languages at nine widths with and without JavaScript, WebKitGTK and the local channel. Live desktop and mobile ChatGPT and Claude tests remain open.

## 1.0.0-rc.7

Local test data. PHP 8.4 with GreenMail, 220 tests. PHP 8.2 and 8.3, 182 unit tests each. Chromium in both languages with and without JavaScript at nine widths. WebKitGTK 2.52.6 on Linux, 112 layout checks in English and French at 320, 390, 768 and 1280 px. Safari and physical phones remain open. [Review and limits](review.md).

At commit `03d3ba7`, the local ZIP passed installation checks and upgrade/rollback tests from the public 0.7.0-alpha, 0.9.0-alpha, RC5 and RC6. In an existing Apache container with RC7 ZIP contents mounted read-only, OAuth discovery returned HTTP 200 and unauthenticated MCP access returned HTTP 401. A full Docker build still needs CI verification. Dependencies are unchanged since the [last automated audit](https://github.com/charlydsly/estafette-mcp/actions/runs/50001360661).

One local GreenMail run on a compact 100-message thread took one MCP call, 21 IMAP commands after login, 98,715 bytes and about 933 ms. PHPUnit reported 30 MB of memory for the full PHP 8.4 suite. These figures cannot predict latency or memory needs on your host.

## 1.0.0-rc.6

PHP pages with sample data in English and French. Chromium with and without JavaScript, 200% text at 320, 768 and 1280 px. Firefox ESR layout checks with JavaScript at 320, 390, 768, 844 and 1280 px. Across 19 states at 390 and 1280 px per language, axe-core 4.10.3 reported no violations of enabled rules. Automated checks cannot establish compliance. [Pending field sessions](ux-plan.md#rc6-sessions).

## 1.0.0-rc.5

Unit tests on PHP 8.2 and 8.3, full PHP 8.4 suite with disposable GreenMail including an HTTP test of the IMAP probe. Signature test with a simulated transport. Chromium checks both languages at nine widths. Real mail rendering and assistant receipt remain to be verified.

## 1.0.0-rc.4

Local unit tests on PHP 8.2 and 8.3, PHP 8.4 with disposable GreenMail and Chromium. Checks cover empty lists, Bcc, inert links, expiry and navigation at nine widths. Physical phone tests are pending.

## 1.0.0-rc.3

Local tests on PHP 8.2 and 8.3 (unit), PHP 8.4 (with disposable GreenMail) and Chromium (nine widths, both languages, with and without JavaScript). The browser simulates intermediate responses. A live assistant connection remains to be verified.

## 1.0.0-rc.2

Local PHP 8.4 with disposable GreenMail and Chromium 156. The [browser checks](ui.md) use synthetic data. Real devices, screen readers and field validation are still pending.

## 1.0.0-rc.1 · validation in progress

Local checks passed on PHP 8.4 with GreenMail, a fresh ZIP and an upgrade and restore from 0.9.0-alpha. The ZIP also ran in an isolated Apache test container. OAuth discovery responded and MCP rejected an unauthenticated request. Hosted checks remain open.

| Hosting | Planned test mailbox | ChatGPT | Claude | Unassisted setup | Seven-day live run |
|---|---|---|---|---|---|
| Shared ZIP | cPanel | Pending | Pending | To time | Pending |
| Docker VPS | Zimbra | Pending | Pending | To time | Pending |

Gmail, Outlook and Apple Mail rendering and independent review remain open. [Procedure and criteria](validation.md)

## Not tested yet

We are looking first for:

- **Shared hosts**: OVH, Infomaniak, Hostinger, PlanetHoster, LWS, Ionos, and any Plesk panel.
- **Mail servers**: Postfix and Dovecot, Mailcow, Mail-in-a-Box, Stalwart.
- **Agents**: Le Chat, Grok, Claude Desktop, Claude Code, and any other MCP client with OAuth.
- **Alerts in Claude** (0.7.0-alpha): through a Claude Code routine or channel ([claude.md](claude.md)).

Out of scope: Gmail and Microsoft 365, which have their official connectors.
