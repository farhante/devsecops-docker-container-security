# Security controls and design notes

This project uses a staff-suggestions application with Nginx/PHP-FPM and MariaDB. The repository is organized into separate service build contexts: `webserver/` and `dbserver/`. The root `docker-compose.yml` orchestrates both services.

## Repository layout and build contexts

- `webserver/Dockerfile` builds the Nginx + PHP-FPM application image using only files in `webserver/`.
- `dbserver/Dockerfile` builds the MariaDB image using the SQL initialization script and MariaDB configuration in `dbserver/`.
- `docker-compose.yml`, `.env.example`, and `custom.json` remain at the repository root.
- The Seccomp example is not mounted or enabled by Compose.

## Controls visible in the current configuration

- Separate MariaDB and web application containers and build contexts.
- Dedicated Compose bridge network; database port is not published to the host.
- Application credentials injected through `.env` variables, not embedded in PHP or Compose.
- MariaDB creates the application account using Compose environment variables.
- **Database privileges:** the standard MariaDB image initialization grants broad database-level privileges to the application account. A strict SELECT/INSERT-only account is not enforced.
- `no-new-privileges:true` for both containers.
- **Linux capabilities:** all capabilities are dropped from the web container. The database drops all capabilities and adds CHOWN, DAC_OVERRIDE, FOWNER, SETGID and SETUID. These added capabilities are not equivalent to a zero-capability container and require runtime validation.
- Read-only root filesystem for the web container with temporary runtime/session/log paths.
- CPU and memory limits.
- PHP display_errors disabled; PHP version exposure disabled.
- Prepared SQL statements and input length checks.
- CSRF token on suggestion submission.
- HTML output encoding to reduce stored XSS risk.
- Nginx security headers and hidden-file denial.
- MariaDB local infile disabled (as configured in the database image).

## Trivy scanning

The GitHub Actions workflow in `.github/workflows/trivy-scan.yml` performs:
- Repository filesystem scanning for vulnerabilities, misconfigurations and secrets.
- Vulnerability scanning of the built web application image.
- Vulnerability scanning of the built MariaDB image.

The Trivy steps currently use `exit-code: '0'`, so they generate reports but do not fail the workflow based on HIGH/CRITICAL findings. The startup smoke test remains a gate. Review every finding and establish a deliberate blocking policy only after reviewing the baseline.

## Seccomp profile

`custom.json` is retained at the repository root. It uses `SCMP_ACT_ALLOW` by default and returns errors for `mkdir`, `rmdir`, `chown`, `chmod` and `kill`. It is **not enabled in docker-compose.yml** because those calls may be needed by the database entrypoint or web runtime. Test a tailored profile in a disposable environment before enabling it.

## Source-code safety change

The original `action.php` included an obfuscated `eval(str_rot13(gzinflate(...)))` payload. That payload was not executed or copied into the final application. The visible suggestion-submission function was retained and rewritten with environment-based DB credentials, validation, prepared statements, CSRF validation and safe error handling.

## Important caveats

- A first-time MariaDB initialization uses the SQL schema file only when the data volume is empty. Existing volumes are not reinitialized automatically.
- The standard MariaDB image provisions the application user with broad database-level privileges. A strict SELECT/INSERT-only account is not enforced.
- A successful image build does not prove the containers start or the application works. Run the smoke tests and inspect logs after changes.
- This is an educational lab. Docker builds, runtime tests and Trivy scans must complete successfully before results are claimed.
