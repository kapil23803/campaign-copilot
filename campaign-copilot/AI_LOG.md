# AI log

> Fill this in honestly before you submit. The assignment asks for the tools you used, your key prompts, and **at least two things the AI got wrong**. Those must be real: reviewers will ask about them.

## Tools used
- Claude (Claude Code desktop app) generated the first version of the code in this repo. <!-- add any others -->

## Most important prompts
1. "Build the Wozku intern assignment (Campaign Copilot) from the PDF" (the PDF was attached; full text in the assignment brief).
2. <!-- add your own follow-up prompts -->

## Things the AI got wrong
<!-- Replace with what you actually observe when you run it. Candidates to check, found while writing the code: -->
1. **Untested code.** The assistant had no PHP in its environment, so it never ran the app or the tests. Write here what broke when you first ran `php artisan test` and how you fixed it.
2. A heredoc in `CampaignAgent::systemPrompt` first used `{now()->toDateString()}`, which PHP heredocs don't evaluate (method calls inside `{}` aren't allowed); it had to be changed to a `$today` variable.
3. <!-- add more as you find them -->
