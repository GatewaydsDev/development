#!/usr/bin/env bash
# Run after migrations in the Forge deploy script.
# This command records advisories and exits 0, so a reported package
# does not roll back the rest of the deploy.
set -u
cd "$(dirname "$0")/.."
php artisan security:audit
