# Security validation checklist

Record actual results and evidence after running the project in a Docker-enabled environment. Do not mark checks passed until executed.

## Configuration and startup
- [ ] `docker compose config` completes successfully.
- [ ] `docker compose up --build -d` completes successfully.
- [ ] `docker compose ps` shows both services healthy.
- [ ] Application loads at `http://localhost:8080`.
- [ ] A submitted suggestion appears in the table after redirect.

## Trivy scanning
- [ ] Install Trivy and record its version: `trivy --version`.
- [ ] Run filesystem scan: `trivy fs --scanners vuln,misconfig,secret --severity HIGH,CRITICAL .`.
- [ ] Build both images: `docker compose build`.
- [ ] Scan web image: `trivy image --severity HIGH,CRITICAL devsecops-nginx-php:1.0`.
- [ ] Scan database image: `trivy image --severity HIGH,CRITICAL devsecops-mariadb:10.11`.
- [ ] Review each HIGH/CRITICAL finding and record package, CVE, installed version, fixed version (if available), decision and evidence.
- [ ] Confirm the GitHub Actions workflow completes on a test push or pull request.
- [ ] Do not mark the scan as passed solely because the workflow file exists.

## Network and container hardening
- [ ] Database has no published host port.
- [ ] Web container has `no-new-privileges` enabled.
- [ ] Database container has `no-new-privileges` enabled.
- [ ] Web container has all Linux capabilities dropped.
- [ ] Review whether database capabilities can be safely dropped; currently no `cap_drop` is configured for this service.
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
