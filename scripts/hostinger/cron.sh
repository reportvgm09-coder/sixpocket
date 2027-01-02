#!/bin/bash
# The website's scheduler, run every minute by Hostinger's cron. It is a file
# because hPanel doesn't accept "> /dev/null 2>&1" in a cron command.
# See docs/deploy-hostinger.md.
PHP=/opt/alt/php83/usr/bin/php
[ -x "$PHP" ] || PHP=php

cd "$(dirname "$0")/../.." || exit 1
# Only the last run is kept, to check that the cron is alive.
"$PHP" artisan schedule:run > storage/logs/scheduler.log 2>&1
