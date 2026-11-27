# Student_Retention_System

The database setup script does not create a default administrator account.
Provision the first admin with a securely generated password hash before logging in.

Database connection settings come from `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, and
`DB_NAME` when set. Railway's generated `MYSQLHOST`, `MYSQLPORT`, `MYSQLUSER`,
`MYSQLPASSWORD`, and `MYSQLDATABASE` variables are also supported. Without either set,
the app uses XAMPP defaults (`localhost`, port `3306`, user `root`, blank password,
database `retention_system`). Keep real credentials in environment variables, not source.