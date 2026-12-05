# Security controls and design notes

This project is based on the supplied staff-suggestions application and its Nginx/PHP-FPM + MariaDB design.

## Controls in the supplied final configuration

- Separate MariaDB and web application containers.
- Dedicated Compose bridge network; database port is not published to the host.
- Application credentials injected through `.env` variables, not embedded in PHP or Compose.
- MariaDB creates the application account using Compose environment variables.
- Database account privileges are limited to the privileges supported by the MariaDB image's initialization mechanism only if explicitly configured. **The current standard `MARIADB_USER` initialization grants broad database-level privileges; review and reduce them after first initialization if least-privilege is required.**
- `no-new-privileges:true` for both containers.
- All Linux capabilities dropped from both services.
- Read-only root filesystem for the web container with temporary runtime/session/log paths.
- CPU and memory limits.
- PHP display_errors disabled; PHP version exposure disabled.
- Prepared SQL statements and input length checks.
- CSRF token on suggestion submission.
- HTML output encoding to reduce stored XSS risk.
- Nginx security headers and hidden-file denial.
- MariaDB local infile disabled.

## Seccomp profile

`custom.json` is retained from the supplied project. It uses `SCMP_ACT_ALLOW` by default and returns errors for `mkdir`, `rmdir`, `chown`, `chmod`, and `kill`. It is **not enabled in docker-compose.yml by default** because those calls may be needed by the database entrypoint or web runtime. Test a tailored profile in a disposable environment before enabling it.

## Source-code safety change

The original `action.php` included an obfuscated `eval(str_rot13(gzinflate(...)))` payload. That payload was not executed or copied into the final application. The visible suggestion-submission function has been retained and rewritten with environment-based DB credentials, validation, prepared statements, CSRF validation, and safe error handling.

## Important caveats

- A first-time MariaDB initialization uses the SQL schema file only when the data volume is empty. Existing volumes are not reinitialized automatically.
- The standard MariaDB image provisions the application user with its normal database-level privileges. A strict `SELECT`/`INSERT`-only account is not enforced in this version and requires a tested grant-reduction initialization step.
- This is an educational lab. It has not been runtime-tested in this environment because Docker is unavailable.
