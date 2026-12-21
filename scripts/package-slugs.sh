#!/bin/sh
# Read the catalog's package slugs from the PACKAGES list in src/content.config.ts.
set -eu

script_dir=$(dirname "$0")
awk -v quote="'" '
    BEGIN { pattern = quote "[a-z0-9-]+" quote }
    /^export const PACKAGES[[:space:]]*=/ { inside = 1; next }
    inside && /^];/ { closed = 1; exit }
    inside && !/^[[:space:]]*\/\// {
        line = $0
        sub(/\/\/.*/, "", line)
        while (match(line, pattern)) {
            slugs[++count] = substr(line, RSTART + 1, RLENGTH - 2)
            line = substr(line, RSTART + RLENGTH)
        }
    }
    END {
        if (!closed || count == 0) {
            print "Could not read the package catalog." > "/dev/stderr"
            exit 1
        }
        for (i = 1; i <= count; i++) printf "%s ", slugs[i]
        print ""
    }
' "$script_dir/../src/content.config.ts"
