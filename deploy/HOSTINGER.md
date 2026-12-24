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

1. **PHP** (*Avançado > Configuração do PHP*): 8.3 ou superior, com as extensões:
   - `pdo_mysql`: banco
   - `openssl`, `dom` e `zlib`: certificado A1, assinatura e envio dos XMLs da NFS-e
   - `sockets`: fila RabbitMQ (`php-amqplib`). Sem ela, a conexão com o CloudAMQP falha
   - `zip`: exportação mensal dos XMLs (botão "Baixar XMLs" em Notas fiscais)
   - `mbstring`, `fileinfo` e `curl` (normalmente já ativas)
2. **Fila (CloudAMQP)**: crie as filas da seção [Fila externa](#fila-externa-rabbitmq--cloudamqp) e
   preencha `RABBITMQ_*` no `.env`.
3. **Banco**: crie o MySQL e anote o nome, o usuário e a senha (`u123456789_...`).
4. **Git** (*Avançado > Git*): repositório `https://github.com/AnddFontoura/fontoura_emissor_nota_fiscal.git`,
   branch `main`, diretório `emissor_nota_fiscal`. Se o repositório for privado, cadastre no GitHub a chave
   SSH que o hPanel mostra.
5. **`.env`**: crie em `public_html/emissor_nota_fiscal/.env` a partir de
   [`deploy/.env.production.example`](.env.production.example) e preencha `DB_*` e `MAIL_*`. Mantenha
   `APP_URL` e `SESSION_PATH` com a subpasta. Confira também o `NFSE_DEFAULT_DRIVER`.
6. **SSH**:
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

## Fila externa (RabbitMQ / CloudAMQP)

É o mesmo esquema do sisbrasfute. Na Hostinger não dá para manter um `queue:work` rodando, então:

```
app ──dispatch──► RabbitMQ (CloudAMQP) ◄── cron do hPanel ─► schedule:run (1x por minuto)
                                              ├─ queue:work rabbitmq --queue=emissor_nfse,emissor_default --stop-when-empty
                                              └─ queue:work rabbitmq --queue=emissor_import --stop-when-empty
```

A cada minuto, um worker por fila processa o que houver e sai, então a latência máxima é de cerca de
1 minuto. Tentativas, backoff e timeout vêm de cada job (`IssueInvoiceJob`: 5 tentativas com espera de
1 min a 1 h).

### Filas para criar no CloudAMQP

| Fila | Job | Para quê |
|---|---|---|
| `emissor_nfse` | `IssueInvoiceJob` | Emissão das NFS-e |
| `emissor_import` | `SyncRevenueSourceJob` | Importação de receitas (separada para uma importação longa não atrasar a emissão) |
| `emissor_default` | qualquer outro | Jobs sem fila explícita (hoje não há nenhum, mas é a fila padrão da conexão) |

Crie as três como **durable**, sem outros argumentos (*Queues > Add a new queue* no painel do RabbitMQ).
O pacote também as cria sozinho no primeiro envio, se o usuário tiver permissão de *configure* no vhost.

- **Mesma instância do sisbrasfute:** pode usar o mesmo vhost. O prefixo `emissor_` evita conflito com
  `payments`, `emails` etc.
- **Filas de atraso:** o pacote cria sozinho filas como `emissor_nfse.delay.60000`, usadas no backoff
  das tentativas. Não precisa criar nem apagar.
- **Nomes diferentes:** dá para trocar os nomes pelo `.env` com `QUEUE_NFSE`, `QUEUE_IMPORT` e
  `RABBITMQ_QUEUE`.

### `.env` de produção

```
QUEUE_CONNECTION=rabbitmq
RABBITMQ_HOST=...        # da URL amqps://user:senha@host/vhost
RABBITMQ_PORT=5671
RABBITMQ_USER=...
RABBITMQ_PASSWORD=...
RABBITMQ_VHOST=...
RABBITMQ_SSL=true
RABBITMQ_SSL_VERIFY_PEER=true
```

### Cron do hPanel (*Avançado > Cron Jobs*)

Basta **uma** entrada, **a cada minuto**. Ela dispara o agendador (`nfse:sync`, `nfse:auto-issue`,
`nfse:certificates-check`) e os workers das filas:

*Personalizado*, frequência `* * * * *`:

```
php /home/u878239129/domains/fontouradesenvolvimento.com.br/public_html/emissor_nota_fiscal/artisan schedule:run >> /dev/null 2>&1
```

**Sem SSH:** para rodar um comando avulso (`migrate --force`, `optimize`, `rabbitmq:check`), crie um cron
temporário que grava a saída num arquivo, por exemplo
`php .../emissor_nota_fiscal/artisan rabbitmq:check > /home/u878239129/rabbit.txt 2>&1`. Depois leia o
arquivo no Gerenciador de Arquivos e apague o cron.

**Diagnóstico da fila:** `php artisan rabbitmq:check` mostra a configuração efetiva (sem a senha), testa
a conexão e explica o erro. Lembre que a porta do AMQP no CloudAMQP é **5671**: 8883 é MQTT, e com ela
dá "Broken pipe or closed connection".

Se antes você tinha criado um cron com `queue:work --stop-when-empty` (da fila `database`), **apague-o**.
Se o PHP do cron não for o mesmo do site, use o caminho completo, por exemplo `/opt/alt/php83/usr/bin/php`.

> No Docker local a fila continua sendo `database`, processada pelo container `emissor_nf_worker`.
> Os workers do agendador só rodam com `QUEUE_CONNECTION=rabbitmq`.

## Código que funciona em subpasta

Evite caminhos absolutos fixos (`'/algo'`):

- **Front**: use as rotas do Wayfinder (`dashboard().url`). Os componentes de passkey já passam as rotas
  do Wayfinder, porque o `@laravel/passkeys` tem as rotas fixas na raiz.
- **Back**: use `route()`, `asset()` e `redirect()->route()`. Evite `Route::redirect()`, que devolve um
  `Location` relativo à raiz do domínio e perde a subpasta.
