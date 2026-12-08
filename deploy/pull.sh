#!/bin/bash
# Run by a 20i Scheduled Task every 5 minutes.
#  1. Auto-deploy: brings this folder in line with GitHub's main branch. Files ignored
#     by git (.env, uploaded pictures, storage) are never touched.
#  2. Runs the agents' scheduled work (publishing posts, autopilot, inboxes, emails).
cd "$(dirname "$0")/.." || exit 1

if git fetch -q origin main 2>/dev/null; then
  if [ "$(git rev-parse HEAD)" != "$(git rev-parse FETCH_HEAD)" ]; then
    git reset -q --hard FETCH_HEAD
    echo "$(date '+%Y-%m-%d %H:%M:%S') deployed $(git rev-parse --short HEAD)" >> deploy/deploy.log
  fi
else
  echo "$(date '+%Y-%m-%d %H:%M:%S') could not reach GitHub" >> deploy/deploy.log
fi

# Agents: keep the last 500 lines of their log.
PHP="$(command -v php || echo /usr/bin/php)"
{
  echo "--- $(date '+%Y-%m-%d %H:%M:%S')"
  "$PHP" public_html/system/cron.php 2>&1
} >> deploy/agents.log
tail -n 500 deploy/agents.log > deploy/agents.log.tmp && mv deploy/agents.log.tmp deploy/agents.log
