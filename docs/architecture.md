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
- **RabbitMQ is down:** the database and RabbitMQ cannot be written in one transaction, and the customer is already saved when the message is sent. So the processor catches the `TransportException` of the send, logs a warning and sends the same message straight to the failure transport `failed` (with `TransportNamesStamp`, and with the stamps the worker would add: `SentToFailureTransportStamp('async')` and `ErrorDetailsStamp`). The client gets `201`. `messenger:failed:show` shows the message with the RabbitMQ error, and `messenger:failed:retry` runs the handler once the cause is fixed. Checked once by hand with a stopped RabbitMQ container (3 December 2026).
- In the `test` environment the transport is `in-memory://`, so tests and CI need no RabbitMQ (the `amqp` PHP extension is still required by `symfony/amqp-messenger`).
- A message that still fails after the retries (default 3) is stored in the failure transport `failed` (table `messenger_messages`, created by a migration). Look at it with `messenger:failed:show` and send it again by hand with `messenger:failed:retry` after fixing the cause; there is no automatic retry on purpose. In the `test` environment `failed` stays a Doctrine transport, because with `in-memory://` Doctrine would not know the table and `doctrine:schema:validate` would fail.
