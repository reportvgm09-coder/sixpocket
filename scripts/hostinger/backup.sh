#!/bin/bash
# A nightly copy of the website's database and uploaded photos, run by
# Hostinger's cron. Kept outside the website, the last 14 of each.
# The database login is in ~/.sixpocket-db.cnf. See docs/deploy-hostinger.md.
set -euo pipefail
umask 077

site="$(cd "$(dirname "$0")/../.." && pwd)"
login="$HOME/.sixpocket-db.cnf"
to="$HOME/sixpocket-backups"
keep=14
stamp="$(date +%Y%m%d-%H%M%S)"

mkdir -p "$to"
database="$(sed -n 's/^DB_DATABASE=//p' "$site/.env" | tr -d "\"'\r")"

# Written under another name first, so a failed copy never looks like a good one.
trap 'rm -f "$to"/*.part' EXIT
mysqldump --defaults-extra-file="$login" --single-transaction --no-tablespaces "$database" | gzip > "$to/database.part"
mv "$to/database.part" "$to/database-$stamp.sql.gz"
tar -czf "$to/photos.part" -C "$site/storage/app" public
mv "$to/photos.part" "$to/photos-$stamp.tar.gz"

for kind in database photos; do
    ls -1 "$to/$kind"-* | sort -r | tail -n +$((keep + 1)) | while read -r old; do rm -f "$old"; done
done
echo "Saved in $to"
