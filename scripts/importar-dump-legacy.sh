#!/usr/bin/env bash
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

DUMP="${1:-storage/app/imports/memorias2-20261207.sql.bz2}"
DB_NAME="${LEGACY_DB_DATABASE:-memorias_legacy}"
MYSQL_ROOT_PASSWORD="${MYSQL_ROOT_PASSWORD:-${DB_PASSWORD:-password}}"
SQL_TMP="${SQL_TMP:-/tmp/memorias_import/memorias2.sql}"

if [[ ! -f "$DUMP" ]]; then
  echo "Dump não encontrado: $DUMP" >&2
  exit 1
fi

CID="$(docker ps --filter name=memorias_v2-mysql -q | head -1)"
if [[ -z "$CID" ]]; then
  echo "Container MySQL do Sail não encontrado. Rode: vendor/bin/sail up -d" >&2
  exit 1
fi

echo "==> Criando banco staging ${DB_NAME}"
docker exec "$CID" mysql -uroot -p"${MYSQL_ROOT_PASSWORD}" -e \
  "DROP DATABASE IF EXISTS \`${DB_NAME}\`; CREATE DATABASE \`${DB_NAME}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci; GRANT ALL ON \`${DB_NAME}\`.* TO 'sail'@'%'; FLUSH PRIVILEGES;" \
  2>/dev/null

mkdir -p "$(dirname "$SQL_TMP")"
if [[ "$DUMP" == *.bz2 ]]; then
  if [[ ! -f "$SQL_TMP" || "$DUMP" -nt "$SQL_TMP" ]]; then
    echo "==> Descompactando dump para ${SQL_TMP}"
    python3 - <<PY
import bz2, os
src = "${DUMP}"
dst = "${SQL_TMP}"
os.makedirs(os.path.dirname(dst), exist_ok=True)
with bz2.open(src, "rb") as i, open(dst, "wb") as o:
    while True:
        chunk = i.read(8 * 1024 * 1024)
        if not chunk:
            break
        o.write(chunk)
print("bytes", os.path.getsize(dst))
PY
  fi
else
  SQL_TMP="$DUMP"
fi

echo "==> Copiando SQL para o container MySQL"
docker cp "$SQL_TMP" "${CID}:/tmp/memorias2.sql"

echo "==> Importando com --force (pula erros de charset/duplicata em tabelas Joomla core)"
docker exec "$CID" bash -c \
  "mysql -uroot -p'${MYSQL_ROOT_PASSWORD}' --force --default-character-set=utf8mb4 ${DB_NAME} < /tmp/memorias2.sql"
docker exec "$CID" rm -f /tmp/memorias2.sql

echo "==> Rodando artisan memorias:importar-joomla --force"
vendor/bin/sail artisan memorias:importar-joomla --force
