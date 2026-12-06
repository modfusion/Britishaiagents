#!/bin/bash
# Auto-deploy: run by a 20i Scheduled Task every few minutes.
# Brings this folder in line with GitHub's main branch. Files ignored by git
# (.env, uploaded pictures, storage) are never touched.
cd "$(dirname "$0")/.." || exit 1
git fetch -q origin main || exit 1
if [ "$(git rev-parse HEAD)" != "$(git rev-parse FETCH_HEAD)" ]; then
  git reset -q --hard FETCH_HEAD
  echo "$(date '+%Y-%m-%d %H:%M:%S') deployed $(git rev-parse --short HEAD)" >> deploy/deploy.log
fi
