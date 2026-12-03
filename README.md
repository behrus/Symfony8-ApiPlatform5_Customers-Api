# CCA – Customer Contact API

A prototype REST API for managing the customer contacts of a company, built with Symfony 8.1, API Platform 5, Doctrine ORM 3 and MySQL 8, tested with PHPUnit 12. Token authentication, voters, soft delete and an asynchronous Messenger flow with RabbitMQ are part of it.

**Why it exists:** It is a practice project for upgrading a real API without losing test coverage, and for working with an AI assistant in small, reviewable steps (see `docs/ai-workflow.md`).

## Contents

- [Key points](#key-points)
- [At a glance](#at-a-glance)
- [Technical highlights](#technical-highlights)
  - [DTO resources with the Object Mapper](#dto-resources-with-the-object-mapper)
  - [Custom state processors and query extensions](#custom-state-processors-and-query-extensions)
  - [Authentication and authorisation](#authentication-and-authorisation)
  - [Custom validation rule](#custom-validation-rule)
  - [Doctrine and migrations](#doctrine-and-migrations)
  - [Messenger with RabbitMQ](#messenger-with-rabbitmq)
  - [Modern PHP attributes instead of YAML](#modern-php-attributes-instead-of-yaml)
  - [Tests and quality](#tests-and-quality)
  - [Docker and the upgrade path](#docker-and-the-upgrade-path)
  - [Working with an AI assistant](#working-with-an-ai-assistant)
- [Stack](#stack)
- [Quick start (Docker)](#quick-start-docker) and [First request](#first-request)
- [Known limitations](#known-limitations)
- [Documentation](#documentation)
- [History](#history) · [Disclaimer](#disclaimer--project-purpose) · [License](#license)

## Key points

- **Upstream contribution:** While testing the DTO resources I found a bug in API Platform (a standard `PUT` inserted a second row). Together with Claude I analysed the cause and reported it with a fix idea ([api-platform/core#8892](https://github.com/api-platform/core/issues/8892)). The maintainers fixed it with the same solution ([#8895](https://github.com/api-platform/core/pull/8895); in the `5.0` branch, not in a release yet as of 2 December 2026).
- **Over 200 tests**, each new test proven by breaking the code on purpose, plus PHPStan (level 6), PHP CS Fixer and a CI pipeline.
- **Current stack:** Symfony 8.1, API Platform 5, PHP 8.4, Doctrine ORM 3, PHPUnit 12, configured with PHP attributes instead of YAML.

[Back to contents](#contents)

## At a glance

- One installation serves one company. Its employees use the API with a token (`x-api-key`); customers are only data records. Only customers have addresses.
- An **employee** (`ROLE_EMPLOYEE`) reads, creates and changes customers and addresses, deletes addresses, and reads cities and countries. An **admin** (`ROLE_ADMIN`) can do the same and also creates and changes cities, deletes customers (soft delete), manages employees, and lists, gets and deletes tokens.
- A leaving employee is deactivated (`PATCH` with `{"active": false}`): the token stops working at once. Only a deactivated employee can be deleted (`409` otherwise). The last active admin cannot be removed (`422`).
- Backend only: no frontend, no login, no registration. Germany only: postal codes have 5 digits.

Details: [docs/api.md](docs/api.md).

[Back to contents](#contents)

## Technical highlights

What is characteristic for a Symfony and PHP developer in this project:

### DTO resources with the Object Mapper

`Customer` and `Address` are exposed through DTO resources ([`src/ApiResource/`](src/ApiResource)); the Doctrine entities only store data. `symfony/object-mapper` maps in both directions (`#[Map]`), with an own condition class ([`CustomerIsNew`](src/ObjectMapper/CustomerIsNew.php)).

### Custom state processors and query extensions

[`src/State/`](src/State) has five processors. Four of them wrap API Platform's own persist or remove processor (`CustomerCreatedProcessor`, `GermanCityProcessor`, `CreateEmployeeProcessor`, `DeleteEmployeeProcessor`); `SoftDeleteProcessor` only marks a customer as deleted. [`ExcludeDeletedCustomersExtension`](src/Doctrine/ExcludeDeletedCustomersExtension.php) hides soft-deleted customers from lists and item requests.

### Authentication and authorisation

[`ApiTokenAuthenticator`](src/Security/ApiTokenAuthenticator.php) reads the `x-api-key` header; tokens are stored only as SHA-256 hashes, and the API is stateless. [`CustomerVoter`](src/Security/Voter/CustomerVoter.php) keeps the delete rule in one place, and [`EmployeeChecker`](src/Security/EmployeeChecker.php) (a `UserCheckerInterface`) refuses deactivated employees with `401`.

Every request needs the header `x-api-key: <token>`. The `ApiTokenAuthenticator` (`src/Security`) looks up the employee of the token. Without a valid token the API answers `401`. The API is stateless: it keeps no session and sets no session cookie, so a deleted token stops working with the next request.

The table of resources, operations and roles, the headers, CORS, validation rules and the behaviour of each endpoint: [docs/api.md](docs/api.md).

### Custom validation rule

[`AtLeastOneActiveAdmin`](src/Validator/AtLeastOneActiveAdmin.php) is a class constraint with its own validator: the last active admin cannot lose the admin role or be deactivated (`422`). The validator reads the old state from the unit of work. `UniqueEntity` is used with `entityClass` on the DTOs.

### Doctrine and migrations

[`migrations/`](migrations) holds nine migrations. The two newest were written by hand (the rename of `user` to `employee`, because the generated diff would have dropped the table; and the columns `deactivated_at` and `created_by_id` with a foreign key `ON DELETE SET NULL`) and were checked with old rows (up, down, up). [`TimestampableTrait`](src/Entity/TimestampableTrait.php) replaces five copies of the timestamp code, and `doctrine:schema:validate` runs in the CI.

### Messenger with RabbitMQ

`POST /api/customers` saves the customer and then sends a `CustomerCreated` message to RabbitMQ. The `worker` service takes it from the queue and calls `CustomerCreatedHandler`, which writes a log line. The request does not wait for that; the handler is a small example for the flow. If RabbitMQ is down, the customer is still saved (`201`), and the message is stored in the failure transport in the database, so it is not lost and can be sent again by hand.

The flow as a diagram, routing, the test environment and failed messages: [docs/architecture.md](docs/architecture.md).

### Modern PHP attributes instead of YAML

Configuration uses PHP attributes where possible: `#[ApiResource]`, `#[Map]`, `#[AsMessage]`, `#[AsMessageHandler]`, `#[AsEventListener]`, `#[When('dev')]`, `#[WithMonologChannel]` and `#[Autowire]`.

### Tests and quality

Over 200 tests: functional API tests with a real MySQL test database and Liip fixtures against the migrated schema. Each new test was proven by breaking the code on purpose. A review with subagents found the missing and weak tests (see [Working with an AI assistant](#working-with-an-ai-assistant)).

The commands to run the tests and the checks, and what the CI workflow does: [docs/testing.md](docs/testing.md).

### Docker and the upgrade path

FrankenPHP with an `init` service (migrations and demo data), a separate `worker`, RabbitMQ with its management UI, and ports bound to `127.0.0.1` (see [Quick start (Docker)](#quick-start-docker)). The project was upgraded step by step from Symfony 7.0 and API Platform 3.2 to Symfony 8.1 and API Platform 5.0 (see [History](#history)).

### Working with an AI assistant

The 2026 upgrade was done together with Claude Code (started in PhpStorm and in the desktop app), in small steps that I review and decide.

- **Roles:** I explained the business logic, decided which technologies and patterns to use (Claude proposed some of them, but I decided every one), reviewed every change and its tests, and orchestrated the work step by step. Claude wrote the code, proposed options with their trade-offs, and ran the checks.
- **Refactoring:** I suggested the refactorings (for example renaming `User` to `Employee`); Claude did them in small steps with tests.
- **Guardrails:** `.claude/settings.json` denies `git commit*`, `git push*` and reading `.env.local` for Claude. Claude suggests a commit message; I review, commit and push.
- **Rules:** verify before changing, plan first, small steps, checks after every change.
- **Review with subagents:** four reviewers (code, database, security, tests), a check runner and a report writer produced a report of 30 findings; all 30 are handled (fixed, or decided to leave as they are) as of 3 December 2026. The agents are set up locally and are not part of this repository, and the report is not published.

Details and examples: [docs/ai-workflow.md](docs/ai-workflow.md).

[Back to contents](#contents)

## Stack

| Area | What is used |
| --- | --- |
| Language and runtime | PHP 8.4, FrankenPHP (Docker) |
| Framework | Symfony 8.1 |
| API | API Platform 5 (JSON-LD and Hydra, OpenAPI with Swagger UI) |
| Database | MySQL 8.0, Doctrine ORM 3, DBAL 4, Doctrine Migrations |
| Messaging | Symfony Messenger with RabbitMQ 4, a separate `worker` service, a failure transport in the database |
| Security | token authentication (`x-api-key`), voters, a user checker, CORS |
| Tests | PHPUnit 12, API Platform `ApiTestCase`, Liip test fixtures with a real MySQL test database |
| Quality | PHPStan 2 (level 6, Symfony extension), PHP CS Fixer (`@Symfony`) |
| CI | GitHub Actions: code style, static analysis, migrations, `schema:validate`, tests |
| Development environment | Linux (Ubuntu 22.04), PhpStorm, Docker, Git and GitHub |

[Back to contents](#contents)

## Quick start (Docker)

PHP 8.4 with FrankenPHP, MySQL 8.0.36 and RabbitMQ 4. Project name `cca`.

**Warning:** every `docker compose up` reloads the demo data and **replaces all rows** of the dev database. Do not run it against a database that holds data you want to keep.

Start the stack with `docker compose up -d --build`.

The one-off service `init` installs the Composer dependencies, migrates the dev database and loads the demo data (employees, countries, cities, customers). It runs on **every** `docker compose up`, and loading the demo data **replaces all rows** of the dev database. The first start takes a while because of `composer install`.

| Service | Address |
| --- | --- |
| API and API docs | http://localhost:8080/api (HTTPS on 8443) |
| RabbitMQ management UI | http://localhost:15672 (user and password `guest`) |
| MySQL from the host | `127.0.0.1:3307` (user, password and database `cca`) |

All published ports are bound to `127.0.0.1`, so these services are reachable only from your own computer. This is on purpose: the app runs in dev mode and the demo tokens are public.

<details>
<summary>Docker notes</summary>

- The container runs as user ID 1000, so `vendor/` and `var/` belong to the host user. For another host user ID: `UID=$(id -u) GID=$(id -g) docker compose up -d --build`.
- `.env` and `.env.test` are committed with safe defaults only. Put secrets and local overrides in `.env.local`.
- The MySQL init script (`docker/mysql/init.sql`) runs only on the first start. For an existing volume use `docker compose down -v`.

The `worker` service runs `php bin/console messenger:consume async` and handles the messages (see [Messenger with RabbitMQ](#messenger-with-rabbitmq)).

</details>

### First request

From the token to the Messenger result, step by step (more screenshots: [docs/api.md](docs/api.md#screenshots)):

1. Open http://localhost:8080/api (Swagger UI).
2. Click **Authorize**, enter one of the two demo tokens and confirm. Use the admin token first; the employee token shows what the voter does in step 6.

   <details>
   <summary>Demo tokens (public, for local use only)</summary>

   | Demo employee | Role | Token |
   | --- | --- | --- |
   | `admin@example.com` | `ROLE_ADMIN` | `9a1f0c5e7b3d4826a0e1c7f35d8b2a64e91c0d7f3b5a8e2146c9d0f7a3b5e8c1d2f4a6b8c0e2d4f6a8b0c2e4d6f8a0b2c4e6d8f0a2b4c6e8d0f2a4b6c8e0d2f4` |
   | `test@example.com` | `ROLE_EMPLOYEE` | `12f3600378cbb476613d4cec52b56730bc0bcf77d5925538eeffd8dde2d3c4d71e8bb741f0b8cd6f090c328a7535340bf0e7121786566f1f60501d29` |

   </details>

3. Open `GET /api/customers`, click **Try it out** and **Execute**. The demo customers are listed. Without a token the API answers `401`.

4. Open `POST /api/customers`, click **Try it out**, use the body `{"name": "Jane Doe", "email": "jane@example.com", "phone": "0301234567"}` and click **Execute** (`201`).

   Swagger pre-fills the body with an example; replace all of it with this body.
   ![Swagger UI: POST /api/customers answers 201](docs/img/post-customer.png)

5. The API has saved the customer and put a `CustomerCreated` message into RabbitMQ. The `worker` takes it and the handler writes a log line. Follow the log with `docker compose logs -f worker`.

6. Voter: click **Authorize**, **Logout**, and enter the employee token. `DELETE /api/customers/{id}` now answers `403`. With the admin token it answers `204` (a soft delete, see [Behaviour of the endpoints](docs/api.md#behaviour-of-the-endpoints)).

<details>
<summary>More: the same with curl, the RabbitMQ queue, more tokens</summary>

The same with `curl`: `curl -H "x-api-key: 9a1f0c5e7b3d4826a0e1c7f35d8b2a64e91c0d7f3b5a8e2146c9d0f7a3b5e8c1d2f4a6b8c0e2d4f6a8b0c2e4d6f8a0b2c4e6d8f0a2b4c6e8d0f2a4b6c8e0d2f4" -H "Accept: application/ld+json" http://localhost:8080/api/customers`

Optional: the queue `messages` in the RabbitMQ UI (http://localhost:15672, `guest` / `guest`) shows the messages. The worker takes them within milliseconds, so the queue is mostly empty. To see a message in the queue, stop the worker first (`docker compose stop worker`), send the `POST`, and look at the queue; `docker compose start worker` processes it.

The demo tokens come from `src/DataFixtures/EmployeeFixtures.php` and are public. Use them only on a local machine. If a token stops working (for example after it was deleted through `DELETE /api/api_tokens/{id}`), start the stack again as in the Quick start: the demo data and both tokens are loaded again, and **all rows of the dev database are replaced**. Further tokens are created with `docker compose exec web php bin/console app:api-token:create <email>`; the token is printed once, only its SHA-256 hash is stored. The password column is not used (authentication is token-only); `!` is not a valid hash, so no password can match it.

</details>

[Back to contents](#contents)

## Known limitations

This is a prototype, not meant for production. The main points (all of them with their reasons: [docs/limitations.md](docs/limitations.md)):

- No login and no registration; tokens do not expire.
- Addresses inside `PUT` or `PATCH /api/customers` are ignored.
- `PUT` is not a strict replace (`standard_put: false`); not tested again with the API Platform fix yet.
- House numbers are limited to 5 characters; city names are not verified and not unique.
- No anonymisation of soft-deleted customers.
- Migrations are not tested with old data; failed Messenger messages are not retried automatically, and nothing alerts anyone about them.

[Back to contents](#contents)

## Documentation

- [API behaviour and rules](docs/api.md): every endpoint, validation, filters, soft delete, who may do what
- [Architecture](docs/architecture.md): the Messenger flow with its diagram
- [Tests and CI](docs/testing.md): commands for the tests and the checks, and the CI workflow
- [Known limitations](docs/limitations.md): all open points with their reasons
- [Working with an AI assistant](docs/ai-workflow.md): the rules and examples of how this project was built

[Back to contents](#contents)

## History

The project started in April 2024 as a Symfony 7.0 / API Platform 3 / PHP 8.3 implementation. In 2026 it was upgraded step by step to the current stack, together with Claude Code (Sonnet). The upgrade added Docker, a CI pipeline, voters and an asynchronous Messenger flow with RabbitMQ.

[Back to contents](#contents)

## Disclaimer & Project Purpose

This repository is a private demonstration and portfolio project, created for educational and job application purposes to showcase clean architecture and modern PHP development practices.

All data, names, and examples used within the code and documentation are purely fictitious.

[Back to contents](#contents)

## License

The code of this repository is licensed under the [MIT License](LICENSE).

The third-party packages installed with Composer (not part of this repository) keep their own licenses. At the time of writing these are MIT (for example Symfony, Copyright (c) Fabien Potencier) and BSD-3-Clause.

[Back to contents](#contents)
