#!/bin/sh
# Local server. public/.user.ini is ignored by "php -S", so limits are passed here.
cd "$(dirname "$0")" || exit 1
PHP_CLI_SERVER_WORKERS=6 exec php -d upload_max_filesize=8M -d post_max_size=45M -d memory_limit=256M \
  -S "${1:-127.0.0.1:8000}" -t public
