# Student_Retention_System

The database setup script does not create a default administrator account.
Provision the first admin with a securely generated password hash before logging in.

Database settings are isolated by runtime. XAMPP uses `LOCAL_DB_HOST`, `LOCAL_DB_PORT`,
`LOCAL_DB_USER`, `LOCAL_DB_PASS`, and `LOCAL_DB_NAME`; defaults are `localhost`, port
`3306`, user `root`, a blank password, and database `retention_system`. Railway is detected
through its `RAILWAY_ENVIRONMENT` variable and uses `DB_HOST`, `DB_PORT`, `DB_USER`,
`DB_PASS`, and `DB_NAME`, falling back to Railway's generated `MYSQLHOST`, `MYSQLPORT`,
`MYSQLUSER`, `MYSQLPASSWORD`, and `MYSQLDATABASE` variables. Railway settings are ignored
by XAMPP. Keep real credentials in environment variables, not source.