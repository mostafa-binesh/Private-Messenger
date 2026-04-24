#!/bin/sh
set -e

mkdir -p /var/www/html/livedesk_data/messages
mkdir -p /var/www/html/livedesk_data/uploads

touch /var/www/html/livedesk_data/users.json
touch /var/www/html/livedesk_data/sessions.json
touch /var/www/html/livedesk_data/rate.json
touch /var/www/html/livedesk_data/pins.json
touch /var/www/html/livedesk_data/online.json

chown -R www-data:www-data /var/www/html/livedesk_data

for file in \
  /var/www/html/livedesk_data/users.json \
  /var/www/html/livedesk_data/sessions.json \
  /var/www/html/livedesk_data/rate.json \
  /var/www/html/livedesk_data/pins.json \
  /var/www/html/livedesk_data/online.json
do
  if [ ! -s "$file" ]; then
    echo '{}' > "$file"
  fi
done

exec "$@"
