#!/bin/bash
#
# Create a fresh LibreBooking database: the baseline, every upgrade and,
# optionally, sample data.
#
# DESTRUCTIVE: drops and recreates the database named by DB_NAME.
#
# The script only needs the files of this directory, and works with either
# the "mariadb" or the "mysql" client. Run it with --help for the options
# and the environment variables.

set -euo pipefail

usage() {
    cat <<'EOF'
Usage: setup-database.sh [--yes] [--sample-data=none|small|large]
       setup-database.sh [--yes] --sample-data-file=FILE

Create a fresh LibreBooking database: the baseline, every upgrade and,
optionally, sample data. Any existing database of the same name is erased.

With no options the script asks for confirmation and about sample data.

Options:
  -y, --yes             Do not ask anything. No sample data is loaded unless
                        --sample-data or --sample-data-file is given.
  --sample-data=CHOICE  Do not ask about sample data. CHOICE is one of:
                          none   no sample data
                          small  2 users, 2 resources
                          large  small, plus 20 users and 150 resources
  --sample-data-file=FILE
                        Do not ask about sample data, and load the SQL file
                        FILE in its place. Not with --sample-data.
  -h, --help            Show this help.

Environment variables:
  DB_NAME      Database name (default: librebooking)
  DB_HOST      Database host (default: the local socket; 127.0.0.1 when
               DB_PORT is set)
  DB_PORT      Database port; when set, the connection uses TCP, also for
               the host "localhost" (default: the default of the client)
  DB_USER      Database user (default: root)
  DB_PASSWORD  Database password; empty means no password (default: not set,
               which leaves a MYSQL_PWD of the caller in effect)

A password in an option file of the client, such as ~/.my.cnf, takes
precedence over DB_PASSWORD.

The user needs the privileges to drop and create the database.

Example of an unattended run:
  DB_HOST=127.0.0.1 DB_PORT=3306 DB_USER=root DB_PASSWORD=secret \
      database_schema/setup-database.sh --yes
EOF
}

usage_error() {
    echo "ERROR: $1" >&2
    echo "Run '$0 --help' for the usage." >&2
    exit 2
}

# An empty value is refused too: it is not the same as leaving the option out.
set_sample_data() {
    case "$1" in
        none | small | large)
            sample_data="$1"
            ;;
        *)
            usage_error "--sample-data must be none, small or large, not '$1'."
            ;;
    esac
}

set_sample_data_file() {
    if [[ -z "$1" ]]; then
        usage_error "--sample-data-file needs a file name."
    fi
    sample_data_file="$1"
}

assume_yes=false
sample_data=''
sample_data_file=''
while (($# > 0)); do
    case "$1" in
        -y | --yes)
            assume_yes=true
            ;;
        --sample-data=*)
            set_sample_data "${1#*=}"
            ;;
        --sample-data)
            if (($# < 2)); then
                usage_error "--sample-data needs a value."
            fi
            set_sample_data "$2"
            shift
            ;;
        --sample-data-file=*)
            set_sample_data_file "${1#*=}"
            ;;
        --sample-data-file)
            if (($# < 2)); then
                usage_error "--sample-data-file needs a file name."
            fi
            set_sample_data_file "$2"
            shift
            ;;
        -h | --help)
            usage
            exit 0
            ;;
        *)
            usage_error "unknown argument '$1'."
            ;;
    esac
    shift
done

if [[ -n "${sample_data}" && -n "${sample_data_file}" ]]; then
    usage_error "--sample-data and --sample-data-file cannot be used together."
fi

# The file takes the place of the sample data of this directory.
if [[ -n "${sample_data_file}" || "${assume_yes}" == true ]] && [[ -z "${sample_data}" ]]; then
    sample_data=none
fi

schema_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
db_name="${DB_NAME:-librebooking}"
db_host="${DB_HOST:-}"
db_port="${DB_PORT:-}"
db_user="${DB_USER:-root}"

if [[ ! "${db_name}" =~ ^[A-Za-z0-9_]+$ ]]; then
    echo "ERROR: database name '${db_name}' may only contain letters, digits and underscores." >&2
    exit 1
fi

if command -v mariadb >/dev/null 2>&1; then
    mysql_client=mariadb
elif command -v mysql >/dev/null 2>&1; then
    mysql_client=mysql
else
    echo "ERROR: neither the 'mariadb' nor the 'mysql' client was found." >&2
    exit 1
fi

if [[ -n "${db_port}" && -z "${db_host}" ]]; then
    db_host=127.0.0.1
fi

# "--skip-force": with "force" set in an option file, the client would carry
# on after a statement that fails, and exit with a zero status.
client_args=(--skip-force --user="${db_user}")
if [[ -n "${db_host}" ]]; then
    client_args+=(--host="${db_host}")
fi
# For the host "localhost" the client would otherwise use the local socket,
# ignore the port, and reach another server.
if [[ -n "${db_port}" ]]; then
    client_args+=(--port="${db_port}" --protocol=TCP)
fi

# Pass the password via the environment so it doesn't appear in the process
# list. An empty DB_PASSWORD means no password; when it is not set at all, a
# MYSQL_PWD of the caller is left as it is.
if [[ -n "${DB_PASSWORD+set}" ]]; then
    export MYSQL_PWD="${DB_PASSWORD}"
fi

db() {
    "${mysql_client}" "${client_args[@]}" "$@"
}

# Run one SQL file. The client stops at the first statement that fails, and
# "set -e" stops the script.
load() {
    db "${db_name}" <"${schema_dir}/$1"
}

# Listed before the database is dropped, and not in the process substitution
# of a loop: a failure in there would not stop the script.
upgrade_versions="$(find "${schema_dir}/upgrades/" -mindepth 1 -maxdepth 1 -type d -printf '%f\n' | sort -V)"
if [[ -z "${upgrade_versions}" ]]; then
    echo "ERROR: no upgrade was found in ${schema_dir}/upgrades/." >&2
    exit 1
fi

# Every file is checked before the database is dropped. The sample data only
# when it was chosen with an option: a later answer comes after the drop.
sql_files=("${schema_dir}/create-schema.sql" "${schema_dir}/create-data.sql")
while IFS= read -r version; do
    sql_files+=("${schema_dir}/upgrades/${version}/schema.sql" "${schema_dir}/upgrades/${version}/data.sql")
done <<<"${upgrade_versions}"
if [[ "${sample_data}" == small || "${sample_data}" == large ]]; then
    sql_files+=("${schema_dir}/sample-data-utf8.sql")
fi
if [[ "${sample_data}" == large ]]; then
    sql_files+=("${schema_dir}/sample-data-large-utf8.sql")
fi
if [[ -n "${sample_data_file}" ]]; then
    sql_files+=("${sample_data_file}")
fi
for file in "${sql_files[@]}"; do
    if [[ ! -f "${file}" || ! -r "${file}" ]]; then
        echo "ERROR: ${file} is not a readable file." >&2
        exit 1
    fi
done

if [[ "${assume_yes}" != true ]]; then
    read -rp "Proceed and erase any existing database called ${db_name} [y/N] " answer
    if [[ ! "${answer}" =~ ^[Yy] ]]; then
        echo "Not proceeding"
        exit 1
    fi
fi

echo "Erasing any existing database called ${db_name}"
db --execute="DROP DATABASE IF EXISTS \`${db_name}\`; CREATE DATABASE \`${db_name}\`;"

# Create the baseline: the tables and the initial data of schema version 2.8
echo "Create the base schema"
load create-schema.sql

echo "Loading initial data"
load create-data.sql

# In ascending version order, the schema of each version before its data.
while IFS= read -r version; do
    for file in schema.sql data.sql; do
        echo "Applying upgrades/${version}/${file}"
        load "upgrades/${version}/${file}"
    done
done <<<"${upgrade_versions}"

if [[ -z "${sample_data}" ]]; then
    sample_data=none
    read -rp "Load sample data? (2 users, 2 resources) [y/N] " answer
    if [[ "${answer}" =~ ^[Yy] ]]; then
        sample_data=small
        read -rp "Also load large sample data? (20 users, 150 resources) [y/N] " answer
        if [[ "${answer}" =~ ^[Yy] ]]; then
            sample_data=large
        fi
    fi
fi

if [[ "${sample_data}" != none ]]; then
    echo "Loading sample data: sample-data-utf8.sql"
    load sample-data-utf8.sql
fi

if [[ "${sample_data}" == large ]]; then
    echo "Loading large sample data: sample-data-large-utf8.sql"
    load sample-data-large-utf8.sql
fi

if [[ -n "${sample_data_file}" ]]; then
    echo "Loading sample data: ${sample_data_file}"
    db "${db_name}" <"${sample_data_file}"
fi

echo "Database setup complete."
