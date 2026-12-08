<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Origens de receita de cada empresa. Hoje o driver é "sisbrasfute_db"
 * (leitura direta, somente leitura, do banco do Sisbrasfute); o contrato
 * App\Sources\RevenueSourceDriver permite outros (API, CSV...).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenue_sources', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('driver')->default('sisbrasfute_db');
            $table->text('connection');                     // credenciais, criptografadas (encrypted:array)
            $table->json('revenue_types')->nullable();      // filtro de tipos (null = todos)
            // Base do valor da nota: o que o pagador pagou à plataforma
            // (system_fee) ou o lucro líquido (system_fee - taxa bancária).
            $table->string('value_basis')->default('platform_fee');
            // Uma nota por transação ou uma nota mensal por pagador.
            $table->string('grouping')->default('monthly_per_payer');
            // Pagador sem CPF/CNPJ: pular ou emitir com tomador não identificado.
            $table->string('missing_document_policy')->default('skip');
            $table->date('import_from')->nullable();        // ignora receitas anteriores
            $table->boolean('auto_import')->default(true);
            $table->boolean('auto_issue')->default(false);
            $table->unsignedTinyInteger('issue_day')->default(1); // dia do mês para emitir as mensais
            $table->unsignedBigInteger('cursor')->default(0);    // último system_revenue.id importado
            $table->timestamp('last_synced_at')->nullable();
            $table->text('last_error')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_sources');
    }
};
