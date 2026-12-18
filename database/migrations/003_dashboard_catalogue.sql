-- Catalogue categories and customer dashboard announcement/WhatsApp settings support.
-- Data plans are grouped into categories (Daily, Weekly, Monthly, Awoof, General, or custom).

ALTER TABLE data_plans ADD COLUMN category TEXT NOT NULL DEFAULT 'General';

-- Backfill sensible categories for plans already synced before this migration.
UPDATE data_plans
SET category = CASE
    WHEN UPPER(plan_type) LIKE '%AWOOF%' OR UPPER(plan_name) LIKE '%AWOOF%' THEN 'Awoof'
    WHEN UPPER(validity) LIKE '%WEEK%' OR UPPER(REPLACE(validity, ' ', '')) LIKE '%7DAY%' THEN 'Weekly'
    WHEN UPPER(validity) LIKE '%MONTH%' OR UPPER(REPLACE(validity, ' ', '')) LIKE '%30DAY%' OR UPPER(REPLACE(validity, ' ', '')) LIKE '%31DAY%' OR UPPER(REPLACE(validity, ' ', '')) LIKE '%28DAY%' OR UPPER(REPLACE(validity, ' ', '')) LIKE '%29DAY%' THEN 'Monthly'
    WHEN UPPER(validity) LIKE '%DAY%' OR UPPER(validity) LIKE '%24H%' THEN 'Daily'
    ELSE 'General'
END
WHERE category = 'General';

CREATE INDEX IF NOT EXISTS idx_plans_category ON data_plans(category);
