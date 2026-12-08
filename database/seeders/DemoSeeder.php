<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\RevenueSource;
use App\Models\ServiceProfile;
use App\Models\User;
use App\Services\CertificateService;
use App\Services\RevenueImporter;
use App\Tenancy\CurrentCompany;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Ambiente de demonstração (NUNCA em produção):
 *   php artisan db:seed --class=DemoSeeder
 *
 * Cria o usuário demo@emissor.test / password, uma empresa em modo simulação
 * com certificado autoassinado, um perfil de serviço e um "Sisbrasfute" de
 * exemplo em SQLite com 3 meses de receitas, já importado.
 */
class DemoSeeder extends Seeder
{
    private const CNPJ = '11222333000181';

    public function run(): void
    {
        if (app()->isProduction()) {
            throw new RuntimeException('DemoSeeder não roda em produção.');
        }

        $user = User::query()->firstOrCreate(
            ['email' => 'demo@emissor.test'],
            ['name' => 'Usuário Demo', 'password' => 'password', 'email_verified_at' => now()],
        );

        $company = Company::query()->firstOrCreate(['cnpj' => self::CNPJ], [
            'legal_name' => 'Plataforma Esportiva Demo LTDA',
            'trade_name' => 'Sisbrasfute (demo)',
            'municipal_registration' => '1234567',
            'email' => 'fiscal@demo.test',
            'zip_code' => '01310100',
            'street' => 'Avenida Paulista',
            'number' => '1000',
            'district' => 'Bela Vista',
            'city_name' => 'São Paulo',
            'city_ibge_code' => '3550308',
            'state' => 'SP',
            'tax_regime' => 'simples_nacional',
            'simples_annex' => 'III',
            'nfse_driver' => 'fake',
            'nfse_environment' => 'homologacao',
        ]);
        $company->users()->syncWithoutDetaching([$user->id => ['role' => 'owner']]);
        $user->forceFill(['current_company_id' => $company->id])->save();

        app(CurrentCompany::class)->runAs($company, function (Company $company) {
            if (! $company->certificates()->exists()) {
                app(CertificateService::class)->store($company, $this->selfSignedPfx(), 'demo', 'Certificado de demonstração', null);
            }

            ServiceProfile::query()->firstOrCreate(['name' => 'Intermediação de serviços esportivos'], [
                'national_tax_code' => '100501',
                'description_template' => 'Taxa de serviço da plataforma Sisbrasfute ({types}) referente à competência {competence} - {count} operação(ões).',
                'iss_rate' => 2.00,
                'is_default' => true,
            ]);

            $source = RevenueSource::query()->firstOrCreate(['name' => 'Sisbrasfute (base de demonstração)'], [
                'driver' => 'sisbrasfute_db',
                'connection' => ['driver' => 'sqlite', 'database' => $this->demoSourceDatabase()],
                'value_basis' => 'platform_fee',
                'grouping' => 'monthly_per_payer',
                'missing_document_policy' => 'skip',
                'auto_import' => false,
            ]);

            app(RevenueImporter::class)->sync($source);
        });

        $this->command?->info('Demo pronta: entre com demo@emissor.test / password');
    }

    private function selfSignedPfx(): string
    {
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        $csr = openssl_csr_new(['commonName' => 'PLATAFORMA ESPORTIVA DEMO LTDA:'.self::CNPJ, 'countryName' => 'BR'], $key);
        $cert = $csr instanceof \OpenSSLCertificateSigningRequest ? openssl_csr_sign($csr, null, $key, 365, ['digest_alg' => 'sha256']) : false;
        if ($cert === false) {
            throw new RuntimeException('Falha ao gerar certificado de demonstração.');
        }
        openssl_pkcs12_export($cert, $pfx, $key, 'demo');

        return $pfx;
    }

    /** Banco SQLite com o recorte do schema do Sisbrasfute e receitas fictícias. */
    private function demoSourceDatabase(): string
    {
        $path = storage_path('app/private/demo-sisbrasfute.sqlite');
        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }
        @unlink($path);
        touch($path);

        config(['database.connections.demo_sisbras' => ['driver' => 'sqlite', 'database' => $path, 'prefix' => '']]);
        $schema = Schema::connection('demo_sisbras');
        $schema->create('users', fn (Blueprint $t) => [$t->id(), $t->string('name'), $t->string('email'), $t->string('cpf', 14)->nullable()]);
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
        $schema->create('system_revenue', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('wallet_transaction_id'), $t->integer('amount_cents'), $t->string('type'), $t->timestamps()]);
        $schema->create('team_finances', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('wallet_transaction_id')->nullable(), $t->string('payer_name')->nullable(), $t->string('payer_document', 14)->nullable()]);
        $schema->create('user_payouts', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('user_id'), $t->string('owner_cpf', 14)]);
        $schema->create('team_payouts', fn (Blueprint $t) => [$t->id(), $t->unsignedBigInteger('requested_by'), $t->string('owner_cpf', 14)]);

        $db = DB::connection('demo_sisbras');
        // CPFs válidos fictícios
        $players = [
            ['Carlos Andrade', '52998224725'], ['Fernanda Lima', '11144477735'], ['Rafael Souza', '39053344705'],
            ['Juliana Costa', '86288366757'], ['Bruno Martins', '74528458007'], ['Patrícia Rocha', null],
        ];
        $ids = [];
        foreach ($players as $i => [$name, $cpf]) {
            $ids[] = $db->table('users')->insertGetId(['name' => $name, 'email' => "jogador{$i}@demo.test", 'cpf' => $cpf]);
        }

        mt_srand(42);
        for ($m = 3; $m >= 0; $m--) {
            $month = now()->subMonths($m)->startOfMonth();
            $games = $m === 0 ? 8 : 18 + mt_rand(0, 8);
            for ($g = 0; $g < $games; $g++) {
                $at = $month->addDays(mt_rand(0, $m === 0 ? max(0, now()->day - 1) : 27))->setTime(mt_rand(17, 22), 0)->toDateTimeString();
                $userId = $ids[mt_rand(0, count($ids) - 1)];
                $position = [1500, 2000, 2500, 3000][mt_rand(0, 3)];
                $system = 500;
                $bank = mt_rand(0, 1) ? 99 : 0; // Pix com custo / pagamento com saldo
                $status = mt_rand(1, 30) === 1 ? 'refunded' : 'completed';

                $tx = $db->table('wallet_transactions')->insertGetId([
                    'user_id' => $userId, 'type' => 'match_payment', 'amount_cents' => $position, 'fee_cents' => $system + $bank,
                    'system_fee_cents' => $system, 'bank_fee_cents' => $bank, 'description' => 'Pagamento de vaga em partida',
                    'status' => $status, 'metadata' => json_encode(['payment_method' => $bank ? 'pix' : 'wallet']), 'created_at' => $at, 'updated_at' => $at,
                ]);
                $db->table('system_revenue')->insert(['wallet_transaction_id' => $tx, 'amount_cents' => $system - $bank, 'type' => 'match_fee', 'created_at' => $at, 'updated_at' => $at]);
            }
        }

        return $path;
    }
}
