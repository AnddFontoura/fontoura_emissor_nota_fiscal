#!/usr/bin/env bash
#
# Gera o public/build de PRODUÇÃO (Hostinger) para ser commitado na main.
#
# A Hostinger não builda o front: ela clona o repositório e roda o composer.
# Por isso o public/build vai versionado, já com os caminhos da subpasta:
#   - Wayfinder grava as rotas no JS com o caminho do APP_URL (/emissor_nota_fiscal/dashboard)
#   - Vite grava o caminho dos chunks/fontes com o ASSET_URL (/emissor_nota_fiscal/build/...)
#
# Uso: ./deploy/build-hostinger.sh [URL de produção]
#      (padrão: https://fontouradesenvolvimento.com.br/emissor_nota_fiscal)
#
# Depois: git add public/build && git commit && git push, e "Deploy" no hPanel.
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$ROOT"

PROD_URL="${1:-https://fontouradesenvolvimento.com.br/emissor_nota_fiscal}"
PROD_URL="${PROD_URL%/}"
# Caminho da subpasta ("/emissor_nota_fiscal"), ou vazio se estiver na raiz do domínio
BASE_PATH="$(php -r 'echo rtrim(parse_url($argv[1], PHP_URL_PATH) ?? "", "/");' "$PROD_URL")"

# O build regrava resources/js/{routes,actions} (não versionados) com o prefixo
# de produção; ao sair, eles são regerados com o .env local.
restore_wayfinder() {
    php artisan wayfinder:generate --with-form >/dev/null 2>&1 \
        || echo "AVISO: rode 'php artisan wayfinder:generate --with-form' para restaurar as rotas locais." >&2
}
trap restore_wayfinder EXIT

printf '\033[1;34m==> Build de produção para %s\033[0m\n' "$PROD_URL"
[ -d node_modules ] || npm ci
APP_URL="$PROD_URL" ASSET_URL="$BASE_PATH" npm run build

# Garante que o prefixo realmente entrou no JS
if [ -n "$BASE_PATH" ] && ! grep -rqF "\`$BASE_PATH/build/\`" public/build/assets; then
    echo "ERRO: o build não saiu com o prefixo $BASE_PATH." >&2
    exit 1
fi
if [ -n "$BASE_PATH" ] && ! grep -qF "$BASE_PATH/dashboard" resources/js/routes/index.ts; then
    echo "ERRO: as rotas do Wayfinder não saíram com o prefixo $BASE_PATH." >&2
    exit 1
fi

printf '\n\033[1;32mPronto!\033[0m public/build gerado para %s\n' "$PROD_URL"
echo "Próximo passo: git add -A public/build && git commit -m 'Build de produção' && git push"
