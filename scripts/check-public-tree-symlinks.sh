#!/bin/sh
set -eu

document_root=${1:-}
case "$document_root" in
    ''|'/')
        echo "Usage: $0 /absolute/path/to/litenote" >&2
        exit 2
        ;;
esac

if [ ! -d "$document_root" ]; then
    echo "LiteNote document root does not exist: $document_root" >&2
    exit 2
fi

failures=0
for relative_path in admin/assets themes plugins uploads
do
    public_path=$document_root/$relative_path
    if [ ! -e "$public_path" ] && [ ! -L "$public_path" ]; then
        continue
    fi
    first_link=$(find "$public_path" -type l -print -quit)
    if [ -n "$first_link" ]; then
        printf 'FAIL    public tree contains a symbolic link: %s\n' "$first_link" >&2
        failures=$((failures + 1))
    fi
done

if [ "$failures" -ne 0 ]; then
    echo "Public-tree safety check failed; refuse to start or reload the web server." >&2
    exit 1
fi

echo "Public-tree safety check passed: no symbolic links found."
