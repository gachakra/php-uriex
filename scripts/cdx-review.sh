#!/usr/bin/env bash

set -euo pipefail
script_dir="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd -P)"

usage() {
  cat <<'EOF'
Usage:
  bash scripts/cdx-review.sh <pull-request-number> --reviewed-sha <reviewed-commit-sha> --reviewed-base-ref <branch> --reviewed-base-sha <base-sha> --reviewed-merge-base-sha <merge-base-sha> "<review body>"
  printf '%s\n' "<review body>" | bash scripts/cdx-review.sh <pull-request-number> --reviewed-sha <reviewed-commit-sha> --reviewed-base-ref <branch> --reviewed-base-sha <base-sha> --reviewed-merge-base-sha <merge-base-sha>

  bash scripts/cdx-review.sh <pull-request-number> --review-id <review-id> "<review body>"
  printf '%s\n' "<review body>" | bash scripts/cdx-review.sh <pull-request-number> --review-id <review-id>

With --reviewed-sha, creates a review anchored to the exact validated revision.
Optional create flags, before the body: --event COMMENT|APPROVE|REQUEST_CHANGES
and --comments-file <JSON-array-file>. Use -- before a body starting with --.
COMMENT is the default. Every create requires --reviewed-base-ref <branch>,
--reviewed-base-sha <full SHA>, and --reviewed-merge-base-sha <full SHA>
recorded during evaluation. Verdicts and inline comments require the current
comparison. Historical plain COMMENT may report a reviewed ancestor.
With --review-id, updates an existing COMMENT review owned by gachakra-cdx-review[bot].
Newer PR commits do not block a plain COMMENT review of an ancestor revision.

Dispatches .github/workflows/cdx-review.yml on main.
The workflow, not this script, owns the GitHub App credential boundary.
EOF
}

pull_request_number="${1:-}"

if [[ -z "${pull_request_number}" || ! "${pull_request_number}" =~ ^[1-9][0-9]*$ ]]; then
  usage >&2
  exit 64
fi

shift

review_operation='create'
review_id=''
reviewed_sha=''
review_event=''
comments_file=''
reviewed_base_ref=''
reviewed_base_sha=''
reviewed_merge_base_sha=''

if [[ "${1:-}" == '--reviewed-sha' ]]; then
  reviewed_sha="${2:-}"

  if [[ ! "$reviewed_sha" =~ ^[0-9a-fA-F]{40}$ ]]; then
    echo "Reviewed SHA must be a full 40-character hexadecimal commit SHA." >&2
    exit 64
  fi

  # GitHub supplies lowercase commit IDs; normalize accepted uppercase input.
  reviewed_sha="$(printf '%s' "$reviewed_sha" | tr 'A-F' 'a-f')"

  shift 2
elif [[ "${1:-}" == '--review-id' ]]; then
  review_operation='update'
  review_id="${2:-}"

  if [[ -z "${review_id}" || ! "${review_id}" =~ ^[1-9][0-9]*$ ]]; then
    echo "Review ID must be a positive integer." >&2
    exit 64
  fi

  shift 2
else
  usage >&2
  exit 64
fi

while (( $# > 0 )); do
  case "$1" in
    --event)
      [[ "$review_operation" == create && -z "$review_event" && $# -ge 2 ]] || exit 64
      case "$2" in
        COMMENT|APPROVE|REQUEST_CHANGES) review_event="$2" ;;
        *) echo 'Unsupported review event.' >&2; exit 64 ;;
      esac
      shift 2
      ;;
    --reviewed-base-ref)
      [[ "$review_operation" == create && -z "$reviewed_base_ref" && $# -ge 2 && -n "$2" ]] || exit 64
      git check-ref-format "refs/heads/$2" >/dev/null 2>&1 || exit 64
      reviewed_base_ref="$2"
      shift 2
      ;;
    --reviewed-base-sha)
      [[ "$review_operation" == create && -z "$reviewed_base_sha" && $# -ge 2 && "$2" =~ ^[0-9a-fA-F]{40}$ ]] || exit 64
      reviewed_base_sha="$(printf '%s' "$2" | tr 'A-F' 'a-f')"
      shift 2
      ;;
    --reviewed-merge-base-sha)
      [[ "$review_operation" == create && -z "$reviewed_merge_base_sha" && $# -ge 2 && "$2" =~ ^[0-9a-fA-F]{40}$ ]] || exit 64
      reviewed_merge_base_sha="$(printf '%s' "$2" | tr 'A-F' 'a-f')"
      shift 2
      ;;
    --comments-file)
      [[ "$review_operation" == create && -z "$comments_file" && $# -ge 2 && -n "$2" ]] || exit 64
      comments_file="$2"
      shift 2
      ;;
    --) shift; break ;;
    *) break ;;
  esac
done

if [[ "$review_operation" == create && ( -z "$reviewed_base_ref" || -z "$reviewed_base_sha" || -z "$reviewed_merge_base_sha" ) ]]; then
  echo 'Every new review requires the evaluated base and merge base.' >&2
  exit 64
fi

review_comments=''
if [[ -n "$comments_file" ]]; then
  review_comments="$(python3 "$script_dir/security/read-publication-text.py" "$comments_file")"
  review_comments="${review_comments%.}"
  [[ -n "$review_comments" ]] || { echo 'Inline comments file is empty.' >&2; exit 64; }
fi

if (( $# > 0 )); then
  review_body="$*"
elif [[ ! -t 0 ]]; then
  review_body="$(python3 "$script_dir/security/read-publication-text.py")"
  review_body="${review_body%.}"
else
  usage >&2
  exit 64
fi

if [[ -z "${review_body//[[:space:]]/}" ]]; then
  echo "Review body must not be empty." >&2
  exit 64
fi

if ! command -v gh >/dev/null 2>&1; then
  echo "GitHub CLI (gh) is required." >&2
  exit 127
fi

if ! gh auth status >/dev/null 2>&1; then
  echo "GitHub CLI is not authenticated." >&2
  exit 77
fi

workflow_args=(
  workflow run cdx-review.yml
  --ref main
  -f "review_operation=${review_operation}"
  -f "pull_request_number=${pull_request_number}"
  -f "review_body=${review_body}"
)

if [[ "${review_operation}" == 'update' ]]; then
  workflow_args+=(-f "review_id=${review_id}")
else
  workflow_args+=(-f "reviewed_sha=${reviewed_sha}")
  if [[ -n "$reviewed_base_ref" ]]; then
    workflow_args+=(-f "reviewed_base_ref=$reviewed_base_ref")
  fi
  if [[ -n "$reviewed_base_sha" ]]; then
    workflow_args+=(-f "reviewed_base_sha=$reviewed_base_sha" -f "reviewed_merge_base_sha=$reviewed_merge_base_sha")
  fi
  if [[ -n "$review_event" ]]; then
    workflow_args+=(-f "review_event=$review_event")
  fi
  if [[ -n "$review_comments" ]]; then
    workflow_args+=(-f "review_comments=$review_comments")
  fi
fi

# Check the exact outbound fields before any workflow dispatch.
printf '%s\0' "${workflow_args[@]}" |
  python3 "$script_dir/security/dispatch-metadata.py"

if [[ "${review_operation}" == 'update' ]]; then
  echo "Dispatched CDX Review update for PR #${pull_request_number}, review #${review_id}."
else
  echo "Dispatched CDX Review create for PR #${pull_request_number}, reviewed commit ${reviewed_sha}."
fi
