#!/usr/bin/env bash
# Làm mới frontend (Laravel Mix) + cache Laravel trên máy dev (Docker volume-mount).
# Không rebuild PHP image — chỉ build assets + clear cache trong container.
#
# Dùng:
#   bash scripts/dev-refresh.sh              # build (ci nếu chưa có node_modules)
#   bash scripts/dev-refresh.sh --ci         # luôn npm ci rồi build
#   bash scripts/dev-refresh.sh --fast       # chỉ npm run prod (bỏ qua ci)
#   bash scripts/dev-refresh.sh --skip-npm   # chỉ clear Laravel cache
#   bash scripts/dev-refresh.sh --restart    # + docker restart container
#
# Biến môi trường:
#   CONTAINER_NAME      — mặc định chuyentauvanhoc-web
#   NODE_DOCKER_IMAGE   — mặc định node:22-bookworm-slim (khi host không có npm)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/.." && pwd)"
cd "$ROOT"

CONTAINER_NAME="${CONTAINER_NAME:-chuyentauvanhoc-web}"
NODE_DOCKER_IMAGE="${NODE_DOCKER_IMAGE:-node:22-bookworm-slim}"
SKIP_NPM=0
FORCE_CI=0
FORCE_FAST=0
DO_RESTART=0

for arg in "$@"; do
  case "$arg" in
    --skip-npm) SKIP_NPM=1 ;;
    --ci) FORCE_CI=1 ;;
    --fast) FORCE_FAST=1 ;;
    --restart) DO_RESTART=1 ;;
    -h|--help)
      sed -n '2,16p' "$0"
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

container_running() {
  has_cmd docker || return 1
  docker ps --format '{{.Names}}' 2>/dev/null | grep -qx "$CONTAINER_NAME"
}

run_artisan() {
  if container_running; then
    docker exec -w /var/www/html "$CONTAINER_NAME" php artisan "$@"
  elif has_cmd php; then
    php artisan "$@"
  else
    echo "Không có container $CONTAINER_NAME và không có php trên host." >&2
    exit 1
  fi
}

run_npm() {
  export NPM_CONFIG_UPDATE_NOTIFIER=false
  if has_cmd npm; then
    sh -lc "$*"
    return
  fi
  # Máy dev không có Node trên host → dùng image node riêng (không đụng PHP image).
  if has_cmd docker; then
    log "npm qua docker ${NODE_DOCKER_IMAGE}"
    docker run --rm \
      -e NPM_CONFIG_UPDATE_NOTIFIER=false \
      -v "$ROOT":/app -w /app "$NODE_DOCKER_IMAGE" sh -lc "$*"
    return
  fi
  echo "Thiếu npm (Node >= 20) và không có docker." >&2
  exit 1
}

need_npm_ci() {
  [[ "$FORCE_CI" -eq 1 ]] && return 0
  [[ "$FORCE_FAST" -eq 1 ]] && return 1
  [[ ! -d node_modules ]] && return 0
  return 1
}

log "Root: $ROOT"
if container_running; then
  log "PHP: docker exec $CONTAINER_NAME"
else
  warn "Container $CONTAINER_NAME không chạy — artisan sẽ dùng php host (nếu có)."
fi

if [[ "$SKIP_NPM" -eq 0 ]]; then
  if need_npm_ci; then
    log "npm ci + npm run prod (Laravel Mix)"
    if [[ -f package-lock.json ]]; then
      run_npm 'npm ci --no-fund --no-audit && npm run prod'
    else
      run_npm 'npm install --no-fund --no-audit && npm run prod'
    fi
  else
    log "npm run prod (Laravel Mix, đã có node_modules)"
    run_npm 'npm run prod'
  fi

  if [[ -f "public/mix-manifest.json" ]]; then
    log "Laravel Mix OK — public/mix-manifest.json sẵn sàng"
  else
    warn "Sau build vẫn thiếu public/mix-manifest.json"
  fi
else
  log "Skip npm (--skip-npm)"
fi

log "Laravel optimize:clear + view:clear"
run_artisan optimize:clear
run_artisan view:clear || true

if [[ "$DO_RESTART" -eq 1 ]]; then
  if container_running; then
    log "Restart container $CONTAINER_NAME"
    docker restart "$CONTAINER_NAME" >/dev/null
  else
    warn "Container $CONTAINER_NAME không chạy — bỏ qua --restart"
  fi
fi

printf '\nDONE — assets + cache đã làm mới (không rebuild Docker image).\n'
printf 'Trước khi push: git status / xem lại assets build nếu commit lên repo.\n'
printf 'Deploy VPS: bash scripts/deploy-docker.sh\n'
