<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'email',
    'role',
    'token_hash',
    'invited_by_user_id',
    'expires_at',
    'accepted_at',
    'revoked_at',
    'accepted_user_id',
])]
class UserInvitation extends Model
{
    public const string STATUS_PENDING = 'PENDING';

    public const string STATUS_ACCEPTED = 'ACCEPTED';

    public const string STATUS_REVOKED = 'REVOKED';

    public const string STATUS_EXPIRED = 'EXPIRED';

    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by_user_id');
    }

    public function acceptedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'accepted_user_id');
    }

    public function status(): string
    {
        if ($this->accepted_at !== null) {
            return self::STATUS_ACCEPTED;
        }

        if ($this->revoked_at !== null) {
            return self::STATUS_REVOKED;
        }

        if ($this->expires_at->isPast()) {
            return self::STATUS_EXPIRED;
        }

        return self::STATUS_PENDING;
    }

    public function isUsable(): bool
    {
        return $this->status() === self::STATUS_PENDING;
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'accepted_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }
}
