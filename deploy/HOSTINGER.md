# Deploy na Hostinger (Git, subpasta)

Produção: `https://fontouradesenvolvimento.com.br/emissor_nota_fiscal`

A Hostinger clona a `main` em `public_html/emissor_nota_fiscal` e roda o `composer install`, mas
**não builda o front** e não deixa apontar o site para `public/`. Por isso o repositório tem:

| Arquivo | Para quê |
|---|---|
| [`index.php`](../index.php) (raiz) | Repassa para `public/index.php`. Precisa estar na raiz para o Laravel detectar a subpasta e gerar as URLs com `/emissor_nota_fiscal`. |
| [`.htaccess`](../.htaccess) (raiz) | Entrega `build/`, o favicon etc. a partir de `public/` e manda **todo o resto** para o `index.php`. Assim `.git`, `.env`, `vendor/`, `storage/`… nunca são servidos (dão 403 ou 404). |
| `public/build/` (versionado) | Front já buildado **com o prefixo da subpasta**. |

No ambiente local (Docker/nginx apontando para `public/`), o `index.php` e o `.htaccess` da raiz não são usados.

## Fluxo de deploy

```bash
./deploy/build-hostinger.sh        # gera public/build para produção
git add -A public/build
git commit -m "Build de produção"
git push
```

Depois, clique em *Deploy* no hPanel (*Avançado > Git*) ou deixe o *Auto Deployment* ativo. Se houver
migrations, rode pelo SSH: `php artisan migrate --force && php artisan optimize`.

### Por que o build precisa do script

O front sai do build com os caminhos fixos:

- o Wayfinder grava as rotas com o caminho do `APP_URL` (`/emissor_nota_fiscal/dashboard`);
- o Vite grava o caminho dos chunks e fontes com o `ASSET_URL` (`/emissor_nota_fiscal/build/...`).

O script builda com a URL de produção. Para usar outra URL, rode
`./deploy/build-hostinger.sh https://outro.com.br/pasta`. Se o prefixo não entrar no JS, ele para
com erro. No fim, ele restaura as rotas do Wayfinder locais (`resources/js/routes`, que não são versionadas).

> ⚠️ O `public/build` versionado é o de **produção**. No dia a dia use `npm run dev`. Se rodar
> `npm run build` localmente, rode `./deploy/build-hostinger.sh` de novo antes de commitar.

## Primeira configuração (uma vez só)

1. **PHP** (*Avançado > Configuração do PHP*): 8.3 ou superior, com `pdo_mysql`, `mbstring`, `openssl`,
   `dom`, `intl`, `zip`, `fileinfo` e `bcmath`.
2. **Banco**: crie o MySQL e anote o nome, o usuário e a senha (`u123456789_...`).
3. **Git** (*Avançado > Git*): repositório `https://github.com/AnddFontoura/fontoura_emissor_nota_fiscal.git`,
   branch `main`, diretório `emissor_nota_fiscal`. Se o repositório for privado, cadastre no GitHub a chave
   SSH que o hPanel mostra.
4. **`.env`**: crie em `public_html/emissor_nota_fiscal/.env` a partir de
   [`deploy/.env.production.example`](.env.production.example) e preencha `DB_*` e `MAIL_*`. Mantenha
   `APP_URL` e `SESSION_PATH` com a subpasta. Confira também o `NFSE_DEFAULT_DRIVER`.
5. **SSH**:
   ```bash
   cd ~/domains/fontouradesenvolvimento.com.br/public_html/emissor_nota_fiscal
   php artisan key:generate --force
   php artisan migrate --force
   php artisan optimize
   chmod -R 775 storage bootstrap/cache
   ```
   Não rode `php artisan storage:link` (o projeto não usa o disco `public`).

O `.env` e os arquivos de `storage/` (certificados, XMLs das notas) não são versionados, então os
deploys (`git pull`) não mexem neles.

## Cron: agendador + fila

O projeto usa `Schedule` (`nfse:sync` a cada 15 min, `nfse:auto-issue`, `nfse:certificates-check`) e fila
`database` (`IssueInvoiceJob`, `SyncRevenueSourceJob`). Crie dois crons em *Avançado > Cron Jobs*, ambos
**a cada minuto**:

```
cd ~/domains/fontouradesenvolvimento.com.br/public_html/emissor_nota_fiscal && php artisan schedule:run >> /dev/null 2>&1
cd ~/domains/fontouradesenvolvimento.com.br/public_html/emissor_nota_fiscal && php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1
```

Se o PHP do cron não for o mesmo do site, use o caminho completo, por exemplo `/opt/alt/php83/usr/bin/php`.

## Código que funciona em subpasta

Evite caminhos absolutos fixos (`'/algo'`):

- **Front**: use as rotas do Wayfinder (`dashboard().url`). Os componentes de passkey já passam as rotas
  do Wayfinder, porque o `@laravel/passkeys` tem as rotas fixas na raiz.
- **Back**: use `route()`, `asset()` e `redirect()->route()`. Evite `Route::redirect()`, que devolve um
  `Location` relativo à raiz do domínio e perde a subpasta.
