# BD Courier fixtures

| File | Source |
|---|---|
| `courier-check-live.json`, `check-connection.json`, `error-401-bad-key.json`, `my-plan-free.json` | Copied from the hns-backend integration (live answers, values synthetic where noted). |
| `error-phone-not-found.json`, `my-plan-paid.json`, `my-plan-none.json` | Verbatim from BD Courier's API documentation, app.courier.com.bd/api, read 2026-12-19. |

The documentation shows **no** response for a used-up plan; `BdCourierClient::isLimitReached`
(HTTP 429/402, or an error whose message speaks of a limit or quota) is our assumption until a
real exhausted key is observed. "Phone number not found" is the documented answer for a number
with no history and is read as "no record", not as an outage.
