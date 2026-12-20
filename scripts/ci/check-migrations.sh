#!/usr/bin/env bash
# Guards migration history (AUDIT D-13, D-14, D-15 — docs/audits/full-review-2026-12/02-database.md).
#
#   1. A migration that exists at the base commit is never modified, renamed or deleted. It has
#      already run somewhere; editing it makes environments disagree. Fix forward with a new one.
#   2. A new migration's filename sorts after every migration at the base commit. A timestamp that
#      sorts earlier runs last on an existing database but earlier on a fresh install, so the two
#      can end up with different schemas.
#
# Usage: scripts/ci/check-migrations.sh <base-ref>   (a commit, branch or tag; needs full history)
set -euo pipefail

base="${1:?usage: check-migrations.sh <base-ref>}"
dir="database/migrations"

if ! git rev-parse --verify --quiet "${base}^{commit}" >/dev/null; then
  echo "check-migrations: base '${base}' is not a commit here (shallow clone?)" >&2
  exit 2
fi

status=0

changed="$(git diff --name-status --no-renames "${base}" HEAD -- "${dir}" | awk '$1 != "A"' || true)"
if [ -n "${changed}" ]; then
  echo "::error::Applied migrations were modified or removed. Add a new migration instead:"
  echo "${changed}"
  status=1
fi

newest_base="$(git ls-tree --name-only "${base}" -- "${dir}/" | sed "s#^${dir}/##" | grep '\.php$' | sort | tail -n 1)"
while IFS= read -r added; do
  [ -z "${added}" ] && continue
  name="${added#"${dir}/"}"
  if [[ ! "${name}" > "${newest_base}" ]]; then
    echo "::error file=${added}::${name} sorts before ${newest_base}, the newest migration at ${base}. Name it after that one."
    status=1
  fi
done < <(git diff --name-only --diff-filter=A "${base}" HEAD -- "${dir}" | grep '\.php$' || true)

if [ "${status}" -eq 0 ]; then
  echo "check-migrations: history unchanged; new migrations sort after ${newest_base}."
fi
exit "${status}"
