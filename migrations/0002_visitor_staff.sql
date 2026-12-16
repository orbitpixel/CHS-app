CREATE TABLE IF NOT EXISTS chs_visits (
 id TEXT PRIMARY KEY, society_id TEXT NOT NULL REFERENCES chs_societies(id),
 visitor_name TEXT NOT NULL CHECK(length(visitor_name) BETWEEN 1 AND 120),
 phone TEXT NOT NULL DEFAULT '' CHECK(length(phone)<=32),
 destination TEXT NOT NULL CHECK(length(destination) BETWEEN 1 AND 100),
 purpose TEXT NOT NULL CHECK(purpose IN ('guest','delivery','service','other')),
 checked_in_at INTEGER NOT NULL, checked_in_by TEXT NOT NULL REFERENCES chs_users(id),
 checked_out_at INTEGER, checked_out_by TEXT REFERENCES chs_users(id),
 CHECK((checked_out_at IS NULL AND checked_out_by IS NULL) OR
       (checked_out_at >= checked_in_at AND checked_out_by IS NOT NULL))
);
CREATE INDEX IF NOT EXISTS chs_visits_society_time ON chs_visits(society_id, checked_in_at DESC, id);
CREATE INDEX IF NOT EXISTS chs_visits_society_open ON chs_visits(society_id, checked_out_at);
CREATE TABLE IF NOT EXISTS chs_staff (
 id TEXT PRIMARY KEY, society_id TEXT NOT NULL REFERENCES chs_societies(id),
 name TEXT NOT NULL CHECK(length(name) BETWEEN 1 AND 120),
 phone TEXT NOT NULL DEFAULT '' CHECK(length(phone)<=32),
 staff_role TEXT NOT NULL CHECK(staff_role IN ('security','maintenance')),
 shift TEXT NOT NULL DEFAULT '' CHECK(length(shift)<=80),
 status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active','inactive')),
 created_at INTEGER NOT NULL, created_by TEXT NOT NULL REFERENCES chs_users(id),
 updated_at INTEGER NOT NULL, updated_by TEXT NOT NULL REFERENCES chs_users(id)
);
CREATE INDEX IF NOT EXISTS chs_staff_society_name ON chs_staff(society_id, name COLLATE NOCASE, id);
CREATE INDEX IF NOT EXISTS chs_staff_society_status ON chs_staff(society_id, status);
