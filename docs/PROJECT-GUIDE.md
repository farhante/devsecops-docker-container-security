# DevSecOps Docker Container Security and Hardening — Project Guide

## Introduction

This project is a hands-on container-security lab built around a staff-suggestions web application. Docker Compose builds and runs two services: an Nginx + PHP-FPM web application and a MariaDB 10.11 database.

The objective is to demonstrate defence in depth across the application, web server, database, container runtime and CI/CD pipeline. The project includes request validation, CSRF protection, prepared SQL statements, output encoding, Nginx/PHP hardening, non-root execution, Linux capability restrictions, a read-only web filesystem, resource limits, database least privilege, health checks and Trivy scanning in GitHub Actions.

The goal is not merely to containerize an application. It is to reduce the attack surface, limit the impact of compromise, verify security settings with repeatable tests, and integrate security checks into the delivery workflow.

## Architecture and data flow

1. A user opens the application through a browser and sends HTTP traffic to host port 8080.
2. Docker publishes host port 8080 to port 8080 in the web container.
3. Nginx receives the request and forwards PHP requests to PHP-FPM over localhost inside the web container.
4. PHP application logic validates input and CSRF tokens, uses prepared SQL statements, and encodes output before rendering it.
5. The application connects to MariaDB using the Compose service name `database` over the dedicated Compose bridge network.
6. MariaDB reads and writes data in the named Docker volume `data_set`.

The database port 3306 is not published to the host. The Compose network is a bridge network with `internal: false`; it is not an egress-isolated network.

## Control 1 — Docker network isolation and database exposure

### What the control is intended to achieve

The web application and database run in separate containers and communicate over a dedicated user-defined Docker bridge network named `my-net`. The web service publishes port 8080 to the host so a browser can reach the application. The database service has no `ports` mapping, so MariaDB port 3306 is not published as a host port.

This reduces direct database exposure from the host network. It does not make the database unreachable from the web container: the application requires that connection, and a compromised web container could still attempt to connect to MariaDB using available credentials.

### Actual configuration reviewed

The following is a shortened extract of the current `docker-compose.yml`; it illustrates the relevant settings and is not a replacement for the complete file:

```yaml
services:
  database:
    # ...
    networks:
      - my-net
    # No "ports" mapping is configured for MariaDB.

  webserver:
    # ...
    ports:
      - "8080:8080"
    networks:
      - my-net
    environment:
      MYSQL_HOST: database

networks:
  my-net:
    driver: bridge
    internal: false
```

Configuration observations from the repository:

| Setting | Current value | Meaning |
|---|---|---|
| Web host-to-container port mapping | `8080:8080` | Publishes the web application on host port 8080 and forwards it to container port 8080 |
| Database published port | None | MariaDB port 3306 is not published to a host port by Compose |
| Network name in Compose | `my-net` | Dedicated user-defined network (Compose may prefix the actual Docker network name with the project name) |
| Network driver | `bridge` | Provides container connectivity on a Docker bridge network |
| Internal network flag | `false` | The network is not configured as an internal, egress-isolated network |
| Database hostname used by web | `database` | Compose service-name DNS allows the web container to resolve the database service |

### How container-to-container communication works

The PHP application reads `MYSQL_HOST=database` from its environment. Docker's embedded DNS resolves the Compose service name `database` to the database container's address on the shared network. PHP then connects to MariaDB on TCP port 3306.

Do not use `localhost` as the database hostname from the web container: inside that container, `localhost` refers to the web container itself, not the separate MariaDB container.

The traffic path is:

```text
Browser
  |
  | HTTP to host port 8080
  v
Docker host port mapping (8080 -> web container port 8080)
  |
  v
webserver container (Nginx + PHP-FPM)
  |
  | Docker bridge network; DNS name "database"; TCP 3306
  v
database container (MariaDB 10.11)
  |
  v
named volume: data_set
```

### Security benefit and limitation

The database has no published host port, reducing direct access through the Docker host's published-port interface. Both services are attached to the same bridge network, so the web application can reach MariaDB. This is required functionality, not a network boundary between those two services.

Because `internal: false` is configured, do not describe `my-net` as an egress-blocked or fully isolated network. Containers may have external connectivity depending on host routing and Docker configuration. A future hardening iteration could evaluate a separate internal backend network, but that design must preserve required DNS, update, monitoring and other operational dependencies.

### Runtime validation commands

Run these commands from the repository root after creating a local `.env` file and starting the stack:

```bash
# Validate Compose configuration and start services
docker compose config -q
docker compose up -d
docker compose ps

# Check whether Compose publishes the database port.
# Expected: no host binding/output because database has no ports mapping.
docker compose port database 3306

# Display the Docker network(s) attached to the web container.
docker inspect webserver --format '{{range $name, $value := .NetworkSettings.Networks}}{{$name}}{{" "}}{{end}}'

# Display the Docker network(s) attached to the database container.
docker inspect database --format '{{range $name, $value := .NetworkSettings.Networks}}{{$name}}{{" "}}{{end}}'

# Verify service-name resolution from inside the web container.
docker compose exec webserver php -r 'echo gethostbyname(getenv("MYSQL_HOST")), PHP_EOL;'

# Verify actual application-to-database connectivity from the web container.
docker compose exec webserver php -r '$c=new mysqli(getenv("MYSQL_HOST"),getenv("MYSQL_USER"),getenv("MYSQL_PASSWORD"),getenv("MYSQL_DATABASE")); echo $c->connect_error ?: "Database connection successful", PHP_EOL;'
```

Expected observations:
- `docker compose ps` shows both services running; wait for health checks to become healthy.
- `docker compose port database 3306` returns no published host binding.
- Both containers show the same Compose-created network name (often prefixed with the project name).
- The PHP DNS check returns an IP address rather than the literal hostname `database`.
- The PHP database test prints `Database connection successful`.

The PHP connectivity check validates the required web-to-database path; it does not prove that the database is inaccessible to every other possible network peer. Do not run these commands against a production system without authorization.

## Security controls: purpose, location and verification

| Control | Why it exists | Where configured | Verification |
|---|---|---|---|
| Service separation and database port protection | Reduces direct exposure of the database | `docker-compose.yml` | `docker compose port database 3306` should show no published host binding |
| Non-root web process | Limits privileges available to a compromised web process | `webserver/Dockerfile` and Compose `user: "33:33"` | `docker compose exec webserver id` |
| Linux capability restriction | Removes unnecessary kernel privileges | `docker-compose.yml` | `docker inspect webserver --format '{{json .HostConfig.CapDrop}}'` |
| no-new-privileges | Prevents privilege gain through mechanisms such as setuid executables | Compose `security_opt` | `docker inspect webserver --format '{{json .HostConfig.SecurityOpt}}'` |
| Read-only web filesystem | Makes modification of container image files harder after compromise | Compose `read_only` and `tmpfs` | `docker inspect webserver --format '{{.HostConfig.ReadonlyRootfs}}'` |
| CPU and memory limits | Helps contain resource exhaustion | `docker-compose.yml` | `docker inspect webserver database --format '{{.Name}} {{.HostConfig.Memory}} {{.HostConfig.NanoCpus}}'` |
| Database least privilege | Limits what the application account can do in the database | `dbserver/02-application-privileges.sh` | `docker compose exec database mariadb -uroot -p -e "SHOW GRANTS FOR 'wwwclient23'@'%';"` |
| Nginx security headers and hidden-file denial | Adds browser protections and reduces accidental file disclosure | `webserver/nginx.conf` | `curl -sSI http://localhost:8080/` and `curl -i http://localhost:8080/.env` |
| PHP hardening | Reduces information leakage and unsafe PHP behavior | `webserver/php.ini` and `webserver/www.conf` | `docker compose exec webserver php -i | grep -E 'expose_php|display_errors|allow_url_include'` |
| SQL injection protection | Keeps user input separate from SQL instructions | `webserver/action.php` | Review prepared statements and test normal/invalid submissions |
| CSRF protection | Rejects form submissions without a valid anti-CSRF token | `webserver/index.php` and `webserver/action.php` | Submit a request with an invalid token; expect rejection |
| XSS protection | Encodes untrusted content before it is rendered as HTML | `webserver/index.php` | Submit markup-like text and confirm it is displayed as text |
| Vulnerability and configuration scanning | Identifies known image vulnerabilities and repository misconfigurations | `.github/workflows/trivy-scan.yml` | Review the Trivy reports uploaded by GitHub Actions |

## Important implementation caveats

- The custom `custom.json` Seccomp profile exists in the repository but is not attached to the Compose services. Do not claim that this custom profile is active.
- The Compose bridge network is not configured with `internal: true`, so do not describe it as egress-isolated.
- The database least-privilege initialization script runs on first initialization of an empty database volume. Existing volumes are not automatically migrated.
- The Trivy workflow currently uses `exit-code: '0'`, so findings are reported but HIGH/CRITICAL findings alone do not fail the workflow. A green workflow is not proof that images are vulnerability-free.
- The MariaDB image previously had reported HIGH/CRITICAL findings in its bundled `gosu` utility. Re-scan the current image and review findings before making claims about its status.

## Useful runtime checks

Run from the repository root after configuring `.env` and starting the stack:

```bash
docker compose config -q
docker compose build
docker compose up -d
docker compose ps

# Effective identity
docker compose exec webserver id

# Container runtime security settings
docker inspect webserver --format 'User={{.Config.User}} Readonly={{.HostConfig.ReadonlyRootfs}} CapDrop={{json .HostConfig.CapDrop}} SecurityOpt={{json .HostConfig.SecurityOpt}}'

# Published database port (should show no host mapping)
docker compose port database 3306

# HTTP headers and hidden-file protection
curl -sSI http://localhost:8080/
curl -i http://localhost:8080/.env

# Logs
docker compose logs --tail=100
```

## CI/CD and Trivy

The GitHub Actions workflow builds the web and database images, starts the services, runs smoke tests, scans the filesystem and images with Trivy, and uploads JSON reports as workflow artifacts. Review the latest workflow run and its reports. The current non-blocking Trivy exit-code setting means findings need to be reviewed separately.

## Repository files

- `docker-compose.yml`: service orchestration, networking, volumes and runtime controls.
- `webserver/Dockerfile`: web image build and non-root identity.
- `webserver/nginx.conf`: Nginx listener, proxying and HTTP security settings.
- `webserver/php.ini` and `webserver/www.conf`: PHP runtime and PHP-FPM configuration.
- `webserver/index.php` and `webserver/action.php`: application display and submission logic.
- `dbserver/Dockerfile`, `dbserver/csvs23db.sql`, `dbserver/02-application-privileges.sh`: database image, schema and application grants.
- `.github/workflows/trivy-scan.yml`: automated build, smoke test and scanning workflow.
- `security-controls.md` and `security-validation.md`: supporting control and validation notes.

## Disclaimer

Educational portfolio project; not a production security certification. Configuration inspection, functional tests, vulnerability scanning and a production security assessment are different forms of evidence and should not be treated as interchangeable.
