<?php

declare(strict_types=1);

namespace Fam\Families\Models;

use App\Models\User;
use Database\Factories\FamilyMemberFactory;
use Fam\BaseModel;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Membership of a user in a family. The family owner is not stored as a member.
 */
#[UseFactory(FamilyMemberFactory::class)]
class FamilyMember extends BaseModel
{
    /** @use HasFactory<FamilyMemberFactory> */
    use HasFactory;

    protected $table = 'family_members';

    protected $guarded = [];

    /**
     * @return BelongsTo<Family, $this>
     */
    public function family(): BelongsTo
    {
        return $this->belongsTo(Family::class, 'family_id');
    }

    /**
     * @return BelongsTo<MemberType, $this>
     */
    public function memberType(): BelongsTo
    {
        return $this->belongsTo(MemberType::class, 'member_type_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function invitedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_by');
    }
}
