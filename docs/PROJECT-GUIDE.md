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
