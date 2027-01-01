<?php

namespace App\Services\Dashboard;

use Feeder\Core\Enums\UserStatus;
use Feeder\Core\Enums\UserType;
use Feeder\Core\Models\ReferralRelationship;
use Feeder\Core\Models\User;
use Feeder\Core\Services\Referral\ReferralService;

/**
 * Reseller dashboard My Team card.
 *
 * Team scope: direct referrals only (referral_relationships.parent_user_id = actor).
 * Active / inactive: users.status ACTIVE vs not ACTIVE (same account-status mapping
 * used by AgentViewData::uiStatus). Active + Inactive always equals Team Members.
 * Referral link: existing referral_codes row for the actor; never creates a new code.
 */
class ResellerDashboardMyTeamService
{
    public function __construct(
        private readonly ReferralService $referralService,
    ) {}

    /**
     * @return array{
     *     team_members: int,
     *     active_members: int,
     *     inactive_members: int,
     *     referral_link: string|null
     * }
     */
    public function summaryFor(User $actor): array
    {
        $empty = [
            'team_members' => 0,
            'active_members' => 0,
            'inactive_members' => 0,
            'referral_link' => null,
        ];

        if ((int) ($actor->company_id ?? 0) <= 0) {
            return $empty;
        }

        $userType = $actor->user_type instanceof UserType
            ? $actor->user_type->value
            : (string) $actor->user_type;

        if ($userType !== UserType::OWNER->value) {
            return $empty;
        }

        $counts = $this->directMemberCounts((int) $actor->id);

        return [
            'team_members' => $counts['team_members'],
            'active_members' => $counts['active_members'],
            'inactive_members' => $counts['inactive_members'],
            'referral_link' => $this->existingReferralLink($actor),
        ];
    }

    /**
     * @return array{team_members: int, active_members: int, inactive_members: int}
     */
    private function directMemberCounts(int $parentUserId): array
    {
        $row = ReferralRelationship::query()
            ->join('users as u', 'u.id', '=', 'referral_relationships.child_user_id')
            ->whereNull('u.deleted_at')
            ->where('referral_relationships.parent_user_id', $parentUserId)
            ->toBase()
            ->selectRaw(
                'COUNT(*) as team_members, SUM(CASE WHEN u.status = ? THEN 1 ELSE 0 END) as active_members',
                [UserStatus::ACTIVE->value]
            )
            ->first();

        $teamMembers = (int) ($row->team_members ?? 0);
        $activeMembers = (int) ($row->active_members ?? 0);

        return [
            'team_members' => $teamMembers,
            'active_members' => $activeMembers,
            'inactive_members' => $teamMembers - $activeMembers,
        ];
    }

    private function existingReferralLink(User $actor): ?string
    {
        $actor->loadMissing('referralCode');

        $referralCode = $actor->referralCode;
        if ($referralCode === null || $referralCode->trashed()) {
            return null;
        }

        $code = trim((string) $referralCode->code);
        if ($code === '') {
            return null;
        }

        return $this->referralService->registrationUrl($code)
            ?? route('reseller.registration.create', ['ref' => $code]);
    }
}
