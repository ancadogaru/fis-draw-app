-- The application user: data rights on the draw database only, no DDL outside migrations.
-- Migrations run as the same user in the local stack; in production a separate migrator role runs them.
CREATE USER IF NOT EXISTS 'fis_app'@'%' IDENTIFIED BY 'fis_app_local';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, TRIGGER, CREATE VIEW ON fis_draw.* TO 'fis_app'@'%';
FLUSH PRIVILEGES;
