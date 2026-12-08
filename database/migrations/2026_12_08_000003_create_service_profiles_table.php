<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perfis de serviço: como cada tipo de receita da plataforma vira serviço na
 * NFS-e (código de tributação nacional, descrição, alíquota de ISS...). Ex.:
 * taxa de inscrição em partida, taxa da loja e taxa de saque podem ter códigos
 * e descrições diferentes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_profiles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('national_tax_code', 6);          // cTribNac (item LC 116: ex. 010301)
            $table->string('municipal_tax_code', 3)->nullable(); // cTribMun
            $table->string('nbs_code', 9)->nullable();       // cNBS
            $table->string('description_template', 2000);    // aceita {payer}, {competence}, {count}, {types}
            $table->decimal('iss_rate', 5, 2)->default(0);   // % ISS (ex.: 2.00)
            $table->boolean('iss_withheld')->default(false); // tpRetISSQN = 2 quando retido pelo tomador
            $table->json('revenue_types')->nullable();       // tipos de receita atendidos (null = todos)
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_profiles');
    }
};
