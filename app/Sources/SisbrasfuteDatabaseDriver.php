<?php

namespace App\Sources;

use App\Models\RevenueSource;
use App\Nfse\Support\Document;
use Carbon\CarbonImmutable;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\DB;

/**
 * Lê a receita da plataforma direto do banco do Sisbrasfute (use um usuário
 * MySQL SOMENTE LEITURA, com SELECT em system_revenue, wallet_transactions,
 * users, team_finances, user_payouts e team_payouts).
 *
 * Âncora: system_revenue — o livro-razão de lucro da plataforma, uma linha por
 * transação que gerou receita (match_fee, store_fee, deposit_fee, payout_fee,
 * auto_payout_fee...). De wallet_transactions vem a quebra entre o valor
 * repassado ao time (amount_cents), a taxa da plataforma (system_fee_cents) e o
 * custo bancário (bank_fee_cents). Só a taxa da plataforma é receita própria.
 */
class SisbrasfuteDatabaseDriver implements RevenueSourceDriver
{
    public const TYPES = [
        'match_fee' => 'Taxa de inscrição em partida',
        'store_fee' => 'Taxa da loja do time',
        'deposit_fee' => 'Taxa de depósito na carteira',
        'payment_request_fee' => 'Taxa de cobrança do time',
        'payout_fee' => 'Taxa de saque',
        'auto_payout_fee' => 'Taxa de saque automático',
    ];

    /** Tipos em que wallet_transactions.amount_cents já é a própria taxa. */
    private const FEE_ONLY_TX_TYPES = ['payout_fee', 'auto_payout_fee', 'fee'];

    public function revenueTypes(): array
    {
        return self::TYPES;
    }

    public function test(RevenueSource $source): string
    {
        $db = $this->connection($source);
        $count = $db->table('system_revenue')->count();
        $last = $db->table('system_revenue')->max('created_at');

        return "Conexão OK: {$count} lançamentos de receita".($last ? ", último em {$last}" : '').'.';
    }

    public function fetch(RevenueSource $source, int $cursor, int $limit): array
    {
        $db = $this->connection($source);

        $query = $db->table('system_revenue as sr')
            ->join('wallet_transactions as wt', 'wt.id', '=', 'sr.wallet_transaction_id')
            ->leftJoin('users as u', 'u.id', '=', 'wt.user_id')
            ->leftJoin('team_finances as tf', 'tf.wallet_transaction_id', '=', 'wt.id')
            ->where('sr.id', '>', $cursor)
            ->orderBy('sr.id')
            ->limit($limit)
            ->select([
                'sr.id as revenue_id', 'sr.type as revenue_type', 'sr.amount_cents as net_cents', 'sr.created_at',
                'wt.id as tx_id', 'wt.type as tx_type', 'wt.user_id', 'wt.amount_cents as tx_amount',
                'wt.fee_cents', 'wt.system_fee_cents', 'wt.bank_fee_cents', 'wt.status as tx_status',
                'wt.description', 'wt.metadata', 'u.name as user_name', 'u.email as user_email',
                'u.cpf as user_cpf', 'tf.payer_name', 'tf.payer_document',
            ]);

        if (! empty($source->revenue_types)) {
            $query->whereIn('sr.type', $source->revenue_types);
        }
        if ($source->import_from) {
            $query->where('sr.created_at', '>=', $source->import_from->format('Y-m-d'));
        }

        // Um lançamento financeiro do time por transação; se houver mais, fica o primeiro.
        $rows = $query->get()->unique('revenue_id')->values();

        $payouts = $this->payoutPayers($db, $rows->all());

        return array_values($rows->map(fn ($row) => $this->toRecord($row, $payouts))->all());
    }

    public function statuses(RevenueSource $source, array $transactionIds): array
    {
        if ($transactionIds === []) {
            return [];
        }

        return $this->connection($source)->table('wallet_transactions')
            ->whereIn('id', $transactionIds)
            ->pluck('status', 'id')
            ->mapWithKeys(fn ($status, $id) => [(string) $id => (string) $status])
            ->all();
    }

    private function toRecord(\stdClass $row, array $payouts): SourceRecord
    {
        $meta = is_string($row->metadata) ? (json_decode($row->metadata, true) ?: []) : (array) ($row->metadata ?? []);

        $bankFee = (int) ($row->bank_fee_cents ?? $meta['operation_fee_cents'] ?? 0);
        $platformFee = (int) ($row->system_fee_cents ?? 0);
        if ($platformFee === 0 && (int) $row->fee_cents > 0) {
            $platformFee = (int) ($meta['system_fee_cents'] ?? max(0, (int) $row->fee_cents - $bankFee));
        }

        $gross = in_array($row->tx_type, self::FEE_ONLY_TX_TYPES, true)
            ? (int) $row->tx_amount
            : (int) $row->tx_amount + $platformFee + $bankFee;

        // Pagador: usuário da transação > convidado (team_finances) > dono do saque
        $payer = ['id' => null, 'name' => null, 'document' => null, 'email' => null];
        if ($row->user_id) {
            $payer = ['id' => 'user:'.$row->user_id, 'name' => $row->user_name, 'document' => $row->user_cpf, 'email' => $row->user_email];
        } elseif ($row->payer_document || $row->payer_name) {
            $payer = ['id' => 'guest:'.Document::digits($row->payer_document), 'name' => $row->payer_name, 'document' => $row->payer_document, 'email' => $meta['guest_email'] ?? null];
        } elseif (isset($meta['user_payout_id']) && isset($payouts['user'][$meta['user_payout_id']])) {
            $payer = $payouts['user'][$meta['user_payout_id']];
        } elseif (isset($meta['team_payout_id']) && isset($payouts['team'][$meta['team_payout_id']])) {
            $payer = $payouts['team'][$meta['team_payout_id']];
        }

        return new SourceRecord(
            externalId: (string) $row->revenue_id,
            transactionId: (string) $row->tx_id,
            revenueType: (string) $row->revenue_type,
            description: $row->description,
            occurredAt: CarbonImmutable::parse($row->created_at),
            payerExternalId: $payer['id'],
            payerName: $payer['name'],
            payerDocument: Document::digits($payer['document']) ?: null,
            payerEmail: $payer['email'],
            grossAmountCents: $gross,
            platformFeeCents: $platformFee,
            bankFeeCents: $bankFee,
            netProfitCents: (int) $row->net_cents,
            sourceStatus: $row->tx_status,
            raw: [
                'tx_type' => $row->tx_type,
                'tx_amount_cents' => (int) $row->tx_amount,
                'fee_cents' => (int) $row->fee_cents,
                'payment_method' => $meta['payment_method'] ?? null,
            ],
        );
    }

    /**
     * Taxas de saque não têm user_id na transação: o pagador é o dono do saque.
     *
     * @return array{user: array<int, array>, team: array<int, array>}
     */
    private function payoutPayers(ConnectionInterface $db, array $rows): array
    {
        $userIds = [];
        $teamIds = [];
        foreach ($rows as $row) {
            $meta = is_string($row->metadata) ? (json_decode($row->metadata, true) ?: []) : [];
            if (! $row->user_id && isset($meta['user_payout_id'])) {
                $userIds[] = (int) $meta['user_payout_id'];
            }
            if (! $row->user_id && isset($meta['team_payout_id'])) {
                $teamIds[] = (int) $meta['team_payout_id'];
            }
        }

        $map = fn ($r) => ['id' => 'user:'.$r->uid, 'name' => $r->name, 'document' => $r->cpf ?: $r->owner_cpf, 'email' => $r->email];

        return [
            'user' => $userIds === [] ? [] : $db->table('user_payouts as p')->join('users as u', 'u.id', '=', 'p.user_id')
                ->whereIn('p.id', $userIds)->get(['p.id', 'u.id as uid', 'u.name', 'u.cpf', 'u.email', 'p.owner_cpf'])
                ->mapWithKeys(fn ($r) => [$r->id => $map($r)])->all(),
            'team' => $teamIds === [] ? [] : $db->table('team_payouts as p')->join('users as u', 'u.id', '=', 'p.requested_by')
                ->whereIn('p.id', $teamIds)->get(['p.id', 'u.id as uid', 'u.name', 'u.cpf', 'u.email', 'p.owner_cpf'])
                ->mapWithKeys(fn ($r) => [$r->id => $map($r)])->all(),
        ];
    }

    /** Conexão dinâmica por origem, com as credenciais criptografadas da própria origem. */
    public function connection(RevenueSource $source): ConnectionInterface
    {
        $name = 'revenue_source_'.$source->id;
        $conn = $source->connection ?? [];

        if (($conn['driver'] ?? 'mysql') === 'sqlite') {
            config(["database.connections.{$name}" => [
                'driver' => 'sqlite',
                'database' => $conn['database'],
                'prefix' => '',
                'foreign_key_constraints' => false,
            ]]);
        } else {
            config(["database.connections.{$name}" => [
                'driver' => 'mysql',
                'host' => $conn['host'] ?? '127.0.0.1',
                'port' => $conn['port'] ?? 3306,
                'database' => $conn['database'] ?? '',
                'username' => $conn['username'] ?? '',
                'password' => $conn['password'] ?? '',
                'charset' => 'utf8mb4',
                'collation' => 'utf8mb4_unicode_ci',
                'prefix' => '',
                'strict' => true,
                'options' => [\PDO::ATTR_TIMEOUT => 10],
            ]]);
        }

        DB::purge($name);

        return DB::connection($name);
    }
}
