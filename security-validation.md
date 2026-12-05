# Security validation checklist

Record actual results and evidence after running the project in a Docker-enabled environment. Do not mark checks passed until executed against the reorganized repository.

## Repository structure and configuration
- [ ] Root contains `docker-compose.yml`, `.env.example`, `.gitignore`, `custom.json` and documentation.
- [ ] `dbserver/` contains its Dockerfile, SQL initialization script and MariaDB configuration.
- [ ] `webserver/` contains its Dockerfile, entrypoint, PHP application and Nginx/PHP configuration.
- [ ] `docker compose config` resolves both build contexts successfully.
- [ ] `docker compose build --no-cache` builds both images successfully.

## Configuration and startup
- [ ] `docker compose up --build -d --wait` completes successfully.
- [ ] `docker compose ps` shows both services healthy.
- [ ] Application loads at `http://localhost:8080`.
- [ ] A submitted suggestion appears in the table after redirect.
- [ ] CI verifies a valid CSRF-protected POST returns 303 and the new row is displayed.
- [ ] CI verifies an invalid CSRF token returns 403 and a GET to `action.php` returns 405.
- [ ] The app DB user can SELECT and INSERT on `suggestion` but cannot UPDATE, DELETE, CREATE or GRANT.
- [ ] On failure, inspect `docker compose ps -a` and `docker compose logs --no-color`.

## Trivy scanning
- [ ] Install Trivy and record its version: `trivy --version`.
- [ ] Run filesystem scan: `trivy fs --scanners vuln,misconfig,secret --severity HIGH,CRITICAL .`.
- [ ] Scan web image: `trivy image --severity HIGH,CRITICAL devsecops-nginx-php:1.0`.
- [ ] Scan database image: `trivy image --severity HIGH,CRITICAL devsecops-mariadb:10.11`.
- [ ] Review each HIGH/CRITICAL finding and record package, CVE, installed version, fixed version (if available), decision and evidence.
- [ ] Specifically track the 26 Go standard-library findings Trivy attributed to MariaDB's bundled `gosu` in the 2026-12-05 report; verify current upstream fixed image/package availability and rescan.
- [ ] Confirm the latest GitHub Actions run completes after the database grant, schema, and end-to-end test changes.
- [ ] Remember: the current workflow generates Trivy reports but does not fail solely for HIGH/CRITICAL findings.

## Network and container hardening
- [ ] Database has no published host port.
- [ ] Web container has `no-new-privileges` enabled.
- [ ] Database container has `no-new-privileges` enabled.
- [ ] Web container has all Linux capabilities dropped.
- [ ] Database has all capabilities dropped and only the configured five capabilities added; verify required runtime behavior.
- [ ] Web container root filesystem is read-only.
- [ ] CPU and memory limits are visible in runtime inspection.
- [ ] Database is reachable from the web container over the Compose network.

## Application checks
- [ ] Empty and oversized form values are rejected.
- [ ] Non-POST requests to `action.php` are rejected.
- [ ] Missing/invalid CSRF token is rejected.
- [ ] SQL metacharacters are handled as data, not executable SQL.
- [ ] Stored HTML/script payload is displayed as text, not executed.
- [ ] Database failures do not reveal credentials or stack traces to visitors.

## Seccomp
- [ ] Do not attach `custom.json` to the production-like services without testing.
- [ ] In a disposable test container, verify the five denied syscalls and record impact.
- [ ] Build a workload-specific profile before enabling it.

## Evidence to retain

Capture Compose output, container inspection for security options/capabilities, Trivy reports, GitHub Actions run URL, application screenshots and relevant logs.
