<?php

declare(strict_types=1);

namespace Fam\Families\Models;

use App\Models\User;
use Database\Factories\FamilyFactory;
use Fam\BaseModel;
use Fam\Categories\Models\Category;
use Fam\Families\Enums\MemberTypeName;
use Fam\Families\Observers\FamilyObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[UseFactory(FamilyFactory::class)]
#[ObservedBy(FamilyObserver::class)]
class Family extends BaseModel
{
    /** @use HasFactory<FamilyFactory> */
    use HasFactory;

    use HasUuids;

    protected $table = 'families';

    protected $guarded = [];

    /**
     * Keep the auto-incrementing primary key and generate the uuid column instead.
     *
     * @return array<int, string>
     */
    public function uniqueIds(): array
    {
        return ['uuid'];
    }

    /**
     * @return BelongsToMany<User, $this>
     */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'family_members', 'family_id', 'user_id')
            ->withPivot(['member_type_id', 'invited_by'])
            ->withTimestamps();
    }

    /**
     * @return HasMany<FamilyMember, $this>
     */
    public function familyMembers(): HasMany
    {
        return $this->hasMany(FamilyMember::class, 'family_id');
    }

    /**
     * Whether the user can manage the members of the family: its owner and its admins.
     */
    public function isManagedBy(User $user): bool
    {
        if ($this->user_id === $user->id) {
            return true;
        }

        return $this->familyMembers()
            ->where('user_id', $user->id)
            ->whereHas('memberType', fn (Builder $memberType) => $memberType->where('name', MemberTypeName::Admin->value))
            ->exists();
    }

    /**
     * Categories currently shared with the family.
     *
     * @return BelongsToMany<Category, $this>
     */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class, 'families_categories', 'families_id', 'categories_id')
            ->withTimestamps()
            ->wherePivotNull('deleted_at');
    }

    /**
     * @return HasOne<FamilyShareLink, $this>
     */
    public function shareLink(): HasOne
    {
        return $this->hasOne(FamilyShareLink::class, 'families_id');
    }

    /**
     * @param  Builder<Family>  $query
     * @return Builder<Family>
     */
    public function scopeOwnedBy(Builder $query, User $user): Builder
    {
        return $query->where('user_id', $user->id);
    }

    /**
     * Families the user owns or is a member of.
     *
     * @param  Builder<Family>  $query
     * @return Builder<Family>
     */
    public function scopeAccessibleBy(Builder $query, User $user): Builder
    {
        return $query->where(function (Builder $query) use ($user): void {
            $query
                ->where('user_id', $user->id)
                ->orWhereHas('members', fn (Builder $members) => $members->whereKey($user->id));
        });
    }
}
