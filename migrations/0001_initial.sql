CREATE TABLE IF NOT EXISTS chs_installation (
 id INTEGER PRIMARY KEY CHECK(id=1), application_name TEXT NOT NULL, installed_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS chs_users (
 id TEXT PRIMARY KEY, email TEXT NOT NULL UNIQUE COLLATE NOCASE, password_hash TEXT NOT NULL,
 is_platform_admin INTEGER NOT NULL DEFAULT 0 CHECK(is_platform_admin IN (0,1)), active INTEGER NOT NULL DEFAULT 1 CHECK(active IN (0,1)),
 created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS chs_societies (
 id TEXT PRIMARY KEY, name TEXT NOT NULL, slug TEXT NOT NULL UNIQUE, timezone TEXT NOT NULL, currency TEXT NOT NULL,
 status TEXT NOT NULL DEFAULT 'active' CHECK(status IN ('active','suspended','archived')), created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS chs_memberships (
 id TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES chs_users(id), society_id TEXT NOT NULL REFERENCES chs_societies(id),
 status TEXT NOT NULL DEFAULT 'pending' CHECK(status IN ('active','pending','inactive')), UNIQUE(user_id,society_id)
);
CREATE TABLE IF NOT EXISTS chs_membership_roles (
 membership_id TEXT NOT NULL REFERENCES chs_memberships(id), role TEXT NOT NULL CHECK(role IN ('society_admin','treasurer','committee','resident','security','maintenance')),
 PRIMARY KEY(membership_id,role)
);
CREATE TABLE IF NOT EXISTS chs_sessions (
 token_hash TEXT PRIMARY KEY, user_id TEXT NOT NULL REFERENCES chs_users(id), expires_at INTEGER NOT NULL, society_id TEXT REFERENCES chs_societies(id)
);
CREATE INDEX IF NOT EXISTS chs_session_expiry ON chs_sessions(expires_at);
CREATE TABLE IF NOT EXISTS chs_login_attempts (
 attempt_key TEXT PRIMARY KEY, window_start INTEGER NOT NULL, attempts INTEGER NOT NULL
);
CREATE INDEX IF NOT EXISTS chs_attempt_expiry ON chs_login_attempts(window_start);
