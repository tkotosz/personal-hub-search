-- The documents compared by meaning (contract/search.md, `described`): their passages (a JSON list of
-- texts: the title, and the text in parts) and, once the embedder made them, the vectors: 32-bit
-- floats, little endian, one vector after the other, in base64, with the version of the model that
-- made them. Kept here so an index made anew needs no text embedded again. A document deleted or no
-- longer described has no row.
CREATE TABLE meanings (
    service VARCHAR(50) NOT NULL,
    type VARCHAR(50) NOT NULL,
    id VARCHAR(100) NOT NULL,
    passages TEXT NOT NULL,
    model VARCHAR(200),
    vectors TEXT,
    PRIMARY KEY (service, type, id)
);

CREATE INDEX meanings_waiting ON meanings (service, type, id) WHERE vectors IS NULL;
