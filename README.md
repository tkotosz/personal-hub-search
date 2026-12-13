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
  `search_documents_total`, `search_tombstones_total`), JSON logs, OpenTelemetry traces, migrations
  in `search-migrate` (which also sets up the index), as every Turnout hub service.

What it keeps in PostgreSQL is what ordering and reindexing need (`migrations/001-search.sql`):
per document the event time last applied, when, and whether it is deleted; the reindexes and the
services' answers; the outbox.

## Running it

A platform service: personal-hub's core `compose.yaml` runs it from the pinned image
`tkotosz/personal-hub-search:<version>` with `search-engine`, its settings
(`DATABASE_URL`, `MESSAGE_BROKER_URL`, `SEARCH_ENGINE_KEY`) from personal-hub's
`bin/platform-services`.

```sh
make test      # Behat and PHPUnit on their own: a PostgreSQL and a Meilisearch of their own (compose.test.yaml)
make lint      # PHPStan (level max, the layers) and PHPCS
make image     # the release image, tkotosz/personal-hub-search:<VERSION>, built locally
make dev       # this checkout's build in personal-hub's running platform; make dev-stop goes back
```

## Dependencies not released yet

`tkotosz/cloudevents-outbox` comes from its `turnout` branch through a Composer VCS repository
(`composer.json`, `repositories`) until it is released: the PDO outbox, relay and deduplication,
the AMQP publisher and consumer. Composer runs on the host (it needs git):
`composer update --ignore-platform-req=ext-amqp --ignore-platform-req=ext-opentelemetry
--ignore-platform-req=ext-pdo_pgsql`.

## Layout and tests

As the Turnout skeleton (see `AGENTS.md`): `src/Domain/` (`SearchDocument`, `DocumentKey`, the
`Index`, `Registry` and `Reindexes` interfaces), `src/Application/<UseCase>/` (`ApplyUpdate`,
`ApplyDeletion`, `CompleteReindex`, `RequestReindex`, `ReindexWhenEmpty`, `PurgeTombstones`, and
the read-only `Search` and `ShowStatus`), `src/Infrastructure/` (PostgreSQL, Meilisearch, in
memory), and the ways in: `src/Presentation/Http/`, `src/Presentation/Cli/` (`db:migrate`,
`worker:run`) and `src/Presentation/Events/`. The five kinds of tests: `features/` (Behat),
`tests/Unit/`, `tests/Ports/`, `tests/Contract/` (in memory and PostgreSQL; in memory and
Meilisearch), `tests/EndToEnd/`.
