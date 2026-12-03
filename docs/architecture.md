# Architecture

[Back to README](../README.md)

## Messenger

The short description is in the [README](../README.md#messenger-with-rabbitmq). The flow as a diagram:

```mermaid
flowchart TB
    subgraph web["web container (request)"]
        direction TB
        A["Client<br/>POST /api/customers"] --> B["Auth and roles<br/>x-api-key"]
        B --> C["Deserialise and validate"]
        C --> D["CustomerCreatedProcessor<br/>persist and flush"]
        D --> E["dispatch<br/>CustomerCreated(id)"]
        E --> F["Response 201"]
    end
    subgraph worker["worker container (separate)"]
        direction TB
        Q["RabbitMQ queue"] --> W["messenger:consume async"]
        W --> H["CustomerCreatedHandler<br/>logs, then ack"]
    end
    E -- "async" --> Q
```

The details:

- The message is routed with `#[AsMessage('async')]` on the class; the transport `async` is defined in `config/packages/messenger.yaml` and uses `MESSENGER_TRANSPORT_DSN`.
- `src/State/CustomerCreatedProcessor.php` wraps API Platform's persist processor and dispatches the message only after the customer is saved.
- In the `test` environment the transport is `in-memory://`, so tests and CI need no RabbitMQ (the `amqp` PHP extension is still required by `symfony/amqp-messenger`).
- A message that still fails after the retries (default 3) is stored in the failure transport `failed` (table `messenger_messages`, created by a migration). Look at it with `messenger:failed:show` and send it again by hand with `messenger:failed:retry` after fixing the cause; there is no automatic retry on purpose. In the `test` environment `failed` stays a Doctrine transport, because with `in-memory://` Doctrine would not know the table and `doctrine:schema:validate` would fail.
