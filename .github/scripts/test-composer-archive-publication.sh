#!/usr/bin/env bash
set -euo pipefail

repo=$(git rev-parse --show-toplevel)
helper="$repo/.github/scripts/create-composer-archive.sh"
workspace=$(mktemp -d)
first_pid=
cleanup() {
    if [[ -n "$first_pid" ]]; then
        touch "$workspace/release"
        wait "$first_pid" || true
    fi
    rm -rf -- "$workspace"
}
trap cleanup EXIT
mkdir "$workspace/fixture" "$workspace/bin" "$workspace/output" "$workspace/extracted"

# Two commits with different public contents in an isolated repository.
fixture="$workspace/fixture"
git -C "$repo" checkout-index --all --prefix="$fixture/"
git -C "$fixture" init --quiet
git -C "$fixture" add --force --all
git -C "$fixture" -c user.name='Archive fixture' \
    -c user.email=archive@example.invalid -c commit.gpgsign=false \
    commit --quiet -m 'First publication fixture'
first=$(git -C "$fixture" rev-parse HEAD)
printf '\nSecond publication fixture.\n' >> "$fixture/README.md"
git -C "$fixture" -c user.name='Archive fixture' \
    -c user.email=archive@example.invalid -c commit.gpgsign=false \
    commit --quiet -am 'Second publication fixture'
second=$(git -C "$fixture" rev-parse HEAD)

# Pause the first invocation after Composer has built its archive.
export ARCHIVE_TEST_REAL_COMPOSER="$(command -v composer)"
export ARCHIVE_TEST_CONTROL="$workspace"
cat > "$workspace/bin/composer" <<'WRAPPER'
#!/usr/bin/env bash
set -euo pipefail
"$ARCHIVE_TEST_REAL_COMPOSER" "$@"
if [[ $ARCHIVE_TEST_PAUSE == 1 ]]; then
    touch "$ARCHIVE_TEST_CONTROL/ready"
    for ((attempt=0; attempt<600; attempt++)); do
        if [[ -f "$ARCHIVE_TEST_CONTROL/release" ]]; then
            exit 0
        fi
        sleep 0.1
    done
    echo 'Timed out waiting to resume Composer' >&2
    exit 124
fi
WRAPPER
chmod +x "$workspace/bin/composer"
export PATH="$workspace/bin:$PATH"

cd "$fixture"
output="$workspace/output"
ARCHIVE_TEST_PAUSE=1 bash "$helper" "$first" "$output" > "$workspace/first.log" 2>&1 &
first_pid=$!
for ((attempt=0; attempt<600; attempt++)); do
    [[ -f "$workspace/ready" ]] && break
    if ! kill -0 "$first_pid" 2>/dev/null; then
        cat "$workspace/first.log" >&2
        exit 1
    fi
    sleep 0.1
done
test -f "$workspace/ready"

# The second invocation publishes first; the resumed invocation must fail.
ARCHIVE_TEST_PAUSE=0 bash "$helper" "$second" "$output"
cp "$output/composer-package.tar" "$workspace/winner.tar"
tar -xf "$workspace/winner.tar" -C "$workspace/extracted"
git show "$second:README.md" > "$workspace/expected-readme"
cmp "$workspace/expected-readme" "$workspace/extracted/README.md"
touch "$workspace/release"
status=0
wait "$first_pid" || status=$?
first_pid=
test "$status" -eq 1
grep -Fx 'Refusing to publish package: destination exists or hard linking failed' "$workspace/first.log"
cmp "$workspace/winner.tar" "$output/composer-package.tar"

# An archive present at startup is also refused; no staging directory remains.
status=0
ARCHIVE_TEST_PAUSE=0 bash "$helper" "$first" "$output" || status=$?
test "$status" -eq 1
cmp "$workspace/winner.tar" "$output/composer-package.tar"
test "$(find "$output" -mindepth 1 -maxdepth 1 | wc -l)" -eq 1
