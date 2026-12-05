# DevSecOps Docker Container Security

A practical container-security lab based on a staff-suggestions application. The project uses Docker Compose to build and run two services: a MariaDB database and an Nginx + PHP-FPM web application.

## Project objectives

- Harden Docker container runtime configurations.
- Separate the web application and database services.
- Keep database access on a private Compose network.
- Scan source configuration and built container images with Trivy.
- Validate security controls using a repeatable checklist.

## Project structure

The Dockerfiles and application/configuration files are stored at the repository root:

```text
devsecops-docker-container-security/
├── .github/
│   └── workflows/
│       └── trivy-scan.yml
├── docker-compose.yml
├── Dockerfile.web
├── Dockerfile.db
├── nginx.conf
├── php.ini
├── www.conf
├── mysqld.cnf
├── entrypoint.sh
├── index.php
├── action.php
├── csvs23db.sql
├── custom.json
├── .env.example
├── security-controls.md
└── security-validation.md
```

## Architecture

```text
Browser
   |
   | HTTP :8080
   v
+-----------------------+
| Web container         |
| Nginx + PHP-FPM       |
| devsecops-nginx-php   |
+-----------------------+
   |
   | Private Compose network
   v
+-----------------------+
| Database container    |
| MariaDB               |
| devsecops-mariadb     |
+-----------------------+
   |
   v
Persistent Docker volume
```

## Implemented container controls

| Control | Current implementation |
|---|---|
| Service separation | Web and MariaDB run as separate containers. |
| Database exposure | MariaDB port 3306 is not published to the host. |
| Network | Both services communicate over a dedicated Compose bridge network. |
| Non-root web process | Web container runs as UID/GID 33:33. |
| Capability restriction | All Linux capabilities are dropped from the web container. The database container does not yet have `cap_drop: [ALL]`. |
| Privilege escalation | `no-new-privileges:true` is set for both containers. |
| Read-only filesystem | Web container uses a read-only root filesystem with temporary writable mounts. |
| Resource limits | CPU and memory limits are configured for both services. |
| Application protections | Prepared SQL statements, input validation, CSRF validation and HTML output encoding are used. |
| HTTP protections | Nginx security headers and hidden-file denial are configured. |
| PHP protections | PHP error display is disabled and errors are logged. |
| Secrets | Database credentials are supplied through environment variables from an untracked `.env` file. |

These are configuration-level observations. Complete the validation checklist before describing runtime controls as tested.

## Trivy security scanning

This repository includes a GitHub Actions workflow at `.github/workflows/trivy-scan.yml`.

The workflow runs on pushes and pull requests targeting `main`, and can also be started manually. It performs three types of checks:

1. **Filesystem scan:** scans the repository for vulnerabilities, misconfigurations and exposed secrets.
2. **Web image scan:** builds and scans `devsecops-nginx-php:1.0`.
3. **Database image scan:** builds and scans `devsecops-mariadb:10.11`.

The image scans report HIGH and CRITICAL vulnerabilities. The workflow fails when findings at those severities are detected. Unfixed vulnerabilities are ignored by this initial policy; review the scan report and revisit that policy for a production pipeline.

### Run Trivy locally

Install Trivy, then run these commands from the repository root:

```bash
# Scan repository files, IaC and secrets
trivy fs --scanners vuln,misconfig,secret --severity HIGH,CRITICAL .

# Build both images
docker compose build

# Scan the web application image
trivy image --severity HIGH,CRITICAL devsecops-nginx-php:1.0

# Scan the MariaDB image
trivy image --severity HIGH,CRITICAL devsecops-mariadb:10.11
```

A scan finding is not automatically proof of exploitability. Review the affected package, installed version, available fix, image context and application exposure before deciding how to remediate it.

## Requirements

- Docker Engine
- Docker Compose plugin (`docker compose`)
- Trivy (for local scanning)

## Run the application

1. Clone the repository and enter its directory.
2. Copy `.env.example` to `.env`.
3. Replace both example passwords with different strong random values. Never commit `.env`.
4. Validate and start the services:

   ```bash
   docker compose config
   docker compose up --build -d
   docker compose ps
   ```

5. Open [http://localhost:8080](http://localhost:8080).
6. Inspect logs with `docker compose logs -f`.
7. Stop the services with `docker compose down`.

To remove the database volume and all stored sample/submitted data, use `docker compose down -v`.

## Known limitations and audit findings

- The database container has `no-new-privileges:true`, but does not currently drop all Linux capabilities. Review and test a least-privilege capability set before adding it.
- The MariaDB application account is not restricted to SELECT/INSERT-only permissions in the current initialization configuration.
- `custom.json` uses an allow-by-default Seccomp policy and is not attached to the services. Do not enable it without workload testing and a stricter, justified profile.
- The SQL schema currently uses `latin1`; consider migrating the schema and application data to `utf8mb4` after testing.
- The Trivy workflow is configured to block HIGH and CRITICAL findings, but its first GitHub Actions run must complete before scan results can be reported.
- Image scanning detects known vulnerabilities; it does not replace runtime testing, penetration testing or manual configuration review.

## Validation status

Source configuration has been reviewed. Docker builds, live container tests and Trivy results have not been executed in this editing session. See `security-validation.md` and record actual outcomes and evidence before claiming that a control passed.

## References

- [Trivy documentation](https://trivy.dev/latest/)
- [Trivy GitHub Action](https://github.com/aquasecurity/trivy-action)
- [Docker security](https://docs.docker.com/engine/security/)
- [NIST SP 800-190: Application Container Security Guide](https://csrc.nist.gov/pubs/sp/800/190/final)

## Disclaimer

Educational portfolio project; not a production security certification.
