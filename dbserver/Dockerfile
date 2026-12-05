FROM mariadb:10.11

# Keep the official entrypoint's root startup: it initializes/chowns the data volume,
# then drops privileges to the mysql account for the database server.
COPY csvs23db.sql /docker-entrypoint-initdb.d/01-csvs23db.sql
# This non-executable .sh is sourced by the official entrypoint after the schema import.
COPY 02-application-privileges.sh /docker-entrypoint-initdb.d/02-application-privileges.sh
COPY mysqld.cnf /etc/mysql/conf.d/zz-project.cnf
