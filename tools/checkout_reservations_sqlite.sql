-- Synthetic SQLite test fixture. Not an application migration.
CREATE TABLE care360_checkout_reservations (
    order_reference TEXT COLLATE BINARY NOT NULL PRIMARY KEY,
    attempt_reference TEXT COLLATE BINARY NOT NULL UNIQUE,
    owner_id INTEGER NOT NULL CHECK (owner_id > 0),
    processor TEXT COLLATE BINARY NOT NULL,
    amount_minor INTEGER NOT NULL CHECK (amount_minor > 0),
    currency TEXT COLLATE BINARY NOT NULL,
    receipt_reference TEXT COLLATE BINARY NULL,
    UNIQUE (processor, receipt_reference)
);
