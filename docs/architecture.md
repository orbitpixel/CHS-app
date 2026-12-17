# PHP/MySQL architecture

Apache serves public PHP routes and bundled static CSS/JS. app/ contains boot, PDO schema initialization, authentication, access policy, module operations and server-rendered escaped views. config/ stores private settings. PHP sessions use HTTP-only, SameSite Strict cookies, CSRF tokens and ID regeneration on login. Database-backed IP throttling limits login attempts.

InnoDB stores users, societies, memberships, membership roles, login attempts, visits, staff, units, residents, current/historical assignments and visit-to-unit links. All module data is society-scoped; composite foreign keys protect linked records. Transactions guard new visitor links and assignment/archive concurrency. A generated unique key prevents two active assignments per unit/resident. MySQL timestamps are seconds for visits and assignments, rendered in the society time zone.

The application uses numeric MySQL IDs and PHP password_hash for password storage. Database imports and production deployment are separate operations.
