<?php

namespace App\Sources;

use App\Models\RevenueSource;

interface RevenueSourceDriver
{
    /** Valida a conexão; lança exceção com mensagem amigável em caso de erro. */
    public function test(RevenueSource $source): string;

    /**
     * Receitas com id externo maior que o cursor, em ordem crescente.
     *
     * @return list<SourceRecord>
     */
    public function fetch(RevenueSource $source, int $cursor, int $limit): array;

    /**
     * Status atual na origem das transações informadas (para detectar estornos).
     *
     * @param  list<string>  $transactionIds
     * @return array<string, string> transactionId => status
     */
    public function statuses(RevenueSource $source, array $transactionIds): array;

    /** @return array<string, string> tipo => rótulo */
    public function revenueTypes(): array;
}
