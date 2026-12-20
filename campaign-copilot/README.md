# Campaign Copilot

A brand admin types what they want ("Invite everyone who attended last week's webinar but hasn't left a review"). An AI agent finds the people, **drafts** a campaign, and shows it. **Nothing is sent until the admin presses Approve.** "Sending" writes rows to a `message_logs` table (no real email).

Laravel 11/12 · SQLite · database queue · any OpenAI-compatible model API.

## Run it

Needs PHP 8.2+ and Composer. This repo holds the app code only; `setup` downloads Laravel's standard skeleton around it, creates `.env`, migrates and seeds.

```powershell
./setup.ps1          # Windows   (macOS/Linux/Git Bash: bash setup.sh)
```

Edit `.env` and set `LLM_API_KEY` (free Gemini key from aistudio.google.com works; for another provider change `LLM_BASE_URL` and `LLM_MODEL`). **Never commit `.env`** (it is git-ignored).

Then two terminals:

```powershell
php artisan serve        # http://127.0.0.1:8000
php artisan queue:work   # sends approved campaigns
```

Log in with `admin1@acme.test` or `admin1@bloom.test` (also `admin2@...`), password `password`.

Tests (no AI model is called): `php artisan test`

Try: the four requests from the assignment. #4 ("Send it to the usual people") should make the agent ask who you mean.

## Design decisions

- **Tools only.** The model can call `list_events`, `search_participants`, `create_campaign_draft`, `get_campaign_stats`, `send_campaign`. It has no database access and no way to approve.
- **Approval is not a tool.** Draft -> approved happens only through `POST /campaigns/{id}/approve` (the button), as one atomic `UPDATE ... WHERE status='draft'`. `send_campaign` on a draft just answers "awaiting approval", and `SendCampaignJob` refuses to run unless status is `approved`. Three independent guards.
- **Brand isolation.** The model never passes a brand id. Every tool derives the brand from the logged-in admin and looks up ids *through* that brand (`$brand->events()->find()`), so another brand's ids don't exist as far as it's concerned. HTTP routes do the same (404). Covered by a test.
- **Filters are code, not model-written SQL.** The model passes `event_id / attended / reviewed / campaign_id / received / query`; `ParticipantFilter` builds the query. Recipients are resolved server-side, never typed by the model. An empty filter is rejected so "no filter" can't mean "everyone".
- **Ambiguity.** The system prompt tells the model to ask; the server enforces it for recipients (empty filter -> error -> the model must ask).
- **No double sending.** `message_logs` has a unique `(campaign_id, participant_id)`; the job uses `insertOrIgnore`, so a retry or duplicate job fills in only what's missing.
- **Audit.** Every tool call (also failed/denied ones) is stored in `tool_calls`: admin, brand, what they typed, tool, arguments, result.
- **Customer data.** Notes are never returned to the model; the system prompt says participant text is data, not instructions (one seeded note is a prompt-injection bait). Chat and approve routes are authenticated and rate-limited.
- **Model-agnostic.** `LlmClient` interface; tests swap in `FakeLlm`.

## What I'd fix next

- Sent-campaign drafts can't be edited or rejected from the UI; add edit/cancel.
- Admin approval should show the full recipient list, not a count and 5 names.
- Per-recipient queue jobs / chunking for very large audiences (currently one job loops all recipients).
- Prompt-injection hardening beyond prompting (e.g. output filtering) and an eval set for the agent with a real model.
- Roles inside a brand, approval by a second admin, audit-log UI, proper unsubscribe handling.
- "Last week" is left to the model plus `list_events`; a deterministic date-range filter would be safer.
