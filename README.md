# DevSecOps Docker Container Security

A container-security lab based on the supplied staff-suggestions application. It retains the original Nginx + PHP-FPM web tier and MariaDB database design, while placing every project file in the repository root for straightforward GitHub web upload.

## Architecture

```text
Browser
  | http://localhost:8080
  v
Nginx + PHP-FPM web container
  | Compose bridge network
  v
MariaDB container
  |
  v
Persistent named volume
```

## Files

- `Dockerfile.web` — builds the Nginx + PHP-FPM web container.
- `Dockerfile.db` — builds the MariaDB image and copies the original schema.
- `docker-compose.yml` — defines both services, networking, resource limits, and hardening.
- `index.php`, `action.php`, `style.css` — original staff-suggestions application, with security fixes.
- `csvs23db.sql` — original suggestion table and sample rows; account creation statements were removed so credentials are not hardcoded in SQL.
- `nginx.conf`, `www.conf`, `php.ini` — Nginx/PHP-FPM configuration.
- `entrypoint.sh` — starts PHP-FPM and Nginx in the web container.
- `mysqld.cnf` — MariaDB server configuration.
- `custom.json` — original experimental Seccomp deny-list, retained but not enabled by default.
- `.env.example` — environment-variable template.
- `security-controls.md` and `security-validation.md` — control notes and validation checklist.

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

5. Browse to `http://localhost:8080`.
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
