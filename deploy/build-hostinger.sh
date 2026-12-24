#!/usr/bin/env bash
#
# Gera o pacote de deploy para a Hostinger (hospedagem compartilhada).
#
#   - builda o front (Vite) localmente
#   - instala o vendor só com dependências de produção
#   - move o conteúdo de public/ para a raiz e troca o index.php/.htaccess
#     pelos de deploy/hostinger/ (caminhos ajustados + bloqueio do código interno)
#
# Resultado:
#   dist/hostinger/              -> pasta pronta (conteúdo do public_html)
#   dist/emissor-hostinger.zip   -> mesma coisa zipada, para subir no Gerenciador de Arquivos
#
# Uso: ./deploy/build-hostinger.sh
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="$ROOT/dist/hostinger"
ZIP="$ROOT/dist/emissor-hostinger.zip"
TPL="$ROOT/deploy/hostinger"

cd "$ROOT"

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }

step "1/6 Build do front-end"
[ -d node_modules ] || npm ci
npm run build

step "2/6 Copiando arquivos do projeto para dist/hostinger"
rm -rf "$OUT" "$ZIP"
mkdir -p "$OUT"
# Usa o .gitignore como fonte da verdade (não leva .env, node_modules, logs,
# sessões, cache...) e tira o que não serve em produção.
git ls-files --cached --others --exclude-standard -z \
    | grep -zvE '^(tests/|docker/|\.github/|deploy/|dist/|docker-compose\.yml$|\.editorconfig$|\.npmrc$|\.gitattributes$|\.gitignore$|phpunit\.xml$)' \
    | while IFS= read -r -d '' f; do [ -e "$f" ] && printf '%s\0' "$f"; done \
    | rsync -a --from0 --files-from=- ./ "$OUT/"

# Assets buildados (ficam fora do git)
rsync -a public/build/ "$OUT/public/build/"

step "3/6 Instalando vendor de produção (--no-dev)"
# Reaproveita o vendor local para não baixar tudo de novo; o composer remove os pacotes de dev.
rsync -a vendor/ "$OUT/vendor/"
(
    cd "$OUT"
    # Extensões (dom, gd...) são checadas contra a Hostinger, não contra a máquina local.
    # --no-scripts: o "artisan package:discover" quebra sem ext-dom local, então
    # o manifesto de pacotes (bootstrap/cache/packages.php) é gerado logo abaixo.
    composer install --no-dev --optimize-autoloader --no-interaction --no-progress \
        --ignore-platform-req="ext-*" --no-scripts
    rm -f bootstrap/cache/packages.php bootstrap/cache/services.php
    php -r '
        require "vendor/autoload.php";
        $app = require "bootstrap/app.php";
        $app->make(Illuminate\Foundation\PackageManifest::class)->build();
    '
    test -f bootstrap/cache/packages.php
)

step "4/6 Movendo public/ para a raiz"
shopt -s dotglob
for item in "$OUT"/public/*; do
    name="$(basename "$item")"
    if [ -e "$OUT/$name" ]; then
        echo "ERRO: '$name' existe em public/ e na raiz do projeto — conflito." >&2
        exit 1
    fi
    mv "$item" "$OUT/"
done
shopt -u dotglob
rmdir "$OUT/public"

cp "$TPL/index.php" "$OUT/index.php"
cp "$TPL/.htaccess" "$OUT/.htaccess"
cp "$TPL/.env.production.example" "$OUT/.env.example"

step "5/6 Limpando caches"
rm -f "$OUT"/bootstrap/cache/{config,routes-v7,events,services}.php
rm -rf "$OUT"/storage/inertia-devtools/*

step "6/6 Gerando zip"
(cd "$OUT" && zip -rqy "$ZIP" .)

printf '\n\033[1;32mPronto!\033[0m\n'
echo "  Pasta: $OUT"
echo "  Zip:   $ZIP ($(du -h "$ZIP" | cut -f1))"
echo "Veja deploy/HOSTINGER.md para os passos no servidor."
