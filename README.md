# DevSecOps-Driven Docker Container Security and Hardening

A practical container-security lab based on a staff-suggestions application. Docker Compose builds and runs two separated services: a MariaDB database and an Nginx + PHP-FPM web application.

## Project objectives

- Harden Docker container runtime configurations.
- Separate the web application and database into dedicated build contexts.
- Keep database access on the Compose network, without publishing its port to the host.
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
├── docs/
│   └── PROJECT-GUIDE.md
├── docker-compose.yml
├── custom.json
├── .env.example
├── .gitignore
├── README.md
├── security-controls.md
└── security-validation.md
```

## Documentation

- [Detailed project guide](docs/PROJECT-GUIDE.md) — architecture, data flow, security-control purpose, implementation locations and verification commands.
- [Security controls and design notes](security-controls.md) — implementation details, caveats and scanning notes.
- [Security validation checklist and report](security-validation.md) — runtime test procedures, expected results and evidence record.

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

## Container hardening implementation and verification

This section explains how the controls are configured, why they matter, and how to inspect them at runtime. The commands below are intended to be run from the repository root after creating your local `.env` file and starting the Compose project.

### 1. Isolate the application and database

**Implementation**
- Compose runs the web application and MariaDB as separate services.
- Both services join the dedicated `my-net` bridge network.
- The database has no `ports` mapping, so port 3306 is not published on the host. The web application reaches it using the Compose service name `database`.
- The web service waits for the database healthcheck before starting.

**Why it matters:** Separating the database from the public-facing web service reduces direct exposure and keeps database traffic within the Compose network. The network is a bridge network with `internal: false`; it is not an isolated, egress-blocked network.

**Verify**
```bash
docker compose ps
docker compose port database 3306
docker network inspect "$(docker compose ps -q webserver | xargs docker inspect -f '{{range $name, $v := .NetworkSettings.Networks}}{{$name}}{{end}}')"
```
The `docker compose port database 3306` command should return no published host binding.

### 2. Run the web container as a non-root user

**Implementation:** The Compose service sets `user: "33:33"`, and the web image also declares `USER 33:33` in its Dockerfile. This is the `www-data` UID/GID in the image.

**Why it matters:** If the web process is compromised, it does not automatically have root privileges inside the container.

**Verify**
```bash
docker compose exec webserver id
```
The output should show UID 33 and GID 33.

### 3. Drop Linux capabilities and prevent privilege escalation

**Implementation**
- Web: `cap_drop: [ALL]`.
- Database: drops all capabilities, then adds `CHOWN`, `DAC_OVERRIDE`, `FOWNER`, `SETGID` and `SETUID` for the official MariaDB initialization and runtime requirements.
- Both services set `security_opt: no-new-privileges:true`.

**Why it matters:** Linux capabilities split root's privileges into smaller units. Dropping unnecessary capabilities reduces what a compromised process can do. `no-new-privileges` prevents processes from gaining additional privileges through mechanisms such as setuid executables.

**Verify**
```bash
docker inspect webserver --format 'User={{.Config.User}} SecurityOpt={{json .HostConfig.SecurityOpt}} CapDrop={{json .HostConfig.CapDrop}} CapAdd={{json .HostConfig.CapAdd}}'
docker inspect database --format 'User={{.Config.User}} SecurityOpt={{json .HostConfig.SecurityOpt}} CapDrop={{json .HostConfig.CapDrop}} CapAdd={{json .HostConfig.CapAdd}}'
```
The database intentionally retains five added capabilities; do not describe it as running with zero capabilities. Confirm runtime behavior when changing this list.

### 4. Make the web container filesystem read-only

**Implementation:** The web service sets `read_only: true`. Writable runtime locations are provided as temporary filesystems for `/tmp`, Nginx runtime/cache/log paths and PHP sessions. These tmpfs mounts use `noexec` and `nosuid` where configured.

**Why it matters:** A read-only root filesystem makes it harder for an attacker to modify application files or persist changes inside the container. Explicit temporary mounts provide only the write locations the service needs at runtime.

**Verify**
```bash
docker inspect webserver --format 'ReadonlyRootfs={{.HostConfig.ReadonlyRootfs}} Tmpfs={{json .HostConfig.Tmpfs}}'
```
Expected: `ReadonlyRootfs=true` and the listed temporary mounts.

### 5. Apply CPU and memory limits

**Implementation:** Compose limits the web container to 256 MB memory and 0.50 CPU, and the database container to 512 MB memory and 0.50 CPU.

**Why it matters:** Resource limits help reduce the impact of runaway processes or resource-exhaustion attacks. They do not replace application-level rate limiting or capacity planning.

**Verify**
```bash
docker inspect webserver database --format '{{.Name}} Memory={{.HostConfig.Memory}} NanoCpus={{.HostConfig.NanoCpus}}'
```

### 6. Restrict database access and privileges

**Implementation**
- MariaDB listens for service-to-service connections, while Compose does not publish port 3306 to the host.
- `local-infile=0` disables MariaDB's local infile capability.
- The application account's initialization script revokes broad grants and grants only `SELECT` and `INSERT` on the `suggestion` table.
- Database credentials are passed through environment variables populated from the untracked `.env` file; `.env.example` contains the template, not production secrets.

**Why it matters:** Limiting the application account reduces the database actions available if the web application is compromised. Keeping the database port unpublished reduces direct host-network exposure.

**Important:** The least-privilege grants are applied during first-time database initialization only. Existing persistent volumes are not automatically migrated.

**Verify connectivity and grants**
```bash
docker compose exec webserver php -r '$c=new mysqli(getenv("MYSQL_HOST"),getenv("MYSQL_USER"),getenv("MYSQL_PASSWORD"),getenv("MYSQL_DATABASE")); echo $c->connect_error ?: "Database connection OK";'
docker compose exec database mariadb -uroot -p -e "SHOW GRANTS FOR 'wwwclient23'@'%';"
```
Use the actual configured application username if you changed the default. Enter the database root password when prompted; do not put passwords directly in shell history.

### 7. Harden Nginx and PHP

**Implementation**
- Nginx adds security-related HTTP response headers and denies requests for hidden files.
- PHP disables displayed errors and version exposure; errors are logged instead of being shown to visitors.
- The web image installs only the application runtime dependencies needed by this lab and removes the default Nginx site.

**Why it matters:** Security headers provide browser-side protections, hidden-file denial helps prevent accidental exposure of dotfiles, and suppressing detailed errors reduces information leakage.

**Verify**
```bash
curl -sSI http://localhost:8080/
curl -i http://localhost:8080/.env
docker compose exec webserver php -i | grep -E 'expose_php|display_errors'
```
Confirm the response headers match `webserver/nginx.conf`, the hidden-file request is denied, and PHP reports `expose_php Off` and `display_errors Off`.

### 8. Protect application requests and data

**Implementation:** The PHP application uses prepared SQL statements, input validation and length checks, CSRF-token validation for suggestion submissions, and HTML output encoding when displaying stored content. The submission endpoint rejects unsupported request methods.

**Why it matters:** Prepared statements help prevent SQL injection; CSRF validation helps prevent unauthorized cross-site form submissions; output encoding helps prevent stored cross-site scripting; input validation enforces expected data constraints.

**Verify:** Submit a normal suggestion through the browser, then test invalid CSRF tokens and unsupported HTTP methods using the CI workflow or manual test cases documented in `security-validation.md`. Do not treat a successful page load alone as proof that these protections work.

### 9. Understand the Seccomp status

The repository contains `custom.json`, but it is **not attached to either Compose service**. Its default action is `SCMP_ACT_ALLOW`, with selected syscalls denied. It is an example for further experimentation, not an active container hardening control. Do not claim Seccomp enforcement in this project until a workload-specific profile is configured and tested.

### 10. Verify the effective runtime configuration

Run these checks after the services are healthy:

```bash
docker compose ps
docker inspect webserver database --format '{{.Name}} User={{.Config.User}} ReadonlyRootfs={{.HostConfig.ReadonlyRootfs}} SecurityOpt={{json .HostConfig.SecurityOpt}} CapDrop={{json .HostConfig.CapDrop}} CapAdd={{json .HostConfig.CapAdd}}'
docker compose logs --no-color --tail=100
```

Keep the output with your project evidence. Configuration in a Compose file is intended configuration; runtime inspection and functional tests provide evidence that the settings were applied.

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

The reorganized build contexts, images, and basic HTTP startup passed GitHub Actions. The expanded form-submission and least-privilege database checks were added afterwards; verify the newest [GitHub Actions run](https://github.com/farhante/devsecops-docker-container-security/actions) before claiming the complete end-to-end validation passed. The network-specific runtime checks and evidence record are documented in [security-validation.md](security-validation.md).

## References

- [Trivy documentation](https://trivy.dev/latest/)
- [Trivy GitHub Action](https://github.com/aquasecurity/trivy-action)
- [Docker security](https://docs.docker.com/engine/security/)
- [NIST SP 800-190: Application Container Security Guide](https://csrc.nist.gov/pubs/sp/800/190/final)

## Disclaimer

Educational portfolio project; not a production security certification.
