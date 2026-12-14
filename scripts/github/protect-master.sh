#!/usr/bin/env bash
# Applies .github/rulesets/master.json to the GitHub repository (run once, by a repo admin):
#   scripts/github/protect-master.sh ancadogaru/fis-draw-app
#
# The ruleset makes master accept changes only through pull requests that pass every CI
# check and have one approval. GitHub never counts the author's own approval, and
# require_last_push_approval means whoever pushed last cannot be the approver either.
# Nobody can bypass it, admins included. Rulesets on a private repository need GitHub
# Pro, Team or Enterprise.
set -euo pipefail
REPO="${1:?usage: protect-master.sh <owner/repo>}"
DIR="$(cd "$(dirname "$0")/../.." && pwd)"

existing=$(gh api "repos/$REPO/rulesets" --jq '.[] | select(.name == "master: reviewed pull requests only") | .id')
if [ -n "$existing" ]; then
  gh api -X PUT "repos/$REPO/rulesets/$existing" --input "$DIR/.github/rulesets/master.json" >/dev/null
  echo "Updated ruleset $existing on $REPO"
else
  gh api -X POST "repos/$REPO/rulesets" --input "$DIR/.github/rulesets/master.json" >/dev/null
  echo "Created the master ruleset on $REPO"
fi

# The environments the pipelines deploy to. Production waits for a reviewer; add them in
# Settings > Environments > production > Required reviewers (the API needs user ids).
for env in dev staging production; do
  gh api -X PUT "repos/$REPO/environments/$env" >/dev/null
  echo "Environment $env exists"
done
gh api -X PUT "repos/$REPO/environments/production" \
  -F 'deployment_branch_policy[protected_branches]=false' \
  -F 'deployment_branch_policy[custom_branch_policies]=true' >/dev/null
gh api -X POST "repos/$REPO/environments/production/deployment-branch-policies" -f name=master >/dev/null 2>&1 || true
echo "Production can only be deployed from master"
