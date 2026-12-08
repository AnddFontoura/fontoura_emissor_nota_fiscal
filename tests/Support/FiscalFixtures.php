<?php

namespace Tests\Support;

use App\Enums\CompanyRole;
use App\Models\Company;
use App\Models\RevenueSource;
use App\Models\ServiceProfile;
use App\Models\User;
use App\Services\CertificateService;
use App\Tenancy\CurrentCompany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

trait FiscalFixtures
{
    protected string $sourceDbPath;

    /** Gera um PKCS#12 autoassinado no formato de um e-CNPJ ("RAZAO:CNPJ"). */
    protected function makePfx(string $cnpj = '11222333000181', string $password = 'secret', int $days = 365): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        $csr = openssl_csr_new(['commonName' => "EMPRESA TESTE LTDA:{$cnpj}", 'countryName' => 'BR', 'organizationName' => 'ICP-Brasil'], $key);
        $cert = openssl_csr_sign($csr, null, $key, $days, ['digest_alg' => 'sha256'], random_int(1, PHP_INT_MAX));
        openssl_pkcs12_export($cert, $pfx, $key, $password);

        return $pfx;
    }

    protected function makeCompany(?User $user = null, array $attributes = [], CompanyRole $role = CompanyRole::Owner): Company
    {
        $company = Company::create(array_merge([
            'legal_name' => 'Plataforma Esportiva LTDA',
            'trade_name' => 'Sisbrasfute',
            'cnpj' => '11222333000181',
            'municipal_registration' => '123456',
            'email' => 'fiscal@example.com',
            'city_ibge_code' => '3550308',
            'city_name' => 'São Paulo',
            'state' => 'SP',
            'tax_regime' => 'simples_nacional',
            'simples_annex' => 'III',
            'nfse_driver' => 'fake',
            'nfse_environment' => 'homologacao',
        ], $attributes));

        if ($user) {
            $company->users()->attach($user->id, ['role' => $role->value]);
            $user->forceFill(['current_company_id' => $company->id])->save();
        }

        return $company;
    }

    protected function withCertificate(Company $company): void
    {
        app(CurrentCompany::class)->runAs($company, fn () => app(CertificateService::class)
            ->store($company, $this->makePfx($company->cnpj), 'secret', 'Teste', null));
    }

    protected function makeProfile(Company $company, array $attributes = []): ServiceProfile
    {
        return ServiceProfile::withoutGlobalScopes()->create(array_merge([
            'company_id' => $company->id,
            'name' => 'Intermediação de serviços esportivos',
            'national_tax_code' => '100501',
            'description_template' => 'Taxa de serviço da plataforma ({types}) - competência {competence} - {count} operação(ões)',
            'iss_rate' => 2.00,
            'is_default' => true,
        ], $attributes));
    }

    /** Cria um banco SQLite com o recorte do schema do Sisbrasfute usado pela integração. */
    protected function makeSisbrasfuteDatabase(): string
    {
        $this->sourceDbPath = tempnam(sys_get_temp_dir(), 'sisbras').'.sqlite';
        touch($this->sourceDbPath);

        config(['database.connections.sisbras_fixture' => ['driver' => 'sqlite', 'database' => $this->sourceDbPath, 'prefix' => '']]);
        $schema = Schema::connection('sisbras_fixture');

        $schema->create('users', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('email');
            $t->string('cpf', 14)->nullable();
        });
        $schema->create('wallet_transactions', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id')->nullable();
            $t->string('type');
            $t->integer('amount_cents');
            $t->integer('fee_cents')->default(0);
            $t->integer('system_fee_cents')->default(0);
            $t->integer('bank_fee_cents')->default(0);
            $t->text('description');
            $t->string('status');
            $t->json('metadata')->nullable();
            $t->timestamps();
        });
        $schema->create('system_revenue', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('wallet_transaction_id');
            $t->integer('amount_cents');
            $t->string('type');
            $t->timestamps();
        });
        $schema->create('team_finances', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('wallet_transaction_id')->nullable();
            $t->string('payer_name')->nullable();
            $t->string('payer_document', 14)->nullable();
        });
        $schema->create('user_payouts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('user_id');
            $t->string('owner_cpf', 14);
        });
        $schema->create('team_payouts', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('requested_by');
            $t->string('owner_cpf', 14);
        });

        return $this->sourceDbPath;
    }

    /** Registra uma receita no fixture do Sisbrasfute; devolve o id de system_revenue. */
    protected function sisbrasRevenue(array $tx, string $type = 'match_fee', ?string $at = null, ?int $netCents = null): int
    {
        $db = DB::connection('sisbras_fixture');
        $at ??= now()->subMonth()->startOfMonth()->addDays(3)->toDateTimeString();

        $txId = $db->table('wallet_transactions')->insertGetId(array_merge([
            'user_id' => null,
            'type' => 'match_payment',
            'amount_cents' => 2000,
            'fee_cents' => 600,
            'system_fee_cents' => 500,
            'bank_fee_cents' => 100,
            'description' => 'Pagamento de vaga',
            'status' => 'completed',
            'metadata' => null,
            'created_at' => $at,
            'updated_at' => $at,
        ], $tx));

        return $db->table('system_revenue')->insertGetId([
            'wallet_transaction_id' => $txId,
            'amount_cents' => $netCents ?? (($tx['system_fee_cents'] ?? 500) - ($tx['bank_fee_cents'] ?? 100)),
            'type' => $type,
            'created_at' => $at,
            'updated_at' => $at,
        ]);
    }

    protected function makeSource(Company $company, array $attributes = []): RevenueSource
    {
        return RevenueSource::withoutGlobalScopes()->create(array_merge([
            'company_id' => $company->id,
            'name' => 'Sisbrasfute produção',
            'driver' => 'sisbrasfute_db',
            'connection' => ['driver' => 'sqlite', 'database' => $this->sourceDbPath],
            'value_basis' => 'platform_fee',
            'grouping' => 'monthly_per_payer',
            'missing_document_policy' => 'skip',
        ], $attributes));
    }
}
