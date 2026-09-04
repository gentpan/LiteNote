#!/bin/sh
set -eu

base_url=${1:-}
if [ -z "$base_url" ]; then
    echo "Usage: $0 https://www.example.com [/absolute/path/to/litenote]" >&2
    exit 2
fi
base_url=${base_url%/}
document_root=${2:-}

curl_bin=${CURL_BIN:-curl}
if ! command -v "$curl_bin" >/dev/null 2>&1; then
    echo "curl is required (or set CURL_BIN to its absolute path)." >&2
    exit 2
fi

headers_file=$(mktemp "${TMPDIR:-/tmp}/litenote-security-headers.XXXXXX")
body_file=$(mktemp "${TMPDIR:-/tmp}/litenote-security-body.XXXXXX")
cleanup() {
    rm -f "$headers_file" "$body_file"
}
trap cleanup EXIT HUP INT TERM

request_status() {
    "$curl_bin" \
        --path-as-is \
        --silent \
        --show-error \
        --output /dev/null \
        --write-out '%{http_code}' \
        --connect-timeout 5 \
        --max-time 15 \
        "$base_url$1"
}

failures=0

if [ -n "$document_root" ]; then
    script_dir=$(CDPATH= cd -- "$(dirname -- "$0")" && pwd)
    if ! "$script_dir/check-public-tree-symlinks.sh" "$document_root"; then
        failures=$((failures + 1))
    fi
fi

assert_public() {
    path=$1
    expected_type=$2
    expected_marker=$3
    status=$("$curl_bin" \
        --path-as-is \
        --silent \
        --show-error \
        --location \
        --max-redirs 3 \
        --dump-header "$headers_file" \
        --output "$body_file" \
        --write-out '%{http_code}' \
        --connect-timeout 5 \
        --max-time 15 \
        "$base_url$path") || status=000
    case "$status" in
        2??)
            ;;
        *)
            printf 'FAIL    %-48s %s (expected final 2xx)\n' "$path" "$status" >&2
            failures=$((failures + 1))
            return
            ;;
    esac

    if LC_ALL=C grep -a -q '<?php' "$body_file"; then
        printf 'FAIL    %-48s %s (PHP source code exposed)\n' "$path" "$status" >&2
        failures=$((failures + 1))
        return
    fi

    content_type=$(awk 'tolower($0) ~ /^content-type:/ { value=$0 } END { sub(/^[^:]*:[[:space:]]*/, "", value); sub(/\r$/, "", value); print tolower(value) }' "$headers_file")
    case "$content_type" in
        "$expected_type"*) ;;
        *)
            printf 'FAIL    %-48s %s (unexpected Content-Type: %s)\n' "$path" "$status" "$content_type" >&2
            failures=$((failures + 1))
            return
            ;;
    esac

    if ! LC_ALL=C grep -a -E -i -q "$expected_marker" "$body_file"; then
        printf 'FAIL    %-48s %s (expected response marker missing)\n' "$path" "$status" >&2
        failures=$((failures + 1))
        return
    fi

    printf 'PUBLIC  %-48s %s\n' "$path" "$status"
}

assert_blocked() {
    path=$1
    status=$(request_status "$path") || status=000
    case "$status" in
        4??)
            printf 'BLOCKED %-48s %s\n' "$path" "$status"
            ;;
        *)
            printf 'FAIL    %-48s %s (expected 4xx)\n' "$path" "$status" >&2
            failures=$((failures + 1))
            ;;
    esac
}

# A normal page and a known static asset must remain reachable.
assert_public '/' 'text/html' '<(!doctype|html)[ >]'
assert_public '/admin/assets/img/litenote-logo.svg' 'image/svg+xml' '<svg[ >]'

# Secrets, runtime data, source, metadata, and direct PHP execution.
for path in \
    '/.env' \
    '/.env.example' \
    '/.git/config' \
    '/runtime/storage/database.sqlite' \
    '/runtime/storage/.initial-admin-password' \
    '/runtime/storage/imports/ul_posts.json' \
    '/core/app/bootstrap.php' \
    '/config.php' \
    '/index.php' \
    '/admin/index.php' \
    '/themes/ember/index.php' \
    '/themes/ember/theme.json' \
    '/plugins/x/plugin.json' \
    '/Caddyfile' \
    '/composer.json' \
    '/runtime%2fstorage/database.sqlite' \
    '/themes/%252e%252e/runtime/storage/imports/ul_posts.json' \
    '/%2eenv' \
    '/%252eenv'
do
    assert_blocked "$path"
done

if [ "$failures" -ne 0 ]; then
    printf '\nSecurity check failed: %s path(s) had an unexpected status.\n' "$failures" >&2
    exit 1
fi

printf '\nSecurity check passed: private paths are not downloadable.\n'
