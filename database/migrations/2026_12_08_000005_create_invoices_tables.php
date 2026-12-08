<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('revenue_source_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_profile_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('certificate_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status')->default('draft');     // App\Enums\InvoiceStatus
            $table->string('driver');
            $table->string('environment');
            $table->date('competence');                     // dCompet
            $table->string('dps_series', 5)->nullable();
            $table->unsignedBigInteger('dps_number')->nullable();
            $table->string('dps_id', 45)->nullable();

            // Tomador (o jogador/usuário que pagou a plataforma)
            $table->string('taker_name')->nullable();
            $table->string('taker_document', 14)->nullable();
            $table->string('taker_email')->nullable();
            $table->string('taker_external_id')->nullable();

            // Serviço e valores
            $table->string('national_tax_code', 6);
            $table->string('municipal_tax_code', 3)->nullable();
            $table->string('nbs_code', 9)->nullable();
            $table->string('description', 2000);
            $table->unsignedBigInteger('amount_cents');
            $table->decimal('iss_rate', 5, 2)->default(0);
            $table->unsignedBigInteger('iss_amount_cents')->default(0);
            $table->boolean('iss_withheld')->default(false);

            // Retorno da prefeitura / Sefin Nacional
            $table->string('access_key', 50)->nullable()->unique(); // chave de acesso da NFS-e
            $table->string('nfse_number')->nullable();
            $table->timestamp('issued_at')->nullable();
            $table->string('dps_xml_path')->nullable();
            $table->string('nfse_xml_path')->nullable();
            $table->json('messages')->nullable();           // erros/alertas
            $table->unsignedSmallInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->boolean('needs_cancellation')->default(false); // receita estornada após a emissão
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['company_id', 'environment', 'dps_series', 'dps_number']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'competence']);
        });

        Schema::create('revenue_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('revenue_source_id')->constrained()->cascadeOnDelete();
            $table->string('external_id');                  // system_revenue.id
            $table->string('external_transaction_id')->nullable(); // wallet_transactions.id
            $table->string('revenue_type');                 // match_fee, store_fee, deposit_fee...
            $table->string('description')->nullable();
            $table->timestamp('occurred_at');
            $table->date('competence');                     // 1º dia do mês

            $table->string('payer_external_id')->nullable();
            $table->string('payer_name')->nullable();
            $table->string('payer_document', 14)->nullable();
            $table->string('payer_email')->nullable();

            // Quebra financeira (centavos)
            $table->bigInteger('gross_amount_cents')->default(0);  // total movimentado (inclui valor do time)
            $table->bigInteger('platform_fee_cents')->default(0);  // pago à plataforma
            $table->bigInteger('bank_fee_cents')->default(0);      // custo de adquirência
            $table->bigInteger('net_profit_cents')->default(0);    // lucro (platform - bank)
            $table->bigInteger('taxable_amount_cents')->default(0); // base da nota, conforme value_basis

            $table->string('status')->default('pending');   // App\Enums\RevenueEntryStatus
            $table->string('status_reason')->nullable();
            $table->string('source_status')->nullable();    // status da transação na origem
            $table->foreignId('invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->json('raw')->nullable();
            $table->timestamps();

            $table->unique(['revenue_source_id', 'external_id']);
            $table->index(['company_id', 'status', 'competence']);
            $table->index(['company_id', 'payer_document']);
        });

        Schema::create('invoice_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->string('type');                         // emission | query | cancellation | status
            $table->boolean('success');
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->string('message', 2000)->nullable();
            $table->json('payload')->nullable();            // resposta (sem dados sensíveis)
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoice_events');
        Schema::dropIfExists('revenue_entries');
        Schema::dropIfExists('invoices');
    }
};
