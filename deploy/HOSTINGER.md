# Deploy na Hostinger (hospedagem compartilhada)

A Hostinger não builda o front e serve o `public_html` direto, então o projeto
sobe **já buildado** e com o conteúdo de `public/` na **raiz** (`index.php` na raiz).
Nada disso muda o projeto local: o pacote é gerado à parte em `dist/`.

## 1. Gerar o pacote (na sua máquina)

```bash
./deploy/build-hostinger.sh
```

Gera:

- `dist/hostinger/`: a pasta pronta (é o conteúdo do `public_html`)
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

## 2. No hPanel

1. **PHP**: em *Avançado > Configuração do PHP*, escolha **PHP 8.3 ou superior** e confirme
   que as extensões `pdo_mysql`, `mbstring`, `openssl`, `dom`, `intl`, `zip`, `fileinfo` e `bcmath` estão ativas.
2. **Banco**: crie o banco MySQL e anote o nome, o usuário e a senha (ficam no formato `u123456789_...`).
3. **Arquivos**: no Gerenciador de Arquivos, apague o `default.php` do `public_html`, envie o
   `emissor-hostinger.zip` e extraia **dentro** do `public_html`. O `index.php` tem que ficar em
   `public_html/index.php`, não em `public_html/hostinger/index.php`.
4. **`.env`**: copie o `.env.example` (que no pacote já vem com valores de produção) para `.env` e preencha
   `APP_URL`, `DB_*` e `MAIL_*`. Confira também o `NFSE_DEFAULT_DRIVER`, que no exemplo está como `nacional`.

## 3. Pelo SSH (*Avançado > Acesso SSH*)

```bash
cd ~/domains/SEUDOMINIO/public_html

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
cd ~/domains/SEUDOMINIO/public_html && php artisan schedule:run >> /dev/null 2>&1
cd ~/domains/SEUDOMINIO/public_html && php artisan queue:work --stop-when-empty --max-time=55 >> /dev/null 2>&1
```

Se o PHP do cron não for o mesmo do site, use o caminho completo, por exemplo `/opt/alt/php83/usr/bin/php`.

## Atualizações seguintes

1. `./deploy/build-hostinger.sh`
2. Suba o zip e extraia por cima, **sem apagar** o `.env` nem o conteúdo de `storage/`
   (os XMLs das notas e os certificados ficam em `storage/app`).
3. `php artisan migrate --force && php artisan optimize`
