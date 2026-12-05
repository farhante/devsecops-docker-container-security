# DevSecOps Docker Container Security

A container-security lab based on the staff-suggestions application. The project uses a root-level Docker Compose file to build and run two services: a MariaDB database in `dbserver/` and an Nginx + PHP-FPM web application in `webserver/`.

## Docker Container Security Hardening Measures

The following table is a practical reference to important Docker hardening measures and their security benefits. It describes recommended practices; it does **not** imply that every measure is implemented or tested in this repository.

| # | Security hardening measure | Implementation / technology | Security benefit |
|---:|---|---|---|
| 1 | Run containers as non-root | Dockerfile `USER` | Limits the impact of a compromised application process. |
| 2 | Use trusted base images | Official and verified images | Reduces the risk of using untrusted or tampered images. |
| 3 | Use minimal base images | Slim, Alpine or Distroless images | Reduces unnecessary packages and attack surface. |
| 4 | Scan container images | Trivy, Grype, Docker Scout | Identifies known vulnerabilities in images and dependencies. |
| 5 | Pin image versions or digests | Version tags and SHA256 digests | Makes image selection more predictable and reproducible. |
| 6 | Drop unnecessary Linux capabilities | `cap_drop: [ALL]` | Restricts privileged kernel operations available to a container. |
| 7 | Prevent privilege escalation | `no-new-privileges:true` | Prevents processes from gaining additional privileges. |
| 8 | Use a read-only root filesystem | `read_only: true` | Prevents unauthorised changes to the container root filesystem. |
| 9 | Apply Seccomp profiles | Docker Seccomp | Restricts the system calls a container can make. |
| 10 | Enable AppArmor or SELinux | Mandatory Access Control | Adds restrictions on process and resource access. |
| 11 | Avoid privileged containers | Do not use `privileged: true` unnecessarily | Avoids granting broad host-related privileges. |
| 12 | Apply CPU and memory limits | Compose `cpus` and `mem_limit` | Helps prevent resource exhaustion and noisy-neighbour issues. |
| 13 | Isolate container networks | Dedicated Docker networks | Limits unnecessary communication between services. |
| 14 | Minimise published ports | Compose `ports` | Reduces externally reachable services. |
| 15 | Keep databases off public interfaces | Private application network | Reduces direct exposure of database services. |
| 16 | Protect application secrets | Docker Secrets or a secrets manager | Reduces accidental disclosure of passwords, tokens and keys. |
| 17 | Restrict Docker socket access | Protect `/var/run/docker.sock` | Helps prevent unauthorised control of the Docker daemon. |
| 18 | Secure persistent volumes | Ownership, permissions and access controls | Protects application and database data. |
| 19 | Remove unnecessary packages and tools | Dockerfile package minimisation | Reduces tools that could be abused after compromise. |
| 20 | Use multi-stage builds | Docker multi-stage builds | Keeps build-only tools out of runtime images. |
| 21 | Sign and verify images | Cosign | Helps verify image provenance and integrity. |
| 22 | Generate a software bill of materials | SBOM tools such as Syft | Improves visibility into image components and dependencies. |
| 23 | Monitor runtime activity | Falco or equivalent runtime detection | Helps identify suspicious processes and runtime behaviour. |
| 24 | Enable host and daemon auditing | Host audit and centralised logging | Supports accountability and incident investigation. |
| 25 | Patch Docker Engine and host OS | Regular security updates | Addresses known platform and host vulnerabilities. |
| 26 | Secure Docker daemon access | Least-privilege access; TLS for remote access | Reduces unauthorised container administration. |
| 27 | Integrate security into CI/CD | GitHub Actions and security scanners | Detects issues before images are released or deployed. |
| 28 | Validate container configurations | CIS Docker Benchmark and security testing | Helps identify insecure settings and verify hardening. |

### Security objectives

- **Least privilege:** Give each container only the permissions it needs.
- **Attack-surface reduction:** Remove unnecessary packages, services and exposed interfaces.
- **Isolation:** Restrict access between containers and the host.
- **Confidentiality:** Protect credentials and application data.
- **Integrity:** Protect images, configurations and runtime files.
- **Availability:** Limit resource consumption and reduce resource-exhaustion risks.
- **Monitoring:** Detect suspicious activity and configuration changes.

### Security references

- CIS Docker Benchmark
- NIST SP 800-190 — *Application Container Security Guide*
- OWASP Container Security guidance
- Docker Engine security documentation

> **Scope note:** This is a reference checklist of recommended hardening practices. Only controls explicitly configured in this repository should be described as implemented. Runtime controls should be tested before being reported as validated.

## Project structure

The repository is organised into a root-level Compose configuration and two service directories:

```text
devsecops-docker-container-security/
│
├── docker-compose.yml
├── custom.json
│
├── dbserver/
│   ├── Dockerfile
│   ├── mysqld.cnf
│   ├── entrypoint.sh
│   └── sqlconfig/
│       └── csvs23db.sql
│
└── webserver/
    ├── Dockerfile
    ├── webfiles/
    │   ├── index.php
    │   ├── action.php
    │   └── style.css
    └── configfiles/
        ├── nginx.conf
        ├── php.ini
        ├── www.conf
        ├── php-fpm.conf
        ├── docker-entrypoint.sh
        └── default.conf
```

### Directory and file purpose

| Path | Purpose |
|---|---|
| `docker-compose.yml` | Defines the database and webserver services, their build contexts, networking, volumes and runtime settings. |
| `custom.json` | Custom Docker Seccomp profile referenced by the Compose configuration. |
| `dbserver/Dockerfile` | Builds the MariaDB database image. |
| `dbserver/mysqld.cnf` | MariaDB server configuration. |
| `dbserver/entrypoint.sh` | Database initialisation script supplied with the project. |
| `dbserver/sqlconfig/csvs23db.sql` | SQL script used to initialise the application database and table. |
| `webserver/Dockerfile` | Builds the Nginx/PHP web application image. |
| `webserver/webfiles/` | Contains the PHP application pages and stylesheet. |
| `webserver/configfiles/` | Contains Nginx, PHP and PHP-FPM configuration and the web container entrypoint. |

## Architecture

```text
                    Browser
                       |
                    HTTP :80
                       |
                       v
              +------------------+
              |    webserver     |
              |  Nginx + PHP-FPM |
              |   webserver/     |
              +------------------+
                       |
                Docker network
                       |
                       v
              +------------------+
              |     database     |
              |      MariaDB     |
              |    dbserver/     |
              +------------------+
                       |
                       v
                data_set volume
```

Docker Compose is run from the repository root. It uses `./webserver` and `./dbserver` as separate build contexts.

## Requirements

- Docker Engine
- Docker Compose plugin (`docker compose`)

## Run

1. Clone the repository and enter its directory.
2. Copy `.env.example` to `.env`.
3. Replace both passwords with different strong random values. Never commit `.env`.
4. Validate and start:

   ```bash
   docker compose config
   docker compose up --build -d
   docker compose ps
   ```

5. Browse to `http://localhost`.
6. Inspect logs with `docker compose logs -f`.
7. Stop with `docker compose down`.

To remove the database volume and all stored sample/submitted data, use `docker compose down -v`.

## Important notes

- The project uses two containers: one Nginx/PHP-FPM web container and one MariaDB container.
- Database port 3306 is not published to the host.
- The original hardcoded credentials were replaced with environment variables.
- The original `action.php` contained an obfuscated `eval()` payload. It was not executed or retained; the visible suggestion submission behaviour was rewritten safely.
- `custom.json` blocks selected syscalls but allows all others by default. It is not attached by default because it may break initialization or runtime.
- MariaDB initialization scripts run only when the data directory is empty. Changing `.env` later does not automatically change an existing database user's password.
- The stock MariaDB initialization creates the app user with its normal database-level grants. This version does not enforce the original `SELECT`/`INSERT`-only intention. Implement and test a grant-reduction step before claiming least privilege for the database account.

## Validation status

Source syntax and configuration structure were statically checked when this ZIP was prepared. Docker image builds and live container tests were not run in this environment. Complete `security-validation.md` on a Docker-enabled machine before claiming runtime validation.

## Disclaimer

Educational portfolio project; not a production security certification.
