CREATE TABLE IF NOT EXISTS chs_units (
 id TEXT PRIMARY KEY, society_id TEXT NOT NULL REFERENCES chs_societies(id),
 wing TEXT NOT NULL COLLATE NOCASE CHECK(length(wing)<=40),
 flat_number TEXT NOT NULL COLLATE NOCASE CHECK(length(flat_number) BETWEEN 1 AND 40),
 unit_type TEXT NOT NULL CHECK(unit_type IN ('flat','shop','other')),
 area_sqft REAL CHECK(area_sqft IS NULL OR (area_sqft>0 AND area_sqft<=1000000)),
 status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active','inactive')),
 created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL,
 UNIQUE(society_id,wing,flat_number), UNIQUE(id,society_id)
);
CREATE TABLE IF NOT EXISTS chs_residents (
 id TEXT PRIMARY KEY, society_id TEXT NOT NULL REFERENCES chs_societies(id),
 name TEXT NOT NULL CHECK(length(name) BETWEEN 1 AND 120),
 phone TEXT NOT NULL DEFAULT '' CHECK(length(phone)<=32),
 email TEXT NOT NULL DEFAULT '' CHECK(length(email)<=254),
 status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active','inactive')),
 created_at INTEGER NOT NULL, updated_at INTEGER NOT NULL,
 UNIQUE(id,society_id)
);
CREATE INDEX IF NOT EXISTS chs_residents_society_name ON chs_residents(society_id,name COLLATE NOCASE,id);
CREATE TABLE IF NOT EXISTS chs_unit_residents (
 id TEXT PRIMARY KEY, society_id TEXT NOT NULL REFERENCES chs_societies(id),
 unit_id TEXT NOT NULL, resident_id TEXT NOT NULL,
 relationship TEXT NOT NULL CHECK(relationship IN ('owner','tenant','family','other')),
 lives_here INTEGER NOT NULL CHECK(lives_here IN (0,1)),
 started_at INTEGER NOT NULL, ended_at INTEGER,
 created_by TEXT NOT NULL REFERENCES chs_users(id), ended_by TEXT REFERENCES chs_users(id),
 CHECK((ended_at IS NULL AND ended_by IS NULL) OR (ended_at IS NOT NULL AND ended_at>=started_at AND ended_by IS NOT NULL)),
 FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id),
 FOREIGN KEY(resident_id,society_id) REFERENCES chs_residents(id,society_id)
);
CREATE UNIQUE INDEX IF NOT EXISTS chs_unit_residents_open ON chs_unit_residents(society_id,unit_id,resident_id) WHERE ended_at IS NULL;
CREATE INDEX IF NOT EXISTS chs_unit_residents_unit ON chs_unit_residents(society_id,unit_id,ended_at);
CREATE INDEX IF NOT EXISTS chs_unit_residents_resident ON chs_unit_residents(society_id,resident_id,ended_at);
CREATE TABLE IF NOT EXISTS chs_visit_units (
 visit_id TEXT PRIMARY KEY REFERENCES chs_visits(id), society_id TEXT NOT NULL REFERENCES chs_societies(id),
 unit_id TEXT NOT NULL,
 FOREIGN KEY(unit_id,society_id) REFERENCES chs_units(id,society_id)
);
CREATE INDEX IF NOT EXISTS chs_visit_units_unit ON chs_visit_units(society_id,unit_id);
