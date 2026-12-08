#!/usr/bin/env bash
set -euo pipefail

# Only the current main skeleton may use this temporary validation.
# Freeze the entire manifest, not just its source directory convention:
# Composer can load package code through files, classmaps and other layouts.
# Any manifest, library implementation or PHP test change requires the full
# workflow. This is a bootstrap-only assertion, not a general security boundary.
expected_manifest='1f8408ea2bb73ab3b17133e9d139275e019325f3'
if [[ ! -f composer.json || -L composer.json ]]; then
    printf '%s\n' 'The bootstrap Composer manifest must be a regular file.' >&2
    exit 1
fi
actual_manifest="$(git hash-object --no-filters -- composer.json)"
if [[ "$actual_manifest" != "$expected_manifest" ]]; then
    printf '%s\n' 'The Composer manifest has changed. Restore the full develop test workflow before releasing library code.' >&2
    exit 1
fi

expected=$'src/.gitkeep\ntests/.gitkeep'
actual="$(git ls-files -- src tests ':(exclude)tests/scripts/**' | LC_ALL=C sort)"
if [[ "$actual" != "$expected" ]]; then
    printf '%s\n' 'The library skeleton has changed. Restore the full develop test workflow before releasing library code.' >&2
    exit 1
fi

# Do not use grep -q in a pipe: an early exit can give Git SIGPIPE and
# cause pipefail to turn a successful match into a false condition.
php_tests="$(git ls-files -- ':(glob,icase)tests/scripts/**/*.php' ':(glob,icase)tests/scripts/*.php')"
if [[ -n "$php_tests" ]]; then
    printf '%s\n' 'PHP tests must use the full library test workflow.' >&2
    exit 1
fi
