#!/usr/bin/env bash
#
# Publica o pacote da Hostinger numa branch de deploy (padrão: "hostinger").
#
# A Hostinger (hPanel > Git) puxa essa branch, que contém exatamente o pacote
# gerado por build-hostinger.sh: front buildado com o prefixo da subpasta,
# index.php e .htaccess na raiz. A main continua com o código-fonte normal.
#
# O vendor/ NÃO vai para a branch: a Hostinger roda "composer install" sozinha
# no deploy (composer.json e composer.lock vão junto).
#
# Uso:
#   ./deploy/publish-hostinger.sh [URL de produção]
#   NO_PUSH=1 ./deploy/publish-hostinger.sh     # só commita localmente, não faz push
#
set -euo pipefail

ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BRANCH="${DEPLOY_BRANCH:-hostinger}"
OUT="$ROOT/dist/hostinger"
WT="$ROOT/dist/hostinger-branch"

cd "$ROOT"

step() { printf '\n\033[1;34m==> %s\033[0m\n' "$1"; }

if [ -n "$(git status --porcelain)" ]; then
    echo "AVISO: há alterações não commitadas na sua branch; elas VÃO para o deploy." >&2
fi
SRC="$(git rev-parse --abbrev-ref HEAD)@$(git rev-parse --short HEAD)"

"$ROOT/deploy/build-hostinger.sh" "$@"

step "Preparando a branch '$BRANCH'"
git worktree remove --force "$WT" 2>/dev/null || rm -rf "$WT"
git worktree prune
git fetch origin "$BRANCH" 2>/dev/null || true

if git show-ref --verify --quiet "refs/remotes/origin/$BRANCH"; then
    git worktree add -B "$BRANCH" "$WT" "origin/$BRANCH"
elif git show-ref --verify --quiet "refs/heads/$BRANCH"; then
    git worktree add "$WT" "$BRANCH"
else
    git worktree add --orphan -b "$BRANCH" "$WT"
fi
trap 'cd "$ROOT"; git worktree remove --force "$WT" 2>/dev/null || true' EXIT

# Substitui todo o conteúdo da branch pelo pacote novo (assim, os assets antigos somem)
find "$WT" -mindepth 1 -maxdepth 1 ! -name .git -exec rm -rf {} +
rsync -a \
    --exclude '/vendor/' \
    --exclude '/bootstrap/cache/*.php' \
    "$OUT/" "$WT/"

cd "$WT"
# --force: não depende de .gitignore (o pacote já vem só com o necessário)
git add -A --force
if git diff --cached --quiet; then
    step "Nada mudou desde o último deploy"
else
    git commit -q -m "Deploy Hostinger a partir de $SRC"
    step "Commit criado: $(git log -1 --format='%h %s')"
fi

if [ "${NO_PUSH:-0}" = "1" ]; then
    echo "NO_PUSH=1: push não feito. Para enviar: git push origin $BRANCH"
else
    step "Enviando para origin/$BRANCH"
    git push origin "$BRANCH"
    echo "Agora clique em 'Deploy' no hPanel (ou aguarde o auto-deploy, se estiver ativo)."
fi
