#!/usr/bin/env bash
# Builds build/kemypay-whmcs.zip: the modules folder, README, LICENSE and CHANGELOG (no tests, no internal notes).
set -euo pipefail
cd "$(dirname "$0")/.."
mkdir -p build
rm -f build/kemypay-whmcs.zip
git archive --format=zip --prefix=kemypay-whmcs/ -o build/kemypay-whmcs.zip HEAD
unzip -l build/kemypay-whmcs.zip
