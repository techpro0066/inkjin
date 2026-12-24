<?php

namespace App\Services;

use App\Models\Studio;
use App\Models\User;
use App\Models\UserStudio;
use Illuminate\Validation\ValidationException;

/**
 * Guard used wherever an artist becomes linked to a studio: the artist must fit in what the
 * studio's plan allows and has already paid for (pending invites count; guests don't). Charging
 * for an extra artist happens before this, when the studio adds them
 * (PlanBillingService::reserveExtraArtist).
 */
class StudioArtistLimit
{
    /** Founding / no plan / when a plan sets no number. */
    public const MAX_LINKED_ARTISTS = StudioArtistSeats::DEFAULT_INCLUDED;

    public function __construct(private readonly StudioArtistSeats $seats) {}

    public function ensureCanLink(
        int $studioId,
        ?int $artistUserId = null,
        string $errorField = 'artist',
        ?int $exceptUserStudioId = null,
    ): void {
        if (! UserStudio::tableReady()) {
            return;
        }

        $email = null;
        if ($artistUserId !== null) {
            $artist = User::query()->find($artistUserId);
            if ($artist?->role === 'studio') {
                return;
            }
            $email = $artist?->email;

            $alreadyLinked = UserStudio::query()
                ->where('studio_id', $studioId)
                ->where('user_id', $artistUserId)
                ->where('status', UserStudio::STATUS_ACTIVE)
                ->when($exceptUserStudioId !== null, fn ($query) => $query->where('id', '!=', $exceptUserStudioId))
                ->exists();

            if ($alreadyLinked) {
                return;
            }
        }

        $studio = Studio::query()->find($studioId);
        if (! $studio) {
            return;
        }

        $state = $this->seats->state($studio, $artistUserId, $email, $exceptUserStudioId);
        if ($state['count'] + 1 > $state['max_without_paying']) {
            throw ValidationException::withMessages([
                $errorField => $state['extras_allowed']
                    ? 'Add this artist from your studio’s Artists page first, so the extra artist can be paid for.'
                    : $this->seats->limitMessage($state),
            ]);
        }
    }

    public function countLinkedArtists(int $studioId, ?int $exceptUserStudioId = null): int
    {
        return $this->seats->count($studioId, null, null, $exceptUserStudioId);
    }
}
