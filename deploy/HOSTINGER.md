# Deploy na Hostinger (hospedagem compartilhada)

A Hostinger não builda o front e serve o `public_html` direto, então o projeto
sobe **já buildado** e com o conteúdo de `public/` na **raiz** (`index.php` na raiz).
Nada disso muda o projeto local: o pacote é gerado à parte em `dist/`.

## 1. Gerar o pacote (na sua máquina)

```bash
./deploy/build-hostinger.sh                                   # usa a URL padrão abaixo
./deploy/build-hostinger.sh https://outrodominio.com.br/pasta # ou outra URL
```

A URL padrão é `https://fontouradesenvolvimento.com.br/emissor_nota_fiscal`. Ela **precisa** ser a URL
real, porque o front sai do build com os caminhos fixos: as rotas do Wayfinder ficam como
`/emissor_nota_fiscal/dashboard` e os chunks e fontes do Vite como `/emissor_nota_fiscal/build/...`.
Se mudar a pasta ou o domínio, gere o pacote de novo. No fim, o script refaz o build local
(rotas e `public/build`) para o seu ambiente de desenvolvimento continuar funcionando.

Gera:

- `dist/hostinger/`: a pasta pronta (é o conteúdo de `public_html/emissor_nota_fiscal`)
- `dist/emissor-hostinger.zip`: a mesma coisa zipada

O script:

1. roda `npm run build` (assets em `build/`)
2. copia o projeto respeitando o `.gitignore` (não leva `.env`, `node_modules`, logs, sessões…), sem `tests/`, `docker/`, `.github/`
3. instala o `vendor/` só com dependências de produção (`--no-dev`)
4. move `public/*` para a raiz e troca o `index.php` e o `.htaccess` pelos de [`deploy/hostinger/`](hostinger/)

### O que muda no pacote

- **`index.php`**: os caminhos ficam `__DIR__.'/vendor'` em vez de `__DIR__.'/../vendor'`, e
  `$app->usePublicPath(__DIR__)` faz o Laravel/Vite acharem `build/manifest.json` na raiz.
- **`.htaccess`**: além das regras padrão do Laravel, manda para o `index.php` (e, portanto, para um 404)
  qualquer acesso a `app/`, `vendor/`, `storage/`, `config/`, `.env`, `composer.json`, `artisan` etc.
  Isso é essencial, porque com o `index.php` na raiz o código todo fica dentro do `public_html`.
  `.well-known/` continua liberado (rota de passkeys).

## Deploy pelo Git (recomendado)

A `main` não serve para o deploy direto: ela não tem o front buildado (`public/build` fica no
`.gitignore`), e o `index.php` dela fica em `public/`. Por isso existe a branch **`hostinger`**,
que guarda só o pacote pronto, igual ao zip, mas sem o `vendor/`, porque a Hostinger roda o
`composer install` sozinha.

```bash
./deploy/publish-hostinger.sh          # builda, commita na branch hostinger e faz push
NO_PUSH=1 ./deploy/publish-hostinger.sh  # só commita localmente
```

O script usa um `git worktree` em `dist/`, então não troca a sua branch atual. Cada deploy vira um
commit `Deploy Hostinger a partir de main@<hash>`. Faça o commit na `main` antes, porque
alterações não commitadas também entram no pacote (o script avisa).

### Configurar no hPanel (*Avançado > Git*), uma vez só

O deploy pelo Git exige a pasta de destino **vazia** no primeiro deploy:

1. Baixe uma cópia do `.env` e de `storage/app/` do servidor (certificados e XMLs das notas).
2. Remova o repositório atual no hPanel e apague o conteúdo de `public_html/emissor_nota_fiscal`.
3. Crie o repositório de novo: URL `https://github.com/AnddFontoura/fontoura_emissor_nota_fiscal.git`,
   branch **`hostinger`**, diretório `emissor_nota_fiscal`. Se o repositório for privado, cadastre
   a chave SSH que o hPanel mostra como *Deploy key* no GitHub.
4. Clique em *Deploy*, devolva o `.env` e o `storage/app/`, e siga os passos de SSH abaixo.
5. Se quiser, ative o *Auto Deployment* (webhook no GitHub). Ele vai disparar a cada push na branch `hostinger`.

Nos deploys seguintes, rode `./deploy/publish-hostinger.sh`, clique em *Deploy* (se não tiver
auto-deploy) e, pelo SSH, rode `php artisan migrate --force && php artisan optimize`.
O `.env` e os arquivos em `storage/` não são versionados, então o `git pull` do servidor não mexe neles.

## Deploy pelo zip (alternativa)

## 2. No hPanel

1. **PHP**: em *Avançado > Configuração do PHP*, escolha **PHP 8.3 ou superior** e confirme
   que as extensões `pdo_mysql`, `mbstring`, `openssl`, `dom`, `intl`, `zip`, `fileinfo` e `bcmath` estão ativas.
2. **Banco**: crie o banco MySQL e anote o nome, o usuário e a senha (ficam no formato `u123456789_...`).
3. **Arquivos**: crie a pasta `public_html/emissor_nota_fiscal`, envie o `emissor-hostinger.zip`
   e extraia **dentro dela**. O `index.php` tem que ficar em `public_html/emissor_nota_fiscal/index.php`.
4. **`.env`**: copie o `.env.example` para `.env`. Ele já vem com valores de produção, e o script já
   preenche `APP_URL` e `SESSION_PATH` com a subpasta. Falta preencher `DB_*` e `MAIL_*`. Confira também o `NFSE_DEFAULT_DRIVER`, que no exemplo está como `nacional`.

## 3. Pelo SSH (*Avançado > Acesso SSH*)

```bash
cd ~/domains/fontouradesenvolvimento.com.br/public_html/emissor_nota_fiscal

php artisan key:generate --force     # só no primeiro deploy
php artisan migrate --force
php artisan optimize                 # cache de config/rotas/views
chmod -R 775 storage bootstrap/cache
```

> **Não** rode `php artisan storage:link`: neste layout a pasta `storage/` real já está na raiz
> (o projeto não usa o disco `public`).

## 4. Cron: agendador + fila

O projeto usa `Schedule` (`nfse:sync` a cada 15 min, `nfse:auto-issue`, `nfse:certificates-check`) e fila
`database` (`IssueInvoiceJob`, `SyncRevenueSourceJob`). Na hospedagem compartilhada não dá para deixar um
worker rodando o tempo todo, então crie dois crons em *Avançado > Cron Jobs*, ambos **a cada minuto**:

```
cd ~/domains/fontouradesenvolvimento.com.br/public_html/emissor_nota_fiscal && php artisan schedule:run >> /dev/null 2>&1
cd ~/domains/fontouradesenvolvimento.com.br/public_html/emissor_nota_fiscal && php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1
```

Se o PHP do cron não for o mesmo do site, use o caminho completo, por exemplo `/opt/alt/php83/usr/bin/php`.

## Rodando numa subpasta

Além do build com a URL certa, o código foi ajustado para não depender da raiz do domínio:

- `Route::redirect()` devolve um `Location` relativo à raiz (`/dashboard`, sem a subpasta). As rotas
  `/` e `/settings` agora usam `redirect()->route(...)`, que gera a URL completa.
- Os favicons no `app.blade.php` usam `asset()`.
- Os componentes de passkey usam as rotas do Wayfinder em vez dos padrões do `@laravel/passkeys`,
  que são fixos na raiz.

No código novo, evite caminhos absolutos fixos (`'/algo'`). Use as rotas do Wayfinder no front e
`route()`/`asset()`/`redirect()->route()` no back.

## Atualizações seguintes

1. `./deploy/build-hostinger.sh`
2. Suba o zip e extraia por cima, **sem apagar** o `.env` nem o conteúdo de `storage/`
   (os XMLs das notas e os certificados ficam em `storage/app`).
3. `php artisan migrate --force && php artisan optimize`
