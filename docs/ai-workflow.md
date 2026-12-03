# Working with an AI assistant

[Back to README](../README.md)

The 2026 upgrade of this project (Symfony 7.0 to 8.1, API Platform 3 to 5, plus Docker, CI, voters and Messenger) was done together with Claude Code (Sonnet). This page describes how the work was organised, so a reviewer can judge the commits.

## Tools

Claude Code, started in PhpStorm and in the Claude desktop app, used with a Claude Pro subscription. My instructions for Claude (rules and a Symfony skill) and the agents below are set up locally in my personal Claude configuration. Only `CLAUDE.md` (project facts) and `.claude/settings.json` (permissions) are part of this repository.

## Roles

I orchestrated the work:

- **Business logic:** I explained what the system must do: who may do what, what happens when a customer or an employee is deleted, which data is kept.
- **Technology and patterns:** I decided which technology and which pattern to use. Claude proposed some of them, with their trade-offs, but I decided every one.
- **Review:** I review every change, its tests and its documentation before committing and pushing.
- **Process:** I set the rules, the permissions in `.claude/settings.json` and the review workflow with subagents, and I decide when a step is finished.

Claude wrote the code of the 2026 work, proposed options, ran the checks and prepared the commit messages.

Examples of my decisions: customers are never hard-deleted (soft delete); an employee who leaves is deactivated first, and only a deactivated employee can be deleted; employees have no address, because CCA is only for customer contact management; at least one active admin must remain (Claude proposed a user checker and an own validation constraint for this; I chose the rules); one branch at a time, and a branch is updated with `main` before it is pushed.

## Rules

- **Verify, do not assume.** Before a change Claude reads the code, `composer.json`, the installed versions and the source in `vendor/`, or reproduces the problem. What it could not check is marked as an assumption.
- **Plan first for larger steps.** Claude proposes a plan; changes start after my approval.
- **Small, traceable steps.** One topic per commit.
- **Checks after every change:** PHPUnit, PHPStan and PHP CS Fixer. A deprecation triggered by the project fails the test run (`failOnDeprecation` in `phpunit.xml.dist`), so deprecations are fixed, not ignored.
- **Tests are agreed before they are written:** which kind (unit, kernel, functional), which cases, and why.
- **Claude never commits or pushes.** `.claude/settings.json` denies `git commit*` and `git push*`. Claude suggests a commit message; I review the diff and commit.
- **Commit messages** up to 17.11.2026 end with a `Co-Authored-By: Claude Sonnet 5.5` line. Later commits do not; the AI involvement is documented in this page and in the README.
- **No secrets in committed files.** Reading `.env.local` is denied in `.claude/settings.json`. Local, private notes stay in `CLAUDE.local.md`, which is git-ignored.

Project facts for Claude (commands, architecture, decisions) are in `CLAUDE.md`.

## Review workflow with subagents

A review of the whole project runs in separate steps, and each agent has one job:

- A **check runner** runs a fixed script first and reports the status. It does not judge or change anything.
- Four **independent reviewers** read the project, each for one area: code quality and architecture, database (schema, mapping, migrations, queries), security, and tests and coverage. They only read.
- A **report writer** summarises the results and saves the report. It does not check code.

The first run on 30 November 2026 found 30 findings (4 high, 18 medium, 8 low). Each one was handled in its own step: reproduce first, a test that fails before the fix, a fix, a proof that the test can fail (the code is broken on purpose and the test must turn red), and I review, commit and push. As of 3 December 2026, 29 findings are handled (fixed, or decided to leave as they are); 1 waits for my decision. The report is not published, because it contains security details.

## Examples from this project

- **User API hardening.** A throwaway test showed that `GET /api/users` (now `/api/employees`) returned the password hash and that `POST`/`PATCH` stored passwords in plain text. The fix added serialization groups and a test.
- **Deleting a country or city.** First a test pinned the old behaviour (deleting a country removed its cities and addresses). Then the cascade was removed on purpose. A test then showed that API Platform answers `500` with the raw SQL message, so a small processor turned the foreign key error into `409`. Finally I decided that countries and cities are never deleted, and the processor was removed with the `DELETE` operation.
- **Soft delete for customers.** Gedmo `SoftDeleteable` was tried first in a throwaway script (it works with ORM 3). I decided on a small own `deletedAt` field and processor, to avoid a package for one feature.
- **Slow tests.** Reading the Liip source showed that every fixture load dropped and rebuilt the schema from the entities. The tests never ran against the migrations, and the suite took about two minutes. With `keep_database_and_schema` and tests that do not depend on fixed ids, it takes about ten seconds and `schema:validate` runs in CI.

- **Failure transport for Messenger.** A message that kept failing was dropped after the retries. A Doctrine transport `failed` now stores it (migration for the table `messenger_messages`), and a test dispatches `WorkerMessageFailedEvent` by hand: a message with retries left goes back to `async`, after 3 retries it lands in the table. The first version used `in-memory://` for `failed` in the test environment; `doctrine:schema:validate` then failed in CI, because Doctrine did not know the table. The fix keeps `failed` a Doctrine transport in `test`.

- **A bug in API Platform.** While testing the DTO resources, a standard `PUT` inserted a second row. The cause was analysed together with Claude, and I reported it with a fix idea in [api-platform/core#8892](https://github.com/api-platform/core/issues/8892). A maintainer fixed it in [#8895](https://github.com/api-platform/core/pull/8895) with the same solution (merged into the `5.0` branch, not in a release yet as of 2 December 2026). The pull request does not mention my proposal, so I cannot say that it was used.
- **Renaming `User` to `Employee`.** I suggested the rename. A migration written by hand kept the data (Doctrine's own diff would have dropped the table), was checked with old rows, and the tests stayed green.

## What went wrong on the way

Claude's first attempt was wrong several times, and the checks caught it: a new config file was not seen because the test cache was old, a test expected an `id` field that the API does not return, and a first measurement of the test speed did not use the new setting. In each case the result was checked again before anything was kept.

## Decisions stay with me

Examples: no cascade delete, no hard delete of customers, plain text tokens (first listed as a known limitation, then replaced by hashes on my call), a README that lists the limitations. Claude names doubtful decisions briefly and precisely; I decide.
