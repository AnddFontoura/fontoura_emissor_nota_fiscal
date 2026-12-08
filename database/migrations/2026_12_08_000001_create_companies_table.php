<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Empresas emissoras (tenants). Cada empresa tem seus dados fiscais, seu
 * regime tributário, sua numeração de DPS e seus certificados.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('legal_name');                       // Razão social
            $table->string('trade_name')->nullable();           // Nome fantasia
            $table->string('cnpj', 14)->unique();               // somente dígitos
            $table->string('municipal_registration', 20)->nullable(); // Inscrição municipal
            $table->string('state_registration', 20)->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();

            // Endereço do prestador
            $table->string('zip_code', 8)->nullable();
            $table->string('street')->nullable();
            $table->string('number', 20)->nullable();
            $table->string('complement')->nullable();
            $table->string('district')->nullable();
            $table->string('city_name')->nullable();
            $table->string('city_ibge_code', 7);                // cLocEmi / município de incidência
            $table->string('state', 2);

            // Regime tributário (ver App\Enums\TaxRegime)
            $table->string('tax_regime')->default('simples_nacional');
            $table->string('simples_annex', 3)->nullable();     // III ou V (Simples, prestação de serviço)
            $table->boolean('use_fator_r')->default(true);      // decide o anexo pelo Fator R quando houver folha
            $table->unsignedTinyInteger('special_tax_regime')->default(0); // regEspTrib da DPS
            $table->unsignedInteger('mei_monthly_das_cents')->nullable();   // valor fixo do DAS-MEI

            // Emissão de NFS-e
            $table->string('nfse_driver')->default('fake');     // nacional | fake
            $table->string('nfse_environment')->default('homologacao'); // homologacao | producao
            $table->string('dps_series', 5)->default('1');
            $table->unsignedBigInteger('next_dps_number')->default(1);

            $table->boolean('active')->default(true);
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('company_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('role')->default('operator');        // owner | admin | operator | viewer
            $table->timestamps();
            $table->unique(['company_id', 'user_id']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('current_company_id')->nullable()->after('email')
                ->constrained('companies')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('current_company_id');
        });
        Schema::dropIfExists('company_user');
        Schema::dropIfExists('companies');
    }
};
