# Security Validation Report — Control 1: Docker Network Isolation

## Report purpose

This report documents the repository configuration review and the repeatable runtime tests for the Docker network and database-exposure control. It is intended to be completed with actual command output from a Docker-enabled host (for example, Kali Linux).

**Evidence status:** The Compose configuration was inspected in the GitHub repository. Runtime commands in this report have not been executed on the user's Kali host in this documentation update. Therefore, runtime outcomes are recorded as **Not run — evidence required**, not as passed.

## Scope

Files reviewed:
- `docker-compose.yml`
- `docs/PROJECT-GUIDE.md`
- `security-validation.md`

Services:
- `webserver`: Nginx + PHP-FPM, host port mapping `8080:8080`
- `database`: MariaDB 10.11, no Compose `ports` mapping
- Compose network: `my-net`, driver `bridge`, `internal: false`

## Configuration review

| Review item | Observed repository configuration | Review result |
|---|---|---|
| Web application port | `8080:8080` | Configured as intended for browser access |
| Database port publication | No `ports` entry under `database` | Pass — no Compose host-port publication configured |
| Shared network | Both services attach to `my-net` | Pass — required service-to-service network is configured |
| Network driver | `bridge` | Pass — user-defined bridge network configured |
| Network internal flag | `internal: false` | Limitation — network is not egress-isolated |
| Database hostname | Web environment sets `MYSQL_HOST: database` | Pass — Compose service-name discovery is intended |
| Database reachability | Web and database share a network | Expected — web-to-database connectivity is allowed by design |

**Configuration review conclusion:** The Compose file does not publish MariaDB port 3306 to the Docker host, and both services share the intended bridge network. This is a configuration review, not proof of effective runtime behavior or a full network penetration test.

## Runtime validation procedure

Run from the repository root on a Docker-enabled host. Ensure the local `.env` file is configured and do not share its contents or expose passwords in terminal screenshots.

### Test 1 — Compose configuration

```bash
docker compose config -q
```

Expected: command exits successfully with no configuration error.

### Test 2 — Service status and health

```bash
docker compose up -d
docker compose ps
```

Expected: both `webserver` and `database` are running; wait until the health status is healthy where health checks are configured.

### Test 3 — Database host-port publication

```bash
docker compose port database 3306
```

Expected: no published host binding is returned because the database service has no `ports` mapping.

Interpretation: this verifies Compose's published-port configuration. It does not prove that MariaDB cannot be reached from other containers on an attached network or through every possible host-level route.

### Test 4 — Confirm both services share a Docker network

```bash
docker inspect webserver --format '{{range $name, $value := .NetworkSettings.Networks}}{{$name}}{{" "}}{{end}}'
docker inspect database --format '{{range $name, $value := .NetworkSettings.Networks}}{{$name}}{{" "}}{{end}}'
```

Expected: both commands display the same Compose-created network name. Compose may prefix the configured network name with the project name.

### Test 5 — Resolve the database service name from the web container

```bash
docker compose exec webserver php -r 'echo gethostbyname(getenv("MYSQL_HOST")), PHP_EOL;'
```

Expected: an IP address for the database container is printed. If the output is the literal hostname `database`, investigate service DNS and network membership.

### Test 6 — Verify application-to-database connectivity

```bash
docker compose exec webserver php -r '$c=new mysqli(getenv("MYSQL_HOST"),getenv("MYSQL_USER"),getenv("MYSQL_PASSWORD"),getenv("MYSQL_DATABASE")); echo $c->connect_error ?: "Database connection successful", PHP_EOL;'
```

Expected: `Database connection successful`.

This validates the required connection from the web container to MariaDB. It does not prove that a compromised web container cannot access the database; that access is intentionally required by the application.

### Test 7 — Browser-facing web service

```bash
curl --fail --show-error --head http://localhost:8080/
```

Expected: a successful HTTP response from the web application. If this test fails, inspect `docker compose ps` and `docker compose logs --tail=100`.

## Results record

Complete this table only after running the tests. Paste sanitized command output or attach screenshots as evidence; never include secrets.

| Test | Expected result | Actual result | Status |
|---|---|---|---|
| Compose config validation | No configuration error | Not run — evidence required | Pending |
| Service health | Both services healthy | Not run — evidence required | Pending |
| Database port publication | No host binding | Not run — evidence required | Pending |
| Shared network membership | Same network name | Not run — evidence required | Pending |
| Docker DNS resolution | Database IP address returned | Not run — evidence required | Pending |
| PHP-to-MariaDB connectivity | Connection successful | Not run — evidence required | Pending |
| HTTP application response | Successful HTTP response | Not run — evidence required | Pending |

## Findings, limitations and recommended next steps

1. **No host-published database port:** Confirmed in the inspected Compose source because the database service has no `ports` mapping.
2. **Shared web/database network:** Confirmed in the inspected Compose source because both services join `my-net`.
3. **Not a fully isolated network:** The configured `internal: false` setting means this network is not configured as an internal egress-isolated network.
4. **Compromised web container risk:** A compromised web container can attempt to reach MariaDB because the application requires network connectivity to it. Database least-privilege credentials and application hardening are additional controls, not a replacement for network segmentation.
5. **Runtime evidence outstanding:** Execute the seven tests above and update the results table with actual outputs, date, host environment and evidence references.
6. **Future hardening:** Consider a multi-network design (for example, a front-end network for web ingress and a backend network shared only by web and database). Evaluate operational dependencies and validate the resulting configuration before adopting it. Do not claim this future design is currently implemented.

## Evidence to retain

- Sanitized output of `docker compose ps`.
- Output of `docker compose port database 3306`.
- Network membership output for both containers.
- Database DNS resolution and PHP connectivity output.
- HTTP response headers/status (without cookies or secrets).
- Date, Docker Engine version, Docker Compose version and host OS used for testing.

## Overall status

**Configuration review:** Completed against the committed `docker-compose.yml`.

**Runtime validation:** Pending — commands must be executed on a Docker-enabled host and evidence added.

**Security conclusion:** The repository configures the database without a published host port and permits required web-to-database communication over a shared user-defined bridge network. This is a useful exposure-reduction control, but it is not complete network isolation and has not yet been runtime-validated in this report.
