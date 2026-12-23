# OOH Alerting

[![CI](https://github.com/Nextera-Matt/ooh-alerting/actions/workflows/ci.yml/badge.svg)](https://github.com/Nextera-Matt/ooh-alerting/actions/workflows/ci.yml)

Decides which support tickets should wake an on-call engineer. It checks the time, sorts each ticket into a tier, avoids paging twice for the same ticket, and records every decision with a reason.

I built the original at THG Ingenuity because critical tickets that arrived outside business hours were being missed. This is a from-scratch recreation for my portfolio. Client ids, tickets and keywords are made up, and **the notifier is a mock: nothing here contacts a real paging service.**

## Quick start

You need PHP 8.3 or later with the `mbstring` and `pdo_sqlite` extensions, and Composer.

```bash
git clone https://github.com/Nextera-Matt/ooh-alerting.git
cd ooh-alerting
composer install
composer demo
```

The demo runs sample tickets through three polls at fixed dates, so it prints the same thing every time. It writes only to `var/`, which is gitignored and reset on each run.

## Example output

```text
Wednesday afternoon, in hours (Wed 14 Jan 2026 14:00 GMT)
  tk-1002  not_escalated         -         within business hours

Saturday night, first poll (Sat 17 Jan 2026 02:00 GMT)
  tk-1001  paged                 vip       VIP client
  tk-1002  paged                 keyword   keyword "unreachable"
  tk-1003  not_escalated         -         keyword "down" skipped by "test ticket"
  tk-1004  not_escalated         -         no matching tier
  tk-1005  paged                 priority  priority client
warning: page failed for tk-1006: simulated provider error
  tk-1006  page_failed           keyword   simulated provider error
  tk-9001  paged                 watched   watched ticket
warning: malformed ticket tk-1007: client_id is missing or invalid
  tk-1007  invalid_ticket        -         client_id is missing or invalid

Saturday night, five minutes later (Sat 17 Jan 2026 02:05 GMT)
  tk-1001  suppressed_duplicate  vip       already paged or being paged
  tk-1002  suppressed_duplicate  keyword   already paged or being paged
  tk-1003  not_escalated         -         keyword "down" skipped by "test ticket"
  tk-1004  not_escalated         -         no matching tier
  tk-1005  suppressed_duplicate  priority  already paged or being paged
  tk-1006  paged                 keyword   keyword "outage"
  tk-9001  suppressed_duplicate  watched   already paged or being paged
warning: malformed ticket tk-1007: client_id is missing or invalid
  tk-1007  invalid_ticket        -         client_id is missing or invalid

Mock pages sent: tk-1001, tk-1002, tk-1005, tk-9001, tk-1006
Audit log: var/demo-audit.jsonl
```

`tk-1006` fails on the first poll and is retried on the next. `tk-1004` contains "Download", which does not match the keyword "down". The warnings go to stderr.

Each decision is also a line in the audit log, `var/demo-audit.jsonl`:

```json
{"at":"2026-01-17T02:00:00+00:00","ticket_id":"tk-1006","outcome":"page_failed","tier":"keyword","reason":"simulated provider error"}
```

## How it works

```mermaid
flowchart TD
    T[Ticket] --> V{Valid?}
    V -- no --> I[invalid_ticket]
    V -- yes --> H{Out of hours?}
    H -- no --> N[not_escalated]
    H -- yes --> C{Matches a tier?}
    C -- no --> N
    C -- yes --> D{Claimed for paging?}
    D -- no --> S[suppressed_duplicate]
    D -- yes --> P{Page accepted?}
    P -- yes --> OK[paged: start dedup window]
    P -- no --> F[page_failed: release claim]
    I & N & S & OK & F --> A[(Audit log)]
```

[`Escalator`](src/Escalator.php) runs these steps. `Notifier`, `DedupStore` and `AuditLog` are interfaces, so each can be replaced without touching it.

## Configuration

All settings are in [`config.php`](config.php): client and ticket lists, keywords, skip patterns, bank holidays, timezone, business hours, dedup window and claim lease.

The bank holidays listed are for England and Wales in 2026 and 2027. The list needs extending each year. A missing date is treated as a normal working day, so nobody would be paged during business hours on that day.

## Design decisions

**When in doubt, page.** A needless page costs someone some sleep. A missed one can leave a client down until morning. Most of the choices below follow from that.

**Tiers.** A ticket takes the first tier it matches:

| Order | Tier | Matches |
| --- | --- | --- |
| 1 | `vip` | Any ticket from a VIP client |
| 2 | `priority` | Any ticket from a priority client |
| 3 | `watched` | A specific ticket someone chose to watch |
| 4 | `keyword` | An emergency keyword in the subject |

The first three are deliberate choices about a client or ticket. The keyword tier is a guess from the subject line, so it comes last.

**Skip patterns apply only to the keyword tier.** "Test ticket" in a subject can cancel a guess, but it cannot silence a VIP client or a watched ticket.

**Keywords match whole words, ignoring case.** "down" matches "Server DOWN" but not "Download", "downgrade" or "Markdown". Other forms of a word need their own entry, such as "outage" and "outages". Negation is not understood: "no outage" still pages. Guessing at negation risks silencing a real emergency.

**Timezone.** Business hours are weekdays from 09:00 up to, but not including, 18:00, `Europe/London` time. The timezone is always explicit and the server's default is never used, so clock changes are handled. Weekends and bank holidays are out of hours all day.

**Dedup window.** A ticket pages at most once every 30 minutes by default. If it is still in the feed after that, it pages again.

**Claim, send, confirm.** Before paging, a poller claims the ticket with a single SQLite statement, so two pollers cannot both win. A successful page confirms the claim and starts the dedup window. A failed page releases it.

A poller can also crash between claiming and confirming. The claim then lapses after a two-minute lease and the ticket is tried again. If the crash came just after the page was sent, that means a second page. The alternative, treating a claim as a sent page, could lose the page for the whole window. The lease must be longer than the notifier's timeout, or a slow page could be sent twice.

**Failure policy.** One bad ticket or failed service does not stop the batch, and every failure is reported through a warning callback (stderr in the demo).

| Failure | What happens |
| --- | --- |
| Page fails | Recorded as `page_failed`, retried on the next poll |
| Audit log cannot be written | Paging and dedup carry on |
| Dedup store fails during a poll | The ticket is paged anyway, so repeats are possible until it recovers |
| Ticket has no id or client id | Recorded as `invalid_ticket`, not paged |

A missing subject is not an error, because a VIP client's ticket should page with or without one.

## Limitations

- There is no real notifier or ticket feed. The original paged through VictorOps, now called Splunk On-Call. To use a real provider, implement [`Notifier`](src/Notifier.php) with a timeout shorter than the claim lease.
- A failed page is retried on the next poll, with no backoff, retry limit or second provider.
- The SQLite store is for pollers on one host, not a network drive. Old rows are not cleaned up.
- The audit log is append-only by convention. It is not tamper-proof and does not rotate.

## Tests

```bash
composer check
```

This runs PHPStan at its highest level, then PHPUnit. The tests cover both sides of the 09:00 and 18:00 boundaries in GMT and BST, the days the clocks change, and each failure in the table above. One test starts six PHP processes that race for the same 200 tickets in one SQLite file, and checks that each ticket is claimed exactly once.

## Licence

[MIT](LICENSE). Made by [Matt Hodges](https://matthodges.uk).
