#!/usr/bin/env bash
# dev/wait-for-staging-suite.sh: let Two's scheduled staging suite finish before
# the e2e legs start (PLAT-3299). Both at once overload staging.
#
# The suite lives in a private repo, so it announces itself here instead: a
# commit status on this repo's first commit, one context per run
# (staging-suite/<run id>), pending while it uses staging and success after. It
# announces itself before it looks for runs of this workflow, and skips its turn
# if it finds one, so the two never wait for each other.
#
# It never fails the run. If the statuses cannot be read, or the suite is still
# going at the limit, it warns and the legs run anyway. An announcement older
# than STALE_SECONDS belongs to a suite run that died, and is ignored.
#
# Needs GITHUB_REPOSITORY and GH_TOKEN (statuses: read).
set -euo pipefail

: "${GITHUB_REPOSITORY:?}" "${GH_TOKEN:?}"
api=${GITHUB_API_URL:-https://api.github.com}
marker_sha=02f061c5095475df2d7c7f9177002b6d6ba37079
limit=${WAIT_LIMIT_SECONDS:-1200}
poll=${WAIT_POLL_SECONDS:-30}
stale=${STALE_SECONDS:-2100}

suite_running() {
    local statuses
    statuses=$(
        curl -fsS --retry 3 --max-time 30 \
            -H @<(printf 'Authorization: Bearer %s\n' "$GH_TOKEN") \
            -H 'Accept: application/vnd.github+json' \
            "$api/repos/$GITHUB_REPOSITORY/commits/$marker_sha/statuses?per_page=100"
    ) || return 2
    jq -r --argjson stale "$stale" '
        [.[] | select(.context | startswith("staging-suite/"))]
        | group_by(.context) | map(max_by(.id))
        | any(.state == "pending" and now - (.created_at | fromdateiso8601) < $stale)' <<<"$statuses" || return 2
}

while true; do
    # Only a clear yes or no counts: some curl versions exit 0 on a 403 when
    # --retry is set, which leaves this empty.
    running=$(suite_running) || running=unknown
    if [ "$running" != true ] && [ "$running" != false ]; then
        echo "::warning title=Staging suite check failed::Could not tell whether Two's scheduled staging suite is running. The e2e legs run anyway."
        exit 0
    fi
    if [ "$running" = false ]; then
        message="Two's scheduled staging suite is not running. Waited ${SECONDS}s."
        echo "$message"
        if [ "$SECONDS" -ge "$poll" ] && [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
            echo "$message" >>"$GITHUB_STEP_SUMMARY"
        fi
        exit 0
    fi
    if [ $((SECONDS + poll)) -gt "$limit" ]; then
        echo "::warning title=Staging suite still running::Two's scheduled staging suite is still running after ${SECONDS}s. The e2e legs run anyway and share staging with it."
        exit 0
    fi
    echo "Two's scheduled staging suite is running. Checking again in ${poll}s."
    sleep "$poll"
done
