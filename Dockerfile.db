FROM mariadb:10.11

COPY csvs23db.sql /docker-entrypoint-initdb.d/01-csvs23db.sql
COPY mysqld.cnf /etc/mysql/conf.d/zz-project.cnf
