# LimeControl MCP: connect LimeSurvey to AI systems

[Polski](README.md) · [Deutsch](README.de.md)

A free plugin that adds an [MCP](https://modelcontextprotocol.io/) (Model Context Protocol) server to LimeSurvey Community Edition. AI assistants and agents, including internal ones, can read survey structure, statistics and, if you allow it, single responses. With a separate consent they can also prepare a draft survey.

- **No administrator password.** Each AI system gets its own token, limited to the surveys you tick. Tokens expire and can be revoked.
- **Read-only by default.** With a consent stored in the token, the AI can create and edit inactive surveys. No tool activates a survey, sends invitations or deletes anything.
- **Nothing extra to run.** The server is a plugin: no Node.js, Python or Docker. RemoteControl can stay off.

Version 0.2.0 is an early release. It passed automated tests on clean LimeSurvey 6.15.12 and 7.10.0 with MariaDB and PostgreSQL (PHP 8.3). It has not been used in production yet.

## Installation

1. Download `LimeControlMcp-0.2.0.zip` from [limecontrol.eu](https://limecontrol.eu/en/plugins.html#LimeControlMcp) or from the [releases](https://github.com/lukasz5/limecontrol-mcp/releases). Do not unpack it.
2. In LimeSurvey open *Configuration → Plugins → Upload & install*, then activate **LimeControlMcp**.
3. Open the plugin settings and click *Manage access tokens* (super administrators only).
4. Create a token: choose the surveys, the access level and the expiry. Copy the token, because it is shown only once.

Requires LimeSurvey CE 6.15+ or 7.10+. Use HTTPS.

## Access levels

| Level | Tools | What the AI system can read |
| --- | --- | --- |
| Structure | `list_surveys`, `get_survey` | Questions, answer options, conditions. No answers |
| Structure and statistics | + `get_response_summary`, `get_question_statistics` | Counts, percentages, mean, median, range. Texts and dates are only counted |
| Single responses without texts | + `list_responses` | Each completed response: choices, numbers, dates |
| Single responses with texts | the same | Also everything respondents typed |

Never returned at any level: participant codes, IP addresses, referrer URLs, uploaded files and encrypted questions.

Statistics of a question are withheld below a minimum number of answers (5 by default). This lowers the risk of recognising a person but **does not make data anonymous**: a single option may still have one answer, and the range of a number shows its extreme values.

## Draft surveys

Tick *Allow creating and editing drafts* in the token. The AI system then gets six more tools: `create_survey`, `update_survey`, `add_group`, `update_group`, `add_question` and `update_question`.

- They work only on inactive surveys: those created with the token and those ticked in it. A person reviews and activates the draft in LimeSurvey.
- The administrator who created the token owns the new survey.
- Texts are stored as plain text. HTML, scripts, placeholders and expressions in `{}` are not accepted as code. The tools do not overwrite text that was formatted in LimeSurvey.
- There are 18 question types, including lists, multiple choice, arrays, ranking, numbers, dates and texts. A question can depend on the answer to an earlier choice question.
- Deleting, reordering, changing the type or code of a question and adding languages stay in LimeSurvey.
- A token with drafts cannot have the level *Single responses with texts*, so that an instruction typed by a respondent cannot lead to a changed survey.
- One token can create up to 20 surveys in 24 hours. The token page shows the last 50 changes.

## Connecting a client

The token page shows the address of the server. With the default URL format it is:

```
https://your-server/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp
```

"Unsecure" is LimeSurvey's name for a route without a login session. Every request still needs the token.

Claude Code:

```bash
claude mcp add --transport http limesurvey "https://your-server/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp" --header "Authorization: Bearer lcmcp_YOUR_TOKEN"
```

Other clients that support Streamable HTTP and custom headers need the same two values: the address and the `Authorization: Bearer …` header. The names of the settings differ between clients. Clients that can only sign in with OAuth cannot connect to this version.

### Without an MCP client

It is plain JSON over HTTP, so any script can call it:

```bash
curl -s "https://your-server/index.php/plugins/unsecure?plugin=LimeControlMcp&function=mcp" \
  -H "Authorization: Bearer lcmcp_YOUR_TOKEN" -H "Content-Type: application/json" \
  -d '{"jsonrpc":"2.0","id":1,"method":"tools/call","params":{"name":"get_question_statistics","arguments":{"survey_id":123456}}}'
```

The data is in `result.structuredContent`.

## Before you connect real data

- Everything the token can read reaches the AI system you connect. Check where it processes data and whether your respondents were told about it.
- Respondents can type instructions for the AI into a text field (prompt injection). The server tells the model to treat answers as data, but that is not a guarantee. Do not give an agent that reads texts the right to send messages or change other systems without approval.
- Start with *Structure and statistics*. It is enough for most summaries.

## Limits of this version

- Writing covers drafts only. For activation, participants and invitations use LimeSurvey or [RemoteControl 2](https://www.limesurvey.org/manual/RemoteControl_2_API).
- Only active surveys have responses to read. Archived response tables are not available.
- Statistics cover completed responses, without filters or cross-tables.
- 120 requests per minute per token, up to 100 responses per request, texts cut at 2000 characters.
- Supported protocol revisions: 2026-07-28, 2025-11-25 and 2025-06-18. Tools only, no resources, prompts or streaming.

If every request returns 401, the web server may be dropping the `Authorization` header. Send the token in `X-Api-Key` instead.

The plugin creates two tables: `limecontrolmcp_tokens` with token hashes and `limecontrolmcp_log` with the change log (time, token, survey, title or code of the changed item). The log is not deleted automatically. The plugin does not copy respondents' answers.

Updating from 0.1.0: upload the new ZIP the same way as for installation. Existing tokens keep working and still only read.

## Development

```bash
php tests/unit.php
python3 scripts/package.py
python3 tests/integration/run.py --tree /path/to/unpacked/limesurvey --engine mariadb
```

The integration test copies LimeSurvey, installs the ZIP in the browser and creates its own database, which it drops at the end.

## Licence

GPL-2.0-or-later. LimeSurvey is a registered trademark of LimeSurvey GmbH. LimeControl is an independent project and is not affiliated with LimeSurvey GmbH.
