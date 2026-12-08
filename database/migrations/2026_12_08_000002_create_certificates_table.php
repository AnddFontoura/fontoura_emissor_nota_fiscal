<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certificados digitais A1 (ICP-Brasil) por empresa. O conteúdo do .pfx e a
 * senha ficam CRIPTOGRAFADOS com a APP_KEY (cast "encrypted"): nunca vão para o
 * disco em claro. Uma empresa pode ter vários (renovação), com um ativo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('certificates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('alias')->nullable();
            $table->longText('pfx');                // base64 do .pfx, criptografado
            $table->text('password');               // criptografado
            $table->string('subject_name');
            $table->string('issuer_name')->nullable();
            $table->string('document', 14)->nullable(); // CNPJ extraído do certificado
            $table->string('serial_number')->nullable();
            $table->string('thumbprint', 64);       // SHA-1 do certificado (identificação)
            $table->timestamp('valid_from');
            $table->timestamp('valid_to');
            $table->boolean('is_active')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['company_id', 'thumbprint']);
            $table->index(['company_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('certificates');
    }
};
