#!/usr/bin/env bash
set -euo pipefail

# Run from a repository checkout; package an explicit commit, never its working tree.
if [[ $# -ne 2 ]]; then
    echo 'Usage: bash .github/scripts/create-composer-archive.sh <commit-or-tag> <output-directory>' >&2
    exit 2
fi

repo=$(git rev-parse --show-toplevel)
commit=$(git -C "$repo" rev-parse --verify --end-of-options "$1^{commit}")
output_dir=$(cd -- "$2" && pwd -P)
output="$output_dir/composer-package.tar"
if [[ -e "$output" || -L "$output" ]]; then
    echo 'Refusing to overwrite an existing package' >&2
    exit 1
fi

# Keep the verified archive on the destination filesystem for atomic publication.
workspace=$(mktemp -d "$output_dir/.composer-package.XXXXXX")
trap 'rm -rf -- "$workspace"' EXIT
mkdir "$workspace/source" "$workspace/package"

# Check the Git distribution against the tracked public files at the chosen commit.
{
    git -C "$repo" ls-tree -r --name-only "$commit" -- src
    printf '%s\n' composer.json LICENSE README.md
} | LC_ALL=C sort > "$workspace/expected-files.txt"

git -C "$repo" archive --format=tar "$commit" > "$workspace/source.tar"
tar -tf "$workspace/source.tar" | sed '/\/$/d; s|^\./||' |
    LC_ALL=C sort > "$workspace/git-files.txt"
diff -u "$workspace/expected-files.txt" "$workspace/git-files.txt"
tar -xf "$workspace/source.tar" -C "$workspace/source"

# Composer needs a root version in the exported tree, which has no Git metadata.
# The fixed archive filename is independent of this value.
(
    cd "$workspace/source"
    COMPOSER_ROOT_VERSION=dev-main composer --no-plugins --no-scripts archive \
        --format=tar --dir="$workspace" --file=composer-package
)
tar -tf "$workspace/composer-package.tar" | sed '/\/$/d; s|^\./||' |
    LC_ALL=C sort > "$workspace/composer-files.txt"
diff -u "$workspace/expected-files.txt" "$workspace/composer-files.txt"
tar -xf "$workspace/composer-package.tar" -C "$workspace/package"
diff -qr "$workspace/source" "$workspace/package"

# Atomically publish the verified archive without replacing any destination.
# PHP's link() uses the exact destination path, not a directory operand.
if ! php -r 'exit(@link($argv[1], $argv[2]) ? 0 : 1);' "$workspace/composer-package.tar" "$output"; then
    echo 'Refusing to publish package: destination exists or hard linking failed' >&2
    exit 1
fi
