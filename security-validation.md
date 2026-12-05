# Security validation checklist

Record actual results and evidence after running the project in a Docker-enabled environment. Do not mark checks passed until executed.

## Configuration and startup
- [ ] `docker compose config` completes successfully.
- [ ] `docker compose up --build -d` completes successfully.
- [ ] `docker compose ps` shows both services healthy.
- [ ] Application loads at `http://localhost:8080`.
- [ ] A submitted suggestion appears in the table after redirect.

## Network and container hardening
- [ ] Database has no published host port.
- [ ] Web container has `no-new-privileges` enabled.
- [ ] Database container has `no-new-privileges` enabled.
- [ ] Both containers have all Linux capabilities dropped.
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
Capture Compose output, container inspection for security options/capabilities, application screenshots, relevant logs, and test outcomes.
