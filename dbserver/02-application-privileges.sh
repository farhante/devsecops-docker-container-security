# This file is sourced by the official MariaDB entrypoint during first-time initialization.
# docker_process_sql is provided by the upstream entrypoint.
: "${MARIADB_USER:?MARIADB_USER must be set}"
: "${MARIADB_DATABASE:?MARIADB_DATABASE must be set}"

docker_process_sql <<-EOSQL
  REVOKE ALL PRIVILEGES, GRANT OPTION FROM '${MARIADB_USER}'@'%';
  GRANT SELECT, INSERT ON \`${MARIADB_DATABASE}\`.suggestion TO '${MARIADB_USER}'@'%';
  FLUSH PRIVILEGES;
EOSQL
