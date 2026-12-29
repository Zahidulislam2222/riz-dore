#!/bin/sh
# Background jobs: WordPress timers and the WooCommerce job queue.
cd /usr/src/wordpress || exit 1
while true; do
  wp cron event run --due-now --quiet || echo "cron run failed"
  wp action-scheduler run --batch-size=20 --batches=2 --quiet || echo "job queue run failed"
  sleep "${JOBS_INTERVAL_SECONDS:-20}"
done
