<?php

namespace App\Support;

use App\Models\Studio;
use App\Models\User;

class StudioOnboardingProgress
{
    public const TOTAL_STEPS = 6;

    /** @var array<int, string> */
    public const STEP_LABELS = [
        1 => 'Profile',
        2 => 'Owner',
        3 => 'Location',
        4 => 'Terms',
        5 => 'Payouts',
        6 => 'Artists',
    ];

    /**
     * @return array{
     *     total_steps: int,
     *     completed_count: int,
     *     completed_steps: list<int>,
     *     current_step: int,
     *     current_step_label: string,
     *     progress_label: string,
     *     steps: list<array{step: int, label: string, completed: bool}>
     * }
     */
    public static function for(?User $user, ?Studio $studio): array
    {
        $completedByStep = [
            1 => self::isProfileStepComplete($studio),
            2 => self::isOwnerStepComplete($user, $studio),
            3 => self::isLocationStepComplete($studio),
            4 => self::isTermsStepComplete($user),
            5 => self::isPayoutsStepComplete($studio),
            6 => $user?->on_boarding === 'yes',
        ];

        $completedSteps = array_keys(array_filter($completedByStep));
        $currentStep = self::TOTAL_STEPS;
        foreach ($completedByStep as $step => $completed) {
            if (! $completed) {
                $currentStep = $step;

                break;
            }
        }

        $steps = [];
        foreach (self::STEP_LABELS as $step => $label) {
            $steps[] = [
                'step' => $step,
                'label' => $label,
                'completed' => $completedByStep[$step],
            ];
        }

        $completedCount = count($completedSteps);

        return [
            'total_steps' => self::TOTAL_STEPS,
            'completed_count' => $completedCount,
            'completed_steps' => $completedSteps,
            'current_step' => $currentStep,
            'current_step_label' => self::STEP_LABELS[$currentStep],
            'progress_label' => "{$completedCount}/".self::TOTAL_STEPS.' steps',
            'steps' => $steps,
        ];
    }

    public static function nextIncompleteStepKey(?User $user, ?Studio $studio): string
    {
        return match (self::for($user, $studio)['current_step']) {
            1 => 'studio.onboarding.profile',
            2 => 'studio.onboarding.owner',
            3 => 'studio.onboarding.location',
            4 => 'studio.onboarding.terms',
            5 => 'studio.onboarding.payouts',
            default => 'studio.onboarding.artists',
        };
    }

    private static function isProfileStepComplete(?Studio $studio): bool
    {
        if (! $studio) {
            return false;
        }

        return trim((string) ($studio->name ?? '')) !== ''
            && trim((string) ($studio->username ?? '')) !== ''
            && trim((string) ($studio->business_phone ?? '')) !== ''
            && trim((string) ($studio->logo_url ?? '')) !== '';
    }

    private static function isOwnerStepComplete(?User $user, ?Studio $studio): bool
    {
        if (! $user || ! $studio) {
            return false;
        }

        $first = trim((string) ($user->first_name ?? ''));
        $last = trim((string) ($user->last_name ?? ''));
        $phone = trim((string) ($user->phone_number ?? ''));

        return $first !== ''
            && strcasecmp($first, 'Studio') !== 0
            && $last !== ''
            && $phone !== ''
            && $studio->owner_is_artist !== null
            && trim((string) ($studio->image_url ?? '')) !== '';
    }

    private static function isLocationStepComplete(?Studio $studio): bool
    {
        if (! $studio) {
            return false;
        }

        return trim((string) ($studio->studio_type ?? '')) !== ''
            && trim((string) ($studio->street_name ?? '')) !== ''
            && trim((string) ($studio->city ?? '')) !== ''
            && trim((string) ($studio->country ?? '')) !== '';
    }

    /**
     * Terms is complete only after an explicit save (completed_steps includes 4),
     * or when progress already points at step 4+.
     * Do not infer from offers_* — those default to true on studio create.
     */
    private static function isTermsStepComplete(?User $user): bool
    {
        $detail = $user?->userDetail;
        if (! $detail) {
            return false;
        }

        $currentStep = (int) ($detail->current_step ?? 0);
        if ($currentStep >= 4) {
            return true;
        }

        return in_array(4, self::normalizeCompletedSteps($detail->completed_steps ?? []), true);
    }

    /**
     * Persist Terms completion on the studio owner's user_details row.
     */
    public static function markTermsStepComplete(User $user): void
    {
        $detail = $user->userDetail;
        if (! $detail) {
            $detail = $user->userDetail()->create(['user_id' => $user->id]);
            $user->setRelation('userDetail', $detail);
        }

        $completed = self::normalizeCompletedSteps($detail->completed_steps ?? []);
        if (! in_array(4, $completed, true)) {
            $completed[] = 4;
            sort($completed);
        }

        $currentStep = max(5, (int) ($detail->current_step ?? 0));

        $detail->forceFill([
            'completed_steps' => array_values($completed),
            'current_step' => $currentStep,
        ])->save();
    }

    /**
     * @param  mixed  $completedSteps
     * @return list<int>
     */
    private static function normalizeCompletedSteps($completedSteps): array
    {
        if (! is_array($completedSteps)) {
            return [];
        }

        $normalized = [];
        foreach ($completedSteps as $step) {
            $step = (int) $step;
            if ($step >= 1 && $step <= self::TOTAL_STEPS) {
                $normalized[] = $step;
            }
        }

        sort($normalized);

        return array_values(array_unique($normalized));
    }

    private static function isPayoutsStepComplete(?Studio $studio): bool
    {
        if (! $studio) {
            return false;
        }

        return trim((string) ($studio->currency ?? '')) !== ''
            && trim((string) ($studio->business_type ?? '')) !== '';
    }
}
