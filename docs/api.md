# API behaviour and rules

[Back to README](../README.md)

## Who uses it

**Who uses it:** One installation serves one company. The API is used by the employees of this company, and each employee gets a token. An employee (`ROLE_EMPLOYEE`) is authorized to read, create and change customers and addresses, to delete addresses, and to read cities and countries. An admin (`ROLE_ADMIN`) can do the same and, in addition, create and change cities, delete customers (soft delete), manage employees, and list, get and delete tokens. Customers are only data records and have no access to the API. Only customers have addresses; employees are API users and have none. When an employee leaves, an admin deactivates him (`PATCH` with `{"active": false}`): his token stops working at once, and he can be activated again. A deactivated employee can then be deleted for real (`DELETE`); an active one cannot (`409`). Each employee remembers the admin who created him (`createdBy`). The last active admin cannot lose the admin role or be deactivated (`422`), so the API always has an admin. Swagger lists all operations; the role is checked when an operation runs (`403`).

## Scope

**Scope:** This is a backend API only. There is no frontend, no login and no registration. Authentication is a token in the `x-api-key` header: a token is created on the server (`app:api-token:create`), and the two demo tokens make it easy to try locally (see [First request](../README.md#first-request)). Tokens are stored as hashes and do not expire. The API is for Germany only: postal codes have 5 digits and every city belongs to Germany.

## Authentication details

A browser page of another origin may call the API with `x-api-key` if its origin matches `CORS_ALLOW_ORIGIN` (default in `.env`: `localhost` and `127.0.0.1`, any port).

Headers for a REST client:

| Header | Value |
| --- | --- |
| `x-api-key` | the token |
| `Accept` | `application/ld+json` |
| `Content-Type` | `application/ld+json` (for `PATCH`: `application/merge-patch+json`) |

## Resources and roles

| Resource | Path | Operations | Role |
| --- | --- | --- | --- |
| Customer | `/api/customers` | list, get, post, put, patch, delete | `ROLE_EMPLOYEE`; `DELETE` only `ROLE_ADMIN` (voter `CUSTOMER_DELETE`) |
| Address | `/api/addresses` | list, get, post, put, patch, delete | `ROLE_EMPLOYEE` |
| City | `/api/cities` | list, get, post, put, patch (never deleted; the country is always Germany) | `ROLE_EMPLOYEE` reads; `POST`, `PUT` and `PATCH` only `ROLE_ADMIN` |
| Country | `/api/countries` | list, get (read only) | `ROLE_EMPLOYEE` |
| Employee | `/api/employees` | list, get, post, patch (also `active`; the last active admin cannot lose the admin role or be deactivated: `422`), delete (only a deactivated employee, `409` otherwise) | `ROLE_ADMIN` |
| ApiToken | `/api/api_tokens` | list, get, delete (never shows a token or hash) | `ROLE_ADMIN` |

Every employee also has `ROLE_EMPLOYEE`. The voter (`src/Security/Voter/CustomerVoter.php`) keeps the delete rule in one place instead of in the entity.

An employee needs a valid and unique `email`. `roles` is a list without duplicates and may contain only `ROLE_EMPLOYEE` and `ROLE_ADMIN` (`422` otherwise).

## Behaviour of the endpoints

- **Customer and Address are DTO resources** (`src/ApiResource`); the Doctrine entities only store data. `symfony/object-mapper` maps between them, and API Platform's Doctrine providers still read the entities, so the filters and the soft-delete query extension apply as before.
- **Customers** can be filtered and ordered: `?name=`, `?email=` (partial, case-insensitive), `?address.city.name=` (exact) and `?order[name]=asc|desc`.
- **An address needs `street`, `streetnumber`, a `zipcode` of exactly 5 digits and a `city`** (`422` otherwise); a `customer` is required on `/api/addresses`.
- **Text fields have maximum lengths** (`422` if longer): address `street` 100, `streetnumber` 5; customer `name` and `email` 255, `phone` 20; city `name` 100; employee `email` 180.
- **Addresses can be sent with `POST /api/customers`** in the `address` list (`street`, `streetnumber`, `zipcode` and `city` as IRI, for example `{"name": "Jane Doe", "email": "jane@example.com", "phone": "0301234567", "address": [{"street": "Hauptstr", "streetnumber": "1", "zipcode": "10115", "city": "/api/cities/13"}]}`). The customer and its addresses are saved together; an invalid address answers `422` and nothing is saved. `PUT` and `PATCH /api/customers/{id}` change only the customer fields and never touch its addresses. Change or add addresses of an existing customer through `/api/addresses` (`"customer": "/api/customers/41"`). Relations are always IRIs (the whole path), not plain ids; `"customer": "41"` answers `400`. `customer` on `/api/addresses` is a link only: an embedded customer object answers `422`.
- **Deleting a customer is a soft delete.** `DELETE` sets `deletedAt`; the row and its addresses stay in the database for traceability. Deleted customers and their addresses are not listed and answer `404`. The email of a deleted customer stays taken.
- **The API handles only Germany.** Countries are read only (the migration adds "Germany"), and every city gets Germany automatically: a `country` in the body of `POST`, `PUT` or `PATCH /api/cities` is ignored. Cities and countries are never deleted (`DELETE` answers `405`). Only an admin creates or changes a city; an employee chooses one of the existing cities. The first letter of a city name is stored in upper case (`berlin` becomes `Berlin`, `überlingen` becomes `Überlingen`); the rest stays as sent. City names are not unique.
- Invalid input answers `422` (validation) with a Hydra error body.
- The unique `email` of a customer is checked by the validator and by a database index.

## Screenshots

Swagger UI with the **Authorize** dialog and the `x-api-key` field (step 2 of [First request](../README.md#first-request)):

![Swagger UI: the Authorize dialog with the x-api-key field](img/authorize.png)

The log of the `worker` service after `POST /api/customers` (step 5): the `CustomerCreated` message is received, handled and acknowledged:

![Worker log: CustomerCreated received, handled and acknowledged](img/worker-log.png)
