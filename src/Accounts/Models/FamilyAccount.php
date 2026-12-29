<?php

declare(strict_types=1);

namespace Fam\Accounts\Models;

use App\Models\User;
use Database\Factories\FamilyAccountFactory;
use Fam\Families\Models\Family;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link that shares an account with a family.
 */
#[UseFactory(FamilyAccountFactory::class)]
class FamilyAccount extends Model
{
    /** @use HasFactory<FamilyAccountFactory> */
    use HasFactory;

    protected $table = 'account_family';

    protected $guarded = [];

    /**
     * @return BelongsTo<Family, $this>
     */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'family_id');
    }

    /**
     * @return BelongsTo<Account, $this>
     */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    /**
     * Links the user may remove: those on a family they own or those sharing an account they own.
     *
     * @param  Builder<FamilyAccount>  $query
     * @return Builder<FamilyAccount>
     */
    public function scopeManageableBy(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query
                ->whereHas('family', fn (Builder $family) => $family->where('user_id', $user->id))
                ->orWhereHas('account', fn (Builder $account) => $account->where('user_id', $user->id));
        });
    }
}
