#!/usr/bin/env bash
set -euo pipefail
git config core.hooksPath .githooks
chmod +x .githooks/pre-push || true
echo "Configured repository Git hooksPath -> .githooks (direct push to stable blocked locally)."
