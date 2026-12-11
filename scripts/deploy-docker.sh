#!/usr/bin/env bash
# Deploy chuẩn VPS cho chuyentauvanhoc-web (Laravel volume-mount / aaPanel / Docker).
# Tham chiếu: vitravel-web + baseos-web + paracelislands-web scripts/deploy-docker.sh
# Disk hygiene: /home/dev/projects/server/DOCKER-DISK-HYGIENE.md
#   (script này KHÔNG docker compose build — chỉ restart container nếu có.
#    Nếu sau này thêm build image: BẮT BUỘC docker image prune -f && docker builder prune -af.)
#
# Dùng trên server:
#   bash scripts/deploy-docker.sh              # mặc định KHÔNG npm build (build local rồi commit/upcode)
#   bash scripts/deploy-docker.sh --skip-pull
#   bash scripts/deploy-docker.sh --with-assets  # chỉ khi cần build Laravel Mix trên VPS
#
# Dev local (build trước khi push):
#   bash scripts/dev-refresh.sh
#
# Biến môi trường tùy chọn:
#   PHP_BIN / COMPOSER_BIN
#   CONTAINER_NAME      — mặc định chuyentauvanhoc-web
#   DEPLOY_BRANCH       — mặc định master
#   APP_URL             — smoke check (mặc định http://127.0.0.1)
#   WEB_USER            — user ghi storage (www / www-data)
#   NODE_DOCKER_IMAGE   — mặc định node:22-bookworm-slim (khi VPS không có npm)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"
SCRIPT_PATH="$ROOT/scripts/deploy-docker.sh"

PHP_BIN="${PHP_BIN:-php}"
COMPOSER_BIN="${COMPOSER_BIN:-composer}"
CONTAINER_NAME="${CONTAINER_NAME:-chuyentauvanhoc-web}"
DEPLOY_BRANCH="${DEPLOY_BRANCH:-master}"
NODE_DOCKER_IMAGE="${NODE_DOCKER_IMAGE:-node:22-bookworm-slim}"
SKIP_PULL=0
# Mặc định skip assets — build ở máy local (dev-refresh.sh) rồi commit/upcode.
SKIP_ASSETS=1

for arg in "$@"; do
  case "$arg" in
    --skip-pull) SKIP_PULL=1 ;;
    --skip-assets) SKIP_ASSETS=1 ;;
    --with-assets) SKIP_ASSETS=0 ;;
    -h|--help)
      sed -n '2,25p' "$0"
      exit 0
      ;;
    *)
      echo "Unknown arg: $arg" >&2
      exit 1
      ;;
  esac
done

log() { printf '\n==> %s\n' "$*"; }
warn() { printf 'WARN: %s\n' "$*" >&2; }
has_cmd() { command -v "$1" >/dev/null 2>&1; }

detect_web_user() {
  if [[ -n "${WEB_USER:-}" ]]; then
    printf '%s\n' "$WEB_USER"
    return
  fi
  if id www >/dev/null 2>&1; then
    printf 'www\n'
  elif id www-data >/dev/null 2>&1; then
    printf 'www-data\n'
  else
    printf '%s\n' "$(id -un)"
  fi
}

container_running() {
  has_cmd docker || return 1
  docker ps --format '{{.Names}}' 2>/dev/null | grep -qx "$CONTAINER_NAME"
}

run_php() {
  if container_running; then
    docker exec -w /var/www/html "$CONTAINER_NAME" "$@"
  else
    "$@"
  fi
}

artisan() {
  run_php "$PHP_BIN" artisan "$@"
}

composer_install() {
  if container_running; then
    log "Composer install (docker exec $CONTAINER_NAME)"
    docker exec -w /var/www/html "$CONTAINER_NAME" \
      "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction
  else
    log "Composer install (host)"
    "$COMPOSER_BIN" install --no-dev --optimize-autoloader --no-interaction
  fi
}

cache_warm() {
  log "Laravel cache warmup"
  artisan optimize:clear
  artisan config:cache || warn "config:cache failed"
  artisan route:cache || warn "route:cache failed"
  artisan view:cache || warn "view:cache failed"
  artisan event:cache || true
}

fix_permissions() {
  local user
  user="$(detect_web_user)"
  log "Quyền storage / bootstrap/cache (user=$user)"
  artisan storage:link --force || warn "storage:link failed"

  if [[ "$(id -u)" -eq 0 ]] || has_cmd sudo; then
    local sudo_cmd=()
    if [[ "$(id -u)" -ne 0 ]]; then
      sudo_cmd=(sudo)
    fi
    "${sudo_cmd[@]}" chown -R "${user}:${user}" \
      storage/framework storage/logs bootstrap/cache 2>/dev/null || true
    "${sudo_cmd[@]}" chmod -R ug+rwX \
      storage/framework storage/logs bootstrap/cache 2>/dev/null || true
  else
    warn "Không phải root / không có sudo — bỏ qua chown."
  fi
}

run_npm() {
  export NPM_CONFIG_UPDATE_NOTIFIER=false
  if has_cmd npm; then
    sh -lc "$*"
    return
  fi
  if has_cmd docker; then
    log "npm qua docker ${NODE_DOCKER_IMAGE}"
    docker run --rm \
      -e NPM_CONFIG_UPDATE_NOTIFIER=false \
      -v "$ROOT":/app -w /app "$NODE_DOCKER_IMAGE" sh -lc "$*"
    return
  fi
  warn "Không có npm và không có docker — bỏ qua build assets."
  return 0
}

build_assets() {
  if [[ "$SKIP_ASSETS" -eq 1 ]]; then
    log "Skip frontend assets (mặc định). Dùng --with-assets nếu cần build Laravel Mix trên VPS."
    if [[ ! -f "public/mix-manifest.json" ]]; then
      warn "Thiếu public/mix-manifest.json — chạy bash scripts/dev-refresh.sh rồi commit/upcode, hoặc --with-assets."
    fi
    return 0
  fi
  log "npm ci && npm run prod (Laravel Mix)"
  if [[ -f package-lock.json ]]; then
    run_npm 'npm ci --no-fund --no-audit && npm run prod'
  else
    run_npm 'npm install --no-fund --no-audit && npm run prod'
  fi
}

restart_runtime() {
  if container_running; then
    log "Restart Docker container: $CONTAINER_NAME"
    docker restart "$CONTAINER_NAME" >/dev/null
    return 0
  fi

  if has_cmd supervisorctl; then
    local status
    status="$(supervisorctl status 2>/dev/null || true)"
    if printf '%s\n' "$status" | grep -qE 'chuyentauvanhoc|php-fpm|laravel'; then
      log "Supervisor status (tham khảo)"
      printf '%s\n' "$status" | head -40
    fi
  fi

  if has_cmd systemctl && systemctl is-active --quiet php-fpm 2>/dev/null; then
    log "Reload php-fpm"
    sudo systemctl reload php-fpm 2>/dev/null || true
  fi
  return 0
}

smoke_checks() {
  log "Smoke checks"
  artisan about --only=environment 2>/dev/null || true
  local base="${APP_URL:-http://127.0.0.1}"
  base="${base%/}"
  for path in "/" "/up"; do
    if curl -fsS -o /dev/null -L --max-time 15 "${base}${path}" 2>/dev/null; then
      printf 'OK  %s%s\n' "$base" "$path"
    else
      warn "Smoke fail: ${base}${path}"
    fi
  done
}

# --- main ---

if [[ ! -f "$ROOT/.env" ]]; then
  echo "Thiếu file .env — copy từ .env.example và cấu hình trước khi deploy." >&2
  exit 1
fi

log "Root: $ROOT"

if [[ "$SKIP_PULL" -eq 0 ]]; then
  log "Git fetch/checkout ${DEPLOY_BRANCH}"
  before="$(git rev-parse HEAD 2>/dev/null || true)"
  git fetch --prune origin
  if git show-ref --verify --quiet "refs/heads/${DEPLOY_BRANCH}"; then
    git checkout "$DEPLOY_BRANCH"
  else
    git checkout -B "$DEPLOY_BRANCH" "origin/${DEPLOY_BRANCH}"
  fi
  git pull --ff-only "origin" "$DEPLOY_BRANCH"
  after="$(git rev-parse HEAD 2>/dev/null || true)"
  if [[ "$before" != "$after" ]]; then
    log "Re-exec deploy script ở commit $after"
    reexec_args=(--skip-pull)
    if [[ "$SKIP_ASSETS" -eq 1 ]]; then
      reexec_args+=(--skip-assets)
    else
      reexec_args+=(--with-assets)
    fi
    exec bash "$SCRIPT_PATH" "${reexec_args[@]}"
  fi
fi

BUILD_ID="$(git rev-parse HEAD)"
log "Branch=$(git rev-parse --abbrev-ref HEAD) Commit=$BUILD_ID"
mkdir -p "$ROOT/storage/app"
printf '%s\n' "$BUILD_ID" > "$ROOT/storage/app/deploy-build-id.txt"

if container_running; then
  log "PHP runtime: docker exec $CONTAINER_NAME"
else
  log "PHP runtime: host ($PHP_BIN)"
  if ! has_cmd "$PHP_BIN"; then
    echo "Không tìm thấy PHP và không có container $CONTAINER_NAME." >&2
    exit 1
  fi
fi

composer_install
build_assets

log "Laravel optimize:clear + migrate"
artisan optimize:clear
artisan migrate --force --no-interaction

fix_permissions
cache_warm

log "Queue graceful reload"
artisan queue:restart || warn "queue:restart failed (không có worker cũng được)"

restart_runtime
smoke_checks

# Không build image ở đây — nếu máy host từng docker compose build, dọn định kỳ:
#   bash /home/dev/projects/server/docker-disk-hygiene.sh --report

printf '\nDONE — deploy chuyentauvanhoc-web hoàn tất (commit %s).\n' "$BUILD_ID"
