<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Apuração mensal de tributos (a "guia"). A base de cálculo é a RECEITA DA
 * PLATAFORMA (NFS-e autorizadas + receita própria ainda sem nota), nunca o
 * total arrecadado — o valor das vagas pertence aos times e só transita pela conta.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tax_assessments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->date('competence');
            $table->string('tax_regime');
            $table->string('status')->default('open');       // open | closed | paid

            // Transparência: arrecadado x receita própria x base
            $table->bigInteger('gross_collected_cents')->default(0); // total movimentado na origem
            $table->bigInteger('platform_revenue_cents')->default(0); // taxas pagas à plataforma
            $table->bigInteger('net_profit_cents')->default(0);      // taxas - custo bancário
            $table->bigInteger('invoiced_revenue_cents')->default(0); // soma das NFS-e autorizadas
            $table->bigInteger('unbilled_revenue_cents')->default(0); // receita própria ainda sem nota
            $table->bigInteger('tax_base_cents')->default(0);        // faturado + não faturado
            $table->unsignedInteger('invoice_count')->default(0);

            // Simples Nacional
            $table->bigInteger('rbt12_cents')->nullable();
            $table->bigInteger('rbt12_override_cents')->nullable(); // receita anterior ao sistema
            $table->bigInteger('payroll12_cents')->nullable();      // folha 12m (Fator R)
            $table->string('annex', 3)->nullable();
            $table->unsignedTinyInteger('bracket')->nullable();
            $table->decimal('nominal_rate', 8, 4)->nullable();
            $table->decimal('effective_rate', 8, 4)->nullable();

            $table->bigInteger('tax_amount_cents')->default(0);
            $table->json('breakdown')->nullable();           // tributo => centavos
            $table->json('notes')->nullable();
            $table->date('due_date')->nullable();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('payment_reference')->nullable(); // nº do DAS/DARF pago
            $table->timestamps();

            $table->unique(['company_id', 'competence']);
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action');
            $table->nullableMorphs('subject');
            $table->json('context')->nullable();
            $table->string('ip', 45)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['company_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_logs');
        Schema::dropIfExists('tax_assessments');
    }
};
