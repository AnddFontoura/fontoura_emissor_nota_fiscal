# Emissor de NFS-e — receita de plataforma

Sistema multiempresa (Laravel 13 + Inertia 3 + Vue 3) que lê a receita gerada no
**Sisbrasfute**, emite **uma NFS-e por jogador** com o valor que ele pagou **à
plataforma**, e apura os tributos (a "guia") **sobre a receita própria da
plataforma**, nunca sobre o total arrecadado.

## A regra de negócio central

Quando um jogador paga R$ 25,00 por uma vaga (R$ 20,00 do time + R$ 5,00 de taxa),
só os R$ 5,00 são receita da plataforma. Os R$ 20,00 pertencem ao time e só passam
pela conta.

| Valor (Sisbrasfute)                          | Onde aparece                         |
| -------------------------------------------- | ------------------------------------ |
| `wallet_transactions.amount_cents` (do time) | só conferência ("total movimentado") |
| `wallet_transactions.system_fee_cents`       | **valor da NFS-e** (padrão)          |
| `wallet_transactions.bank_fee_cents`         | custo bancário (informativo)         |
| `system_revenue.amount_cents`                | lucro líquido (taxa − custo bancário) |

- **Valor da nota**: por padrão, a taxa paga à plataforma (é o preço do serviço).
  Cada origem pode usar o lucro líquido no lugar, mas o ISS em regra não aceita
  descontar o custo bancário. Só use essa opção com orientação do contador.
- **Base da apuração**: NFS-e autorizadas da competência **mais a receita própria
  ainda sem nota** (pagador sem CPF, notas não emitidas). A receita bruta existe
  mesmo sem a nota emitida, então ela entra na base.
- **Agrupamento**: uma nota por pagador por mês (padrão, emitida depois que o mês
  fecha) ou uma nota por transação.

## Arquitetura

```
app/
├── Tenancy/            Empresa corrente + trait BelongsToCompany (isolamento por company_id)
├── Sources/            Origens de receita (contrato + driver Sisbrasfute, somente leitura)
├── Nfse/
│   ├── Certificates/   Leitura do A1 (.pfx), extração do CNPJ, PEM temporário para mTLS
│   ├── Xml/            DpsBuilder, CancellationEventBuilder, XmlSigner (XMLDSig RSA-SHA256)
│   └── Gateways/       NacionalGateway (Sefin Nacional/ADN) e FakeGateway (simulação)
├── Services/           RevenueImporter, InvoicePlanner, InvoiceIssuer, CertificateService, TaxAssessmentService
├── Tax/                Tabelas do Simples (Anexos III e V) e TaxCalculator
└── Jobs/               SyncRevenueSourceJob, IssueInvoiceJob (fila com retry)
```

### Multiempresa

- Cada usuário pertence a N empresas, com papel **proprietário / administrador /
  operador / leitura** (`company_user.role`).
- O middleware `SetCurrentCompany` roda **antes** do route model binding. Por
  isso, um ID de outra empresa na URL dá 404 (há teste cobrindo isso).
- Cada empresa tem seus dados fiscais, seu regime, sua **série e numeração de DPS**
  (reservada com lock pessimista), seu ambiente (homologação/produção), seu driver e
  seus **certificados**.

### Certificados A1

- O `.pfx` e a senha ficam **criptografados no banco** (cast `encrypted`, chave
  `APP_KEY`). Na hora do mTLS eles são gravados em PEM temporário com permissão
  `0600` e apagados logo depois.
- No upload o sistema valida a senha, a validade e se o CNPJ do certificado tem a
  mesma raiz do CNPJ da empresa.
- Um certificado com validade maior assume sozinho (renovação). Há alerta no topo
  da tela e um e-mail semanal (`nfse:certificates-check`) quando ele está perto de vencer.
- **Atenção:** trocar a `APP_KEY` torna os certificados e as credenciais das
  origens ilegíveis. Guarde a chave de produção com cuidado.

### Emissão (NFS-e Padrão Nacional)

1. `InvoicePlanner` agrupa as receitas pendentes em notas em rascunho.
2. `IssueInvoiceJob` (fila `nfse`) reserva o número, monta a DPS, assina e envia em
   `POST {sefin}/nfse` (JSON com XML GZip+Base64, mTLS).
3. Falha de rede ou 5xx: a fila tenta de novo (até 5 vezes, com espera crescente).
   **Antes de reenviar**, ela consulta `GET /dps/{id}` para não duplicar uma nota
   que chegou a ser autorizada mas cuja resposta se perdeu.
4. Rejeição: o número da DPS é **reaproveitado** no reenvio, para não deixar buraco
   na numeração.
5. Cancelamento: evento `e101101`. As receitas voltam para "pendente".
6. Estorno no Sisbrasfute (detectado na sincronização) marca a nota com
   "receita estornada" para alguém avaliar o cancelamento.

XMLs de DPS, NFS-e e cancelamento ficam no disco `NFSE_STORAGE_DISK`. O DANFSe é
baixado do ADN quando pedido.

### Apuração ("guia")

- **Simples Nacional**: Anexo III ou V (Fator R, se a folha de 12 meses for
  informada), faixa pela RBT12, alíquota efetiva, repartição por tributo e teto de
  5% de ISS. A RBT12 vem das receitas importadas, ou de um valor manual se a empresa
  já faturava antes do sistema.
- **Lucro Presumido**: PIS, COFINS, IRPJ (32% de presunção + adicional), CSLL e ISS.
- **Lucro Real**: PIS/COFINS sem créditos e ISS. IRPJ/CSLL dependem da contabilidade.
- **MEI**: DAS fixo configurado na empresa.

O sistema **calcula e documenta** a apuração (aberta → fechada → paga, com o
número do documento pago). O documento oficial (DAS no PGDAS-D, DARF no Sicalc,
guia municipal de ISS) continua sendo emitido nos sistemas oficiais.

## Rodando localmente (Docker)

```bash
cp .env.example .env
# ajuste HOST_UID/HOST_GID no .env para `id -u` / `id -g`
docker compose up -d --build            # app, nginx, mysql, worker, scheduler
docker compose exec app composer install
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate
docker compose exec app npm install && docker compose exec app npm run build
docker compose exec app php artisan db:seed --class=DemoSeeder   # opcional
```

- App: http://localhost:8090 (demo: `demo@emissor.test` / `password`)
- MySQL: `localhost:3309` · Vite com HMR: `docker compose --profile dev up vite`
- Testes e checagens: `docker compose exec app composer ci:check`

A demo cria uma empresa em **modo simulação** (driver `fake`), um certificado
autoassinado e um "Sisbrasfute" de exemplo em SQLite com 3 meses de receitas.

### Conectando ao Sisbrasfute real

Crie um usuário MySQL **somente leitura**:

```sql
CREATE USER 'emissor_nf'@'%' IDENTIFIED BY '...';
GRANT SELECT ON sisbrasfute.system_revenue      TO 'emissor_nf'@'%';
GRANT SELECT ON sisbrasfute.wallet_transactions TO 'emissor_nf'@'%';
GRANT SELECT ON sisbrasfute.users               TO 'emissor_nf'@'%';
GRANT SELECT ON sisbrasfute.team_finances       TO 'emissor_nf'@'%';
GRANT SELECT ON sisbrasfute.user_payouts        TO 'emissor_nf'@'%';
GRANT SELECT ON sisbrasfute.team_payouts        TO 'emissor_nf'@'%';
```

Depois cadastre em **Origens de receita** e use "Testar conexão". A importação é
incremental (cursor em `system_revenue.id`) e idempotente.

## Agendamentos

| Comando                     | Quando           | O que faz                                                |
| --------------------------- | ---------------- | -------------------------------------------------------- |
| `nfse:sync`                 | a cada 15 min    | importa receitas novas e reconfere estornos (120 dias)   |
| `nfse:auto-issue`           | diário 06:00     | gera e emite as notas do mês anterior no dia configurado |
| `nfse:certificates-check`   | segundas 08:00   | e-mail para proprietários/admins sobre vencimento do A1  |

## Antes de emitir em produção

1. Teste em **homologação (produção restrita)** com o certificado real. O leiaute
   da DPS segue a versão `1.00`, mas regras municipais (alíquota, `cTribNac`,
   `cTribMun`, retenção) variam. Confira cada rejeição no histórico da nota.
2. Confirme com o contador o **código de tributação** (ex.: `100501`,
   intermediação) e a **base** (taxa × lucro líquido).
3. **Reforma tributária (IBS/CBS)**: o leiaute RTC (NT 004 / grupo `IBSCBS`) ainda
   não está implementado. Quando ele se tornar obrigatório para a empresa, acrescente
   o grupo no `DpsBuilder` e ajuste `NFSE_DPS_VERSION`.
4. Municípios fora do Padrão Nacional precisam de outro driver em
   `app/Nfse/Gateways` (o contrato `NfseGateway` já isola isso).


## Subir em produção
Rode localmente: 
./deploy/build-hostinger.sh 