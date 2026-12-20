#!/bin/sh
set -eu

case "${MYSQL_USER:-}" in
    ''|*[!A-Za-z0-9_]*)
        echo "bad MYSQL_USER" >&2
        exit 1
        ;;
esac

# In GRANT, "_" is a one-character wildcard; "\_" keeps it literal.
MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -uroot <<SQL
GRANT ALL ON \`blogy\_test%\`.* TO '$MYSQL_USER'@'%';
FLUSH PRIVILEGES;
SQL
