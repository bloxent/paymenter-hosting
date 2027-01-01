#!/usr/bin/env bash
# tests/run.sh <container>: puts the extension into a local Paymenter in a container and runs the tests there. Never on a shop with customers.
set -e; cd "$(dirname "$0")/.."; export MSYS_NO_PATHCONV=1; c=${1:?container}
docker cp BloxentHosting "$c:/app/extensions/Servers/" >/dev/null; for f in assert far run; do docker cp tests/$f.php "$c:/tmp/bxh-$f.php" >/dev/null; done; docker exec -u nginx -e QUEUE_CONNECTION=null "$c" php /tmp/bxh-run.php
