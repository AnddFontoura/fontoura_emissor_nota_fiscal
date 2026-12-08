<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $invoice_id
 * @property string $type
 * @property bool $success
 * @property int|null $http_status
 * @property string|null $message
 * @property array<string, mixed>|null $payload
 * @property int|null $user_id
 * @property CarbonImmutable|null $created_at
 */
class InvoiceEvent extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['invoice_id', 'type', 'success', 'http_status', 'message', 'payload', 'user_id'];

    protected function casts(): array
    {
        return ['success' => 'boolean', 'payload' => 'array'];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
