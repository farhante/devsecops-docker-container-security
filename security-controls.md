# Security controls and design notes

This project is based on a staff-suggestions application using Nginx/PHP-FPM and MariaDB.

## Controls visible in the current configuration

- Separate MariaDB and web application containers.
- Dedicated Compose bridge network; database port is not published to the host.
- Application credentials injected through `.env` variables, not embedded in PHP or Compose.
- MariaDB creates the application account using Compose environment variables.
- **Database privileges:** the standard MariaDB image initialization grants broad database-level privileges to the application account. A strict SELECT/INSERT-only account is not enforced.
- `no-new-privileges:true` for both containers.
- **Linux capabilities:** all capabilities are dropped from the web container. The database container currently has no `cap_drop` setting.
- Read-only root filesystem for the web container with temporary runtime/session/log paths.
- CPU and memory limits.
- PHP display_errors disabled; PHP version exposure disabled.
- Prepared SQL statements and input length checks.
- CSRF token on suggestion submission.
- HTML output encoding to reduce stored XSS risk.
- Nginx security headers and hidden-file denial.
- MariaDB local infile disabled.

## Trivy scanning

The GitHub Actions workflow in `.github/workflows/trivy-scan.yml` performs:
- Repository filesystem scanning for vulnerabilities, misconfigurations and secrets.
- Vulnerability scanning of the built web application image.
- Vulnerability scanning of the built MariaDB image.

The initial CI policy fails for HIGH and CRITICAL findings and ignores unfixed vulnerabilities. Review this policy and every finding in context. A configured scan is not evidence that the scans have passed; retain the workflow run and reports as validation evidence.

## Seccomp profile

`custom.json` is retained from the supplied project. It uses `SCMP_ACT_ALLOW` by default and returns errors for `mkdir`, `rmdir`, `chown`, `chmod` and `kill`. It is **not enabled in docker-compose.yml** because those calls may be needed by the database entrypoint or web runtime. Test a tailored profile in a disposable environment before enabling it.

## Source-code safety change

The original `action.php` included an obfuscated `eval(str_rot13(gzinflate(...)))` payload. That payload was not executed or copied into the final application. The visible suggestion-submission function has been retained and rewritten with environment-based DB credentials, validation, prepared statements, CSRF validation and safe error handling.

## Important caveats

- A first-time MariaDB initialization uses the SQL schema file only when the data volume is empty. Existing volumes are not reinitialized automatically.
- The standard MariaDB image provisions the application user with broad database-level privileges. A strict SELECT/INSERT-only account is not enforced.
- This is an educational lab. Docker builds, runtime tests and Trivy scans must be executed in a Docker-enabled environment before results are claimed.
