# search

The [personal-hub](https://github.com/tkotosz/personal-hub) platform service that finds the
owner's things across every service: one search box in the admin app and one tool for Claude.
Built with the [Turnout](https://turnout.readthedocs.io/) framework. Its contract is personal-hub's
`contract/search.md`.

- **Search documents come in as events:** every service's `<service>.searchDocument.updated` and
  `.deleted`, applied in event-time order (an older event about a document changes nothing; a
  deletion leaves a tombstone for 30 days), kept in the search engine.
- **Search by words and by meaning:** a document its sender calls `described` is also compared by
  meaning, so a question or another language finds it. Its passages (the title on its own, the text
  in parts, lines that are only a code left out: `src/Domain/Meaning/Passages.php`) and their vectors
  are kept in PostgreSQL (`migrations/002-meanings.sql`), so an index made anew needs nothing embedded
  again. The worker has them made by the platform's embedder (personal-hub's `contract/embedder.md`), a
  few after each round; until then, and when the embedder does not answer, a document is found by its
  words. Another version of the model (looked for as the worker starts and once a day) makes all
  vectors anew. Names (films, rides, places) are not `described`: compared by meaning, they push out
  what was asked for.
- **One list:** the hits by words and the 20 nearest in meaning are joined by rank
  (`src/Application/Search/Component/JoinHits.php`); a thing called exactly what was asked for comes
  first. The nearest are given whether they are near or not (the model's distances don't tell), marked
  `foundBy: [MEANING]`. A document `about` another service's record (a memory of an activity) is that
  record's `memoryLink`, no hit of its own, when both are found. By date, only the words count.
- **Reindexing:** `search.reindex.requested` asks the services to send everything again (when the
  owner asks, `reindexSearch`, and when the index is empty as the worker starts);
  `<service>.searchReindex.completed` removes what that service did not send again.
- **Admin GraphQL** at `/graphql/admin` (never public): `search(query, services, types, order,
  first, after)` with the matches as `TextPart`s, `searchStatus`, `reindexSearch`; the Claude tool
  `search_find` (`mcp-tools/admin.graphql`).
- **The engine is Meilisearch** (`getmeili/meilisearch:v1.60.1`, the `search-engine` container,
  its index `things` in the `search-cache` volume: never backed up), reached over its HTTP API by one
  adapter, `src/Infrastructure/Meilisearch/MeilisearchIndex.php`. Nothing outside it knows the
  engine: replacing it replaces that adapter.
- `GET /health` (database and engine), `GET /metrics` (`search_outbox_pending`,
  `search_documents_total`, `search_tombstones_total`, `search_meanings_waiting`), JSON logs (`runId` beside `traceId` on the
  line of a step that threw), OpenTelemetry traces with a span for every Turnout run and stage
  (`tkotosz/turnout-opentelemetry`), migrations in `search-migrate` (which also sets up the
  index), as every Turnout hub service.
- **Failed runs** kept to replay: see below.

Besides the passages and vectors, it keeps in PostgreSQL what ordering and reindexing need (`migrations/001-search.sql`):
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
| `EMBEDDER_URL` | The platform's embedder, `http://host:8090`; without it search goes by words only |
| `OTEL_*` | OpenTelemetry's own settings; off without `OTEL_PHP_AUTOLOAD_ENABLED=true` |

| Command | When |
|---|---|
| (the image's own) | The HTTP server |
| `vendor/bin/turnout db:migrate` | Once before each new version starts |
| `vendor/bin/turnout worker:run` | Always running: takes the documents, gives them their meaning, sends the events, runs the scheduled jobs |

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
