<?php

namespace App\Models;

use App\Tenancy\CurrentCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['company_id', 'user_id', 'action', 'subject_type', 'subject_id', 'context', 'ip'];

    protected function casts(): array
    {
        return ['context' => 'array'];
    }

    public static function record(string $action, ?Model $subject = null, array $context = []): self
    {
        return static::create([
            'company_id' => app(CurrentCompany::class)->id(),
            'user_id' => auth()->id(),
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'context' => $context ?: null,
            'ip' => app()->runningInConsole() ? null : request()->ip(),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
