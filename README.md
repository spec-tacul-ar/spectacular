<p align="center"><a href="https://spec.tacul.ar" target="_blank"><img src="https://raw.githubusercontent.com/spec-tacul-ar/spectacular/main/public/images/logo.svg" width="400" alt="Spectacular Logo"></a></p>

<p align="center"><a href="https://raw.githubusercontent.com/spec-tacul-ar/spectacular/main/public/images/screenshot.png" target="_blank"><img src="https://raw.githubusercontent.com/spec-tacul-ar/spectacular/main/public/images/screenshot.png" alt="Screenshot"></a></p>

## Programming in plain English

**Spectacular is an open-source workspace where your coding agent writes and maintains your software specification.** Tell it what you want, show it what you already have, or start with the question your client just asked.

[Connect Claude Code, Codex, Cursor or another MCP client](https://spec.tacul.ar/docs/ai#connect-agents) and try one of these prompts.

### Start with an idea

> Interview me about the restaurant ordering app I want to build. Create a project in Spectacular and save the specification as we talk. Ask one question at a time. Start with what happens when a manager cancels an order.

### Start with an existing codebase

> Turn this repository into a written specification in Spectacular. Trace one user journey through the interface, permissions and tests. Draft the rules you can demonstrate, cite the evidence and record uncertainties as questions for me.

### Keep the specification current

> Compare these meeting notes with the current specification. Update the rules we agreed, resolve answered questions and add new ideas as drafts. Tell me which tests need another look.

Your agent can implement agreed requirements and mark individual acceptance criteria ready as it tests them. You decide when the work is verified. Spectacular keeps a revision history of human and agent edits.

[Follow the walkthrough](https://spec.tacul.ar/docs/get-started) · [Browse use cases and prompts](https://spec.tacul.ar/docs/use-cases) · [Open Spectacular Cloud](https://spec.tacul.ar)

### Share the specification

[Publish a read-only link](https://spec.tacul.ar/docs/sharing) so contributors can follow changes, or [invite private collaborators](https://spec.tacul.ar/docs/team). [Revision history](https://spec.tacul.ar/docs/history) lets collaborators trace decisions across human and agent edits.

## Installation

> [!TIP]
> Skip setup, updates, and backups with [Spectacular Cloud](https://spec.tacul.ar).

Spectacular is installed and configured like any other Laravel application.

```bash
git clone https://github.com/spec-tacul-ar/spectacular.git
cd spectacular
composer setup
php artisan serve
```

To upgrade, simply grab the latest code and run `composer setup` again.

### Docker

If you don't have PHP available, you can run the app with Docker. Once ready, you'll find Spectacular running at [http://localhost:8000](http://localhost:8000).

```bash
docker compose up --build
```

Docker provides the PHP, Composer, and Node runtime. Your checkout is mounted into the container, so the database and uploaded files stay on your machine.

Upgrades are simple too - just grab the latest code and restart Docker. Rebuild the container when the runtime dependencies change.

### Real-time collaboration

Spectacular can keep a project in sync for everyone viewing it and show when another collaborator is editing a project, actor, feature, or requirement. Real-time collaboration is disabled by default, so self-hosted installations continue to work without a WebSocket service.

To enable it, configure a Laravel broadcasting driver and a queue worker for your deployment. See the [Laravel broadcasting documentation](https://laravel.com/docs/13.x/broadcasting) for supported drivers and configuration instructions.

## MCP for AI Agents

Connect AI coding agents to Spectacular's MCP server so they can read the latest specification while they work and author changes when you ask. Owners and editors can create, edit, move, reorder and soft-delete specification items, resolve unknowns and track criterion readiness. A verified requirement means a human has checked the work and believes it is ready. Agents can record that decision when explicitly asked. Historical revisions are not writable through MCP.

Cloud endpoint:

```text
https://spec.tacul.ar/mcp/specifications
```

Self-hosted endpoint:

```text
https://your-spectacular.example.com/mcp/specifications
```

The MCP server supports OAuth where your agent supports it. You can also create a bearer token in Account integrations and pass it as an `Authorization: Bearer ...` header.

### For agents working with Spectacular

When asked to create or maintain a specification, choose a starting point that fits the material available. The [walkthrough](resources/views/pages/docs/get-started.blade.php) and [prompt library](resources/views/pages/docs/use-cases.blade.php) include examples for interviews, codebase discovery, migration checks and release reviews.

* Read the target with `project-get` before editing. Reuse existing stories and preserve their references. Save `generated_at` per project for `project-get-changes`.
* When documenting a legacy system, look for hidden rules in permission checks, validation, scheduled jobs and regression tests. Draft the user-visible effects. Ask which quirks should survive a rewrite.
* When reconciling a branch with the specification, distinguish observed behaviour from approved scope. Record unanswered questions as unknowns when authorised. Leave drafts out of implementation.
* When asked to update progress, tie each readiness change to evidence. Only record verification on explicit human instruction.

The prompts above illustrate possible requests. Follow the user’s actual instructions when deciding what to change.

## Contributing

Thank you for considering contributing to Spectacular!

Spectacular has been designed with simplicity in mind so you can customise it for your own needs. If you've made something you think everyone could benefit from, please consider sharing it back.

See [CONTRIBUTING.md](https://github.com/spec-tacul-ar/spectacular/blob/main/CONTRIBUTING.md) for more information.

## Security

If you discover a security vulnerability within Spectacular, please send an e-mail to Matthew White via [matt@matthewwhite.me.uk](mailto:matt@matthewwhite.me.uk). All security vulnerabilities will be promptly addressed.

## License

Spectacular - an open-source functional specification manager\
Copyright (C) 2026 Spectacular Software Limited

This program is free software: you can redistribute it and/or modify it under the terms of the GNU Affero General Public License as published by the Free Software Foundation, either version 3 of the License, or (at your option) any later version.

This program is distributed in the hope that it will be useful, but WITHOUT ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the GNU Affero General Public License for more details.

You should have received a copy of the GNU Affero General Public License along with this program.  If not, see <https://www.gnu.org/licenses/>.
