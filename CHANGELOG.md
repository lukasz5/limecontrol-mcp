# Changelog

## [0.2.0] - 2026-12-25

- Optional consent per token to write drafts: `create_survey`, `update_survey`, `add_group`, `update_group`, `add_question`, `update_question`. They work only on inactive surveys. No tool activates a survey, sends invitations or deletes anything.
- A token with drafts cannot read what respondents typed.
- The token page lists the last 50 changes made with tokens.
- `get_survey` returns `group_id`.
- Tokens created in 0.1.0 keep working and still only read.

## [0.1.0] - 2026-12-25

First release.

- Read-only MCP server inside LimeSurvey CE 6.15+ and 7.10+ (Streamable HTTP, protocol revisions 2026-07-28, 2025-11-25 and 2025-06-18).
- Tools: `list_surveys`, `get_survey`, `get_response_summary`, `get_question_statistics`, `list_responses`.
- Access tokens limited to chosen surveys, with four access levels, expiry, a minimum number of answers for statistics and a rate limit.
- Token page in English, Polish and German.
