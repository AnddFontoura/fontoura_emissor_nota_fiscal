<?php

namespace App\Nfse;

final class GatewayResult
{
    /**
     * @param  list<array{code: string|null, message: string}>  $messages
     */
    public function __construct(
        public readonly bool $success,
        public readonly ?string $accessKey = null,
        public readonly ?string $nfseNumber = null,
        public readonly ?string $nfseXml = null,
        public readonly array $messages = [],
        public readonly ?int $httpStatus = null,
        public readonly bool $retryable = false,   // falha técnica (rede/5xx): pode tentar de novo
        public readonly bool $notFound = false,
        public readonly array $raw = [],
    ) {}

    /** @param  list<array{code: string|null, message: string}>  $messages */
    public static function failure(string $message, bool $retryable = false, ?int $httpStatus = null, array $messages = [], array $raw = []): self
    {
        return new self(
            success: false,
            messages: $messages !== [] ? $messages : [['code' => null, 'message' => $message]],
            httpStatus: $httpStatus,
            retryable: $retryable,
            raw: $raw,
        );
    }

    public function summary(): string
    {
        return collect($this->messages)
            ->map(fn ($m) => trim(($m['code'] ? "[{$m['code']}] " : '').$m['message']))
            ->implode(' | ');
    }
}
