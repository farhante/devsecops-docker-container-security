# DevSecOps-Driven Docker Container Security and Hardening

A practical container-security lab based on a staff-suggestions application. Docker Compose builds and runs two separated services: a MariaDB database and an Nginx + PHP-FPM web application.

## Project objectives

- Harden Docker container runtime configurations.
- Separate the web application and database into dedicated build contexts.
- Keep database access on the internal Compose network, without publishing its port to the host.
- Scan source configuration and built container images with Trivy.
- Validate security controls using repeatable tests.

## Project structure

The repository is organized by service. Each service folder contains its own Dockerfile and only the files needed to build that image. The Compose file, environment template, Seccomp example and documentation remain at the repository root.

```text
devsecops-docker-container-security/
├── .github/
│   └── workflows/
│       └── trivy-scan.yml
├── dbserver/
│   ├── Dockerfile
│   ├── csvs23db.sql
│   └── mysqld.cnf
├── webserver/
│   ├── Dockerfile
│   ├── entrypoint.sh
│   ├── index.php
│   ├── action.php
│   ├── style.css
│   ├── nginx.conf
│   ├── php.ini
│   └── www.conf
├── docker-compose.yml
├── custom.json
├── .env.example
├── .gitignore
├── README.md
├── security-controls.md
└── security-validation.md
```

## Architecture

```text
Browser
   |
   | HTTP :8080
   v
+----------------------------+
| webserver/                 |
| Nginx + PHP-FPM            |
| devsecops-nginx-php:1.0    |
+----------------------------+
   |
   | Dedicated Compose bridge network
   v
+----------------------------+
| dbserver/                  |
| MariaDB 10.11              |
| devsecops-mariadb:10.11    |
+----------------------------+
   |
   v
Persistent Docker volume
```

The Compose file uses `./webserver` and `./dbserver` as separate build contexts. This means each Dockerfile can copy files using paths relative to its own service folder. The `custom.json` Seccomp example stays at the repository root and is not currently attached to either service.

## Implemented container controls

| Control | Current configuration |
|---|---|
| Service separation | Web and MariaDB run in separate containers and separate build contexts. |
| Database exposure | MariaDB port 3306 is not published to the host. |
| Network | Both services communicate over a dedicated Compose bridge network. |
| Non-root web process | Web container runs as UID/GID 33:33. |
| Capability restriction | All Linux capabilities are dropped from the web container. The database drops all by default and adds CHOWN, DAC_OVERRIDE, FOWNER, SETGID and SETUID. |
| Privilege escalation | `no-new-privileges:true` is set for both containers. |
| Read-only filesystem | Web container uses a read-only root filesystem with temporary writable mounts. |
| Resource limits | CPU and memory limits are configured for both services. |
| Application protections | Prepared SQL statements, input validation, CSRF validation and HTML output encoding are implemented in the application source. |
| HTTP protections | Nginx security headers and hidden-file denial are configured. |
| PHP protections | PHP error display is disabled and errors are logged. |
| Secrets | Database credentials are supplied through environment variables from an untracked `.env` file. |

These are configuration/source observations, not a claim that every runtime control has passed validation.

## Trivy security scanning

The workflow at `.github/workflows/trivy-scan.yml` runs on pushes and pull requests targeting `main`, and can also be started manually. It builds both images, runs a container startup/HTTP smoke test, then runs:

1. **Filesystem scan:** vulnerabilities, misconfigurations and secrets in the repository.
2. **Web image scan:** `devsecops-nginx-php:1.0`.
3. **Database image scan:** `devsecops-mariadb:10.11`.

The current Trivy steps use `exit-code: '0'`: they generate reports for review but do **not** fail the workflow solely because HIGH or CRITICAL findings exist. The latest inspected report for the earlier image build contained 26 HIGH/CRITICAL Go standard-library findings attributed by Trivy to the `gosu` binary bundled in the MariaDB base image; the web image had no HIGH/CRITICAL findings in that report. Treat these as unresolved pending upstream package/image remediation and re-scan the latest commit. Do not describe the database image as vulnerability-free. The container smoke test can fail the job. Review the reports and decide on a documented vulnerability gate before treating this as a blocking security pipeline.

### Run Trivy locally

Run these commands from the repository root:

```bash
# Validate Compose paths and configuration
docker compose config

# Build both images using their service-specific folders
docker compose build

# Start and test the application
docker compose up -d --wait
curl --fail --show-error http://localhost:8080/
docker compose ps

# Scan repository files, IaC and secrets
trivy fs --scanners vuln,misconfig,secret --severity HIGH,CRITICAL .

# Scan the built images
trivy image --severity HIGH,CRITICAL devsecops-nginx-php:1.0
trivy image --severity HIGH,CRITICAL devsecops-mariadb:10.11

# Stop services (retains the database volume)
docker compose down
```

A scan finding is not automatically proof of exploitability. Review the affected package, installed version, available fix, image context and application exposure before deciding how to remediate it.

## Requirements

- Docker Engine
- Docker Compose plugin (`docker compose`)
- Trivy (for local scanning)

## Run the application

1. Clone the repository and enter its root directory.
2. Copy `.env.example` to `.env`.
3. Replace both example passwords with different strong random values. Never commit `.env`.
4. Validate the Compose configuration and build/start the services:

   ```bash
   docker compose config
   docker compose up --build -d
   docker compose ps
   ```

5. Open [http://localhost:8080](http://localhost:8080).
6. Inspect logs with `docker compose logs -f`.
7. Stop the services with `docker compose down`.

To remove the database volume and all stored sample/submitted data, use `docker compose down -v`.

## Known limitations and audit notes

- The application account's least-privilege grants are applied only during first-time database initialization. Existing volumes created before this change must be migrated/recreated deliberately; do not delete production data to apply it.
- `custom.json` uses an allow-by-default Seccomp policy and is not attached to the services. Do not enable it without workload testing and a stricter, justified profile.
- The fresh-install SQL schema now creates the suggestion table with `utf8mb4` / `utf8mb4_unicode_ci`. Existing volumes retain their previous schema until migrated.
- Trivy reports findings but does not currently block the workflow on HIGH/CRITICAL results.
- Image scanning detects known vulnerabilities; it does not replace runtime testing, penetration testing or manual configuration review.

## Validation status

The reorganized build contexts, images, and basic HTTP startup passed GitHub Actions. The expanded form-submission and least-privilege database checks were added afterwards; verify the newest [GitHub Actions run](https://github.com/farhante/devsecops-docker-container-security/actions) before claiming the complete end-to-end validation passed.

## References

- [Trivy documentation](https://trivy.dev/latest/)
- [Trivy GitHub Action](https://github.com/aquasecurity/trivy-action)
- [Docker security](https://docs.docker.com/engine/security/)
- [NIST SP 800-190: Application Container Security Guide](https://csrc.nist.gov/pubs/sp/800/190/final)

## Disclaimer

Educational portfolio project; not a production security certification.
