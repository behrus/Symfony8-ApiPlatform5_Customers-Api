# Tests and CI

[Back to README](../README.md)

## Commands

- once, create the test database: `docker compose exec web php bin/console --env=test doctrine:database:create`
- migrate the test database: `docker compose exec web php bin/console --env=test doctrine:migrations:migrate -n`
- all tests: `docker compose exec web php bin/phpunit`
- one file: `docker compose exec web php bin/phpunit tests/CityTest.php`
- static analysis (level 6): `docker compose exec web vendor/bin/phpstan analyse --memory-limit=1G`
- code style (`@Symfony`): `docker compose exec web vendor/bin/php-cs-fixer fix --dry-run --diff`
- entities and migrations match: `docker compose exec web php bin/console doctrine:schema:validate`

## Notes

- The functional tests use a real MySQL test database (`cca_test`) and load Liip fixtures. The tests run against the **migrated** schema, so run `--env=test doctrine:migrations:migrate -n` after every new migration.
- A deprecation triggered by this project fails the test run.
- The GitHub Actions workflow (`.github/workflows/ci.yml`) runs PHP CS Fixer, PHPStan, the migrations, `schema:validate` and PHPUnit.
