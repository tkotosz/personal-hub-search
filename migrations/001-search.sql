-- What the search service remembers of each document (the text is the index's): the time of the
-- event last applied, when it was applied, and whether it is deleted (a tombstone, kept 30 days);
-- the reindexes asked for and the services' answers; the tables of the event outbox
-- (tkotosz/cloudevents-outbox, Pdo\): events waiting to be sent, and the events the consumer
-- handled (for deduplication).
CREATE TABLE documents (
    service VARCHAR(50) NOT NULL,
    type VARCHAR(50) NOT NULL,
    id VARCHAR(100) NOT NULL,
    event_time TIMESTAMPTZ NOT NULL,
    applied_at TIMESTAMPTZ NOT NULL,
    deleted BOOLEAN NOT NULL,
    PRIMARY KEY (service, type, id)
);
CREATE INDEX documents_by_service ON documents (service, deleted, applied_at);

CREATE TABLE reindexes (
    reindex_id uuid PRIMARY KEY,
    requested_at TIMESTAMPTZ NOT NULL,
    -- a JSON list of service names, or NULL for every service
    services TEXT
);

CREATE TABLE reindex_answers (
    reindex_id uuid NOT NULL REFERENCES reindexes (reindex_id),
    service VARCHAR(50) NOT NULL,
    count INTEGER NOT NULL,
    completed_at TIMESTAMPTZ NOT NULL,
    PRIMARY KEY (reindex_id, service)
);

CREATE TABLE outbox (
    id VARCHAR(36) PRIMARY KEY,
    type VARCHAR(255) NOT NULL,
    event TEXT NOT NULL,
    recorded_at VARCHAR(32) NOT NULL
);

CREATE TABLE processed_events (
    consumer VARCHAR(255) NOT NULL,
    event_id VARCHAR(255) NOT NULL,
    processed_at VARCHAR(32) NOT NULL,
    PRIMARY KEY (consumer, event_id)
);
