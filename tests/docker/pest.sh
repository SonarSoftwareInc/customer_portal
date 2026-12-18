#!/usr/bin/env bash
#
# Runs Pest inside the test image, for a machine whose own PHP lacks an
# extension. Arguments are passed on to Pest:
#
#   tests/docker/pest.sh --coverage
#   tests/docker/pest.sh tests/Feature/GuestAccessTest.php
#
# The container has no network access, so runs in different checkouts cannot
# get in each other's way.
set -euo pipefail

root="$(cd "$(dirname "${BASH_SOURCE[0]}")/../.." && pwd)"
image=customer-portal-tests

docker build --quiet --tag "$image" "$root/tests/docker" >/dev/null
exec docker run --rm --init --network none --user "$(id -u):$(id -g)" \
    --volume "$root:$root" --workdir "$root" "$image" vendor/bin/pest "$@"
