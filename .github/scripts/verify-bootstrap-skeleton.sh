#!/usr/bin/env bash
set -euo pipefail

# Only the current main skeleton may use this temporary validation.
# Any library implementation or test addition requires the full workflow.
expected=$'src/.gitkeep\ntests/.gitkeep'
actual="$(git ls-files -- src tests | grep -v '^tests/scripts/' | LC_ALL=C sort)"
if [[ "$actual" != "$expected" ]]; then
    printf '%s\n' 'The library skeleton has changed. Restore the full develop test workflow before releasing library code.' >&2
    exit 1
fi
if git ls-files -- ':(glob)tests/scripts/**/*.php' ':(glob)tests/scripts/*.php' | grep -q .; then
    printf '%s\n' 'PHP tests must use the full library test workflow.' >&2
    exit 1
fi
