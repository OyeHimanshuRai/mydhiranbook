#!/usr/bin/env bash
# Kept for the old name: every check now lives in scripts/verify-all.sh (web, phone app, render and lint checks).
exec bash "$(dirname "${BASH_SOURCE[0]}")/verify-all.sh" "$@"
