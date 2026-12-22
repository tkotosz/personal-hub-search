# search

The [personal-hub](https://github.com/tkotosz/personal-hub) platform service that finds the
owner's things across every service: one search box in the admin app and one tool for Claude.
Built with the [Turnout](https://turnout.readthedocs.io/) framework. Its contract is personal-hub's
`contract/search.md`.

- **Search documents come in as events:** every service's `<service>.searchDocument.updated` and
  `.deleted`, applied in event-time order (an older event about a document changes nothing; a
  deletion leaves a tombstone for 30 days), kept in the search engine.
- **Reindexing:** `search.reindex.requested` asks the services to send everything again (when the
  owner asks, `reindexSearch`, and when the index is empty as the worker starts);
  `<service>.searchReindex.completed` removes what that service did not send again.
- **Admin GraphQL** at `/graphql/admin` (never public): `search(query, services, types, order,
  first, after)` with the matches as `TextPart`s, `searchStatus`, `reindexSearch`; the Claude tool
  `search_find` (`mcp-tools/admin.graphql`).
- **The engine is Meilisearch** (`getmeili/meilisearch:v1.60.1`, the `search-engine` container,
  its index in the `search-cache` volume: never backed up), reached over its HTTP API by one
  adapter, `src/Infrastructure/Meilisearch/MeilisearchIndex.php`. Nothing outside it knows the
  engine: replacing it replaces that adapter.
- `GET /health` (database and engine), `GET /metrics` (`search_outbox_pending`,
  `search_documents_total`, `search_tombstones_total`), JSON logs (`runId` beside `traceId` on the
  line of a step that threw), OpenTelemetry traces with a span for every Turnout run and stage
  (`tkotosz/turnout-opentelemetry`), migrations in `search-migrate` (which also sets up the
  index), as every Turnout hub service.
- **Failed runs** kept to replay: see below.

What it keeps in PostgreSQL is what ordering and reindexing need (`migrations/001-search.sql`):
per document the event time last applied, when, and whether it is deleted; the reindexes and the
services' answers; the outbox.

## Checking it

```sh
make test      # Behat and PHPUnit on their own: a PostgreSQL and a Meilisearch of their own (compose.test.yaml)
make lint      # PHPStan (level max, the layers) and PHPCS
```

## The image

`tkotosz/personal-hub-search:X.Y.Z`, published by the release `vX.Y.Z`. HTTP on port 8080: `/graphql/admin`, `/mcp-tools/admin.graphql`, `/health`, `/metrics`.

| Setting | What it is |
|---|---|
| `DATABASE_URL` | PostgreSQL, `postgresql://user:password@host:5432/database` |
| `MESSAGE_BROKER_URL` | RabbitMQ with the events exchange, `amqp://user:password@host:5672/%2f` |
| `SEARCH_ENGINE_URL` | The Meilisearch it keeps the documents in, default `http://search-engine:7700` |
| `SEARCH_ENGINE_KEY` | That Meilisearch's key |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: takes the documents, sends the events, runs the scheduled jobs |

It writes to `/tmp` and to `/app/var/traces` ("Failed runs"), the volume `search-traces` on the hub.

## Failed runs

A run where a step threw (a request, a command, a use case run from a resolver, the event handler
or a scheduled job) is kept as a file in `var/traces/`, on the volume `search-traces`
(personal-hub's `services/search.yaml`, on all three containers; it lasts across deploys). Only the failed
runs, without values (requests and data may be personal): what ran, on which rail, how long, and
what threw where. At most 200 a pipeline, the oldest removed first. The tests keep none.

The log line of a step that threw names its run (`runId` beside `traceId`); so does its span in
the monitoring (`turnout.run_id`). The run's file is `var/traces/<pipeline>/<runId>.json`, its
pipeline's document in `var/traces/_pipelines/`.

To replay one, copy the pipeline's folder and `_pipelines/` from the server (personal-hub's
`bin/run-fetch search <run id>` copies them into its `var/runs/search/`), then, here, on the host:

```sh
vendor/bin/turnout view --traces ../personal-hub/var/runs/search   # on boards, in the browser
vendor/bin/turnout run <run id> --traces ../personal-hub/var/runs/search   # as text
```

Locally the runs stay in the local platform's volume: in personal-hub, `docker compose exec search
vendor/bin/turnout runs --failed`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/` (`SearchDocument`, `DocumentKey`, the
`Index`, `Registry` and `Reindexes` interfaces), `src/Application/<UseCase>/` (`ApplyUpdate`,
`ApplyDeletion`, `CompleteReindex`, `RequestReindex`, `ReindexWhenEmpty`, `PurgeTombstones`, and
the read-only `Search` and `ShowStatus`), `src/Infrastructure/` (PostgreSQL, Meilisearch, in
memory), and the ways in: `src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`,
`worker:run`) and `src/Presentation/Events/`. The five kinds of tests: `features/` (Behat),
`tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL; in memory and
Meilisearch), `tests/EndToEnd/`; the layers and the conventions in `tests/Architecture/`.
