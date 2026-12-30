#!/bin/sh
set -eu

psql -v ON_ERROR_STOP=1 -U postgres -d postgres \
  -v clave_app="$CLAVE_APP" -v clave_dueno="$CLAVE_DUENO" <<'SQL'
CREATE ROLE cartacloud_dueno LOGIN NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE PASSWORD :'clave_dueno';
CREATE ROLE cartacloud_app LOGIN NOSUPERUSER NOBYPASSRLS NOCREATEDB NOCREATEROLE PASSWORD :'clave_app';

CREATE DATABASE cartacloud OWNER cartacloud_dueno;
CREATE DATABASE cartacloud_pruebas OWNER cartacloud_dueno;

REVOKE CONNECT ON DATABASE cartacloud, cartacloud_pruebas FROM PUBLIC;
GRANT CONNECT ON DATABASE cartacloud, cartacloud_pruebas TO cartacloud_app;
SQL
