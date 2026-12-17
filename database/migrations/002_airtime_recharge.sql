-- Airtime recharge (GladTidings /api/topup/) support.
-- Recharge face value is stored separately from the discounted amount charged to the wallet.

ALTER TABLE orders ADD COLUMN face_value_kobo INTEGER NULL;

CREATE TABLE IF NOT EXISTS airtime_networks (
    network_id INTEGER PRIMARY KEY,
    network_name TEXT NOT NULL,
    api_percent REAL NOT NULL DEFAULT 0,
    raw_json TEXT,
    last_synced_at TEXT,
    created_at TEXT NOT NULL,
    updated_at TEXT NOT NULL
);

-- Verified public values from GET https://www.gladtidingsdata.com/api/services/ (airtime_percentages).
-- api_percent is the estimated provider cost rate (e.g. 97 => merchant cost is 97% of face value).
INSERT OR IGNORE INTO airtime_networks (network_id, network_name, api_percent, raw_json, last_synced_at, created_at, updated_at) VALUES
    (1, 'MTN', 97.0, NULL, NULL, datetime('now'), datetime('now')),
    (2, 'GLO', 90.0, NULL, NULL, datetime('now'), datetime('now')),
    (3, 'AIRTEL', 98.0, NULL, NULL, datetime('now'), datetime('now')),
    (6, '9MOBILE', 96.5, NULL, NULL, datetime('now'), datetime('now'));
