#!/usr/bin/env bash
#
# (Re)create the integration test database with
# database_schema/setup-database.sh: schema, base data, upgrades and sample
# data. Used by the Integration Tests workflow and for local runs.
#
# DESTRUCTIVE: drops and recreates the database named by LB_TEST_DB_NAME. To
# protect real data, the name must end in "_test".
#
# Environment variables:
#   LB_TEST_DB_HOST      Database host (default: 127.0.0.1)
#   LB_TEST_DB_PORT      Database port (default: 3306)
#   LB_TEST_DB_NAME      Database name, must end in "_test" (default: librebooking_test)
#   LB_TEST_DB_USER      Database user (required)
#   LB_TEST_DB_PASSWORD  Database password (default: empty)
#   LB_TEST_SAMPLE_DATA  SQL file loaded after the base data
#                        (default: database_schema/sample-data-utf8.sql)
#
# The user needs privileges to drop and create LB_TEST_DB_NAME and full access
# to it. Example local setup (as a MariaDB/MySQL admin):
#   CREATE USER 'lbtest'@'localhost' IDENTIFIED BY 'lbtest';
#   CREATE USER 'lbtest'@'127.0.0.1' IDENTIFIED BY 'lbtest';
#   GRANT ALL ON librebooking_test.* TO 'lbtest'@'localhost', 'lbtest'@'127.0.0.1';
#
# The web installer tests use a second database that this script does not
# touch (LB_TEST_INSTALL_DB_NAME, default librebooking_install_test). To run
# them, also grant:
#   GRANT ALL ON librebooking_install_test.* TO 'lbtest'@'localhost', 'lbtest'@'127.0.0.1';
#
# Usage:
#   LB_TEST_DB_USER=lbtest LB_TEST_DB_PASSWORD=lbtest tests/Integration/setup-test-database.sh

set -euo pipefail

db_host="${LB_TEST_DB_HOST:-127.0.0.1}"
db_port="${LB_TEST_DB_PORT:-3306}"
db_name="${LB_TEST_DB_NAME:-librebooking_test}"
db_user="${LB_TEST_DB_USER:?LB_TEST_DB_USER must be set}"
db_password="${LB_TEST_DB_PASSWORD:-}"

if [[ "${db_name}" != *_test ]]; then
    echo "ERROR: refusing to recreate database '${db_name}': the name must end in '_test'." >&2
    exit 1
fi

root_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
schema_dir="${root_dir}/database_schema"

# "set -e" stops this script when a step fails in there.
echo "Recreating database ${db_name} on ${db_host}:${db_port}"
DB_HOST="${db_host}" DB_PORT="${db_port}" DB_NAME="${db_name}" DB_USER="${db_user}" \
    DB_PASSWORD="${db_password}" bash "${schema_dir}/setup-database.sh" --yes \
    --sample-data-file="${LB_TEST_SAMPLE_DATA:-${schema_dir}/sample-data-utf8.sql}"

echo "Test database ${db_name} is ready."
