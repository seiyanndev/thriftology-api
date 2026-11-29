<?php

namespace App\Models;

use Database\Factories\ProfileFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * A Thriftology user. The id is the Supabase Auth user id, so no passwords are stored here.
 */
#[Fillable(['display_name', 'currency'])]
class Profile extends Model implements AuthenticatableContract
{
    /** @use HasFactory<ProfileFactory> */
    use Authenticatable, HasFactory;

    public const DISPLAY_NAME_MAX_LENGTH = 80;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return HasMany<Item, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(Item::class, 'user_id');
    }

    /**
     * Find the profile for a Supabase user, creating it on their first request.
     */
    public static function findOrCreateForSupabaseUser(string $userId, ?string $displayName): self
    {
        $existing = static::query()->find($userId);

        if ($existing !== null) {
            return $existing;
        }

        $profile = new static([
            'display_name' => $displayName === null ? null : Str::limit(trim($displayName), self::DISPLAY_NAME_MAX_LENGTH, ''),
        ]);
        $profile->id = $userId;

        try {
            $profile->save();
        } catch (UniqueConstraintViolationException) {
            // Two first requests raced; the other one created it.
            return static::query()->findOrFail($userId);
        }

        return $profile->refresh();
    }
}
