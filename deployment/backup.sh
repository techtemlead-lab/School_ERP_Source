#!/usr/bin/env bash
set -euo pipefail
umask 077
base=${ERP_BASE:-/opt/schoolmng}
[[ "$base" == /opt/schoolmng || "$base" == /opt/schoolmng-stage ]] || exit 2
cd "$base"
dc() { docker compose --env-file runtime.env -f compose.yml "$@"; }
owned_stop=0
if [[ "${ERP_BACKUP_STOP_SERVICES:-0}" == 1 && "${ERP_BACKUP_ALREADY_STOPPED:-0}" != 1 ]]; then
  dc stop main tawhaa provisioner
  owned_stop=1
fi
recover() { if [[ "$owned_stop" == 1 ]]; then dc up -d main tawhaa provisioner; fi; }
trap recover EXIT
mkdir -p backups
target="backups/$(date -u +%Y%m%dT%H%M%S)-$(openssl rand -hex 3)"
mkdir "$target"
for service in master-db main-db; do
  mapfile -t databases < <(dc exec -T "$service" sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb -uroot -N -e "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME NOT IN ('"'"'mysql'"'"','"'"'sys'"'"','"'"'information_schema'"'"','"'"'performance_schema'"'"')"')
  [[ "${#databases[@]}" -gt 0 ]] || exit 3
  for name in "${databases[@]}"; do [[ "$name" =~ ^[A-Za-z_][A-Za-z0-9_]*$ ]] || exit 4; done
  dc exec -T "$service" sh -c 'MYSQL_PWD="$MARIADB_ROOT_PASSWORD" exec mariadb-dump -uroot --single-transaction --quick --routines --triggers --events --databases "$@"' sh "${databases[@]}" | gzip -1 > "$target/${service}.sql.gz.partial"
  gzip -t "$target/${service}.sql.gz.partial"
  mv "$target/${service}.sql.gz.partial" "$target/${service}.sql.gz"
done
upload_dirs=()
for d in uploads platform-uploads master-uploads tenant-profiles; do
  if [[ -d "shared/$d" ]]; then upload_dirs+=("$d"); fi
done
[[ "${#upload_dirs[@]}" -gt 0 ]] || exit 5
tar -C shared -czf "$target/uploads.tar.gz.partial" "${upload_dirs[@]}"
tar -tzf "$target/uploads.tar.gz.partial" >/dev/null
mv "$target/uploads.tar.gz.partial" "$target/uploads.tar.gz"
(cd "$target"; sha256sum master-db.sql.gz main-db.sql.gz uploads.tar.gz > SHA256SUMS; sha256sum -c SHA256SUMS >/dev/null)
cp runtime.env "$target/release.env"
printf '%s\n' "$base/$target"
