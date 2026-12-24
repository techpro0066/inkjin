<?php

namespace App\Services;

use App\Models\Studio;
use App\Models\User;
use App\Models\UserStudio;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Studios that are on Bookpay (they have a studio account), as artists find them: artist
 * onboarding (Studio step) and Settings → Change studio. Also sends an artist's join request.
 */
class BookpayStudioDirectory
{
    public function __construct(private readonly StudioArtistLimit $artistLimit) {}

    /**
     * Match by studio name or city. An email only matches in full, so studio emails can't be
     * guessed letter by letter.
     *
     * @return array<int, array<string, mixed>>
     */
    public function search(string $q, int $limit = 12): array
    {
        $q = trim($q);
        if (mb_strlen($q) < 2) {
            return [];
        }

        $like = '%'.addcslashes($q, '%_\\').'%';
        $email = filter_var($q, FILTER_VALIDATE_EMAIL) ? mb_strtolower($q) : null;

        return Studio::query()
            ->whereNotNull('user_id')
            ->where('user_id', '>', 0)
            ->whereHas('user', fn ($query) => $query->where('role', 'studio'))
            ->where(function ($query) use ($like, $email) {
                $query->where('name', 'like', $like)->orWhere('city', 'like', $like);
                if ($email !== null) {
                    $query->orWhere('email', $email);
                }
            })
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'address', 'street_name', 'street_number', 'city', 'state', 'postal_code', 'country', 'studio_type', 'google_maps_link', 'user_id'])
            ->map(fn (Studio $studio): array => $this->present($studio))
            ->values()
            ->all();
    }

    /** @return array<string, mixed> */
    public function present(Studio $studio): array
    {
        $name = trim((string) $studio->name);
        $street = trim(trim((string) ($studio->street_number ?? '')).' '.trim((string) ($studio->street_name ?? '')));
        $address = implode(', ', array_values(array_filter([
            trim((string) ($studio->address ?? '')) !== '' ? trim((string) $studio->address) : ($street !== '' ? $street : null),
            trim((string) ($studio->city ?? '')),
            trim((string) ($studio->postal_code ?? '')),
            trim((string) ($studio->country ?? '')),
        ], fn ($part) => $part !== null && $part !== '')));

        return [
            'id' => $studio->id,
            'name' => $name,
            'ini' => strtoupper(mb_substr(preg_replace('/\s+/', '', $name) ?: 'ST', 0, 2)),
            'city' => (string) ($studio->city ?? ''),
            'address' => $address,
            'type' => self::typeLabel($studio->studio_type),
            'workspace_type' => self::workspaceType($studio->studio_type),
            'maps' => $studio->google_maps_link ?: null,
            'on_bookpay' => true,
            'has_owner' => ! empty($studio->user_id),
            // No room for another artist on the studio's plan (a paid plan with extra artists has room).
            'full' => ! app(StudioArtistSeats::class)->canAdd($studio),
        ];
    }

    /**
     * Onboarding: the artist works at this Bookpay studio. Their answer to the Studio step becomes
     * a join request the studio approves (Studio → Artists). Earlier onboarding answers (a
     * manual workplace, or a request to another studio) are replaced.
     *
     * @return array{link: UserStudio, sent: bool} sent = the studio was notified now
     */
    public function requestJoinFromOnboarding(User $artist, Studio $studio, ?string $relationship): array
    {
        if (empty($studio->user_id)) {
            throw ValidationException::withMessages(['studio_id' => 'This studio is not on Bookpay.']);
        }

        $alreadyActive = UserStudio::query()
            ->where('user_id', $artist->id)
            ->where('studio_id', $studio->id)
            ->where('status', UserStudio::STATUS_ACTIVE)
            ->first();
        if ($alreadyActive) {
            return ['link' => $alreadyActive, 'sent' => false];
        }

        // A full studio can't approve the request: tell the artist now.
        $seat = app(StudioArtistSeats::class)->state($studio, (int) $artist->id, $artist->email);
        if ($seat['count'] + 1 > $seat['limit']) {
            throw ValidationException::withMessages([
                'studio_id' => "{$studio->name} has no free artist spots right now. Ask the studio to make room, or choose an option under “Can’t find it?”.",
            ]);
        }

        $relationship = in_array($relationship, UserStudio::RELATIONSHIP_TYPES, true) ? $relationship : null;

        [$link, $wasPending] = DB::transaction(function () use ($artist, $studio, $relationship): array {
            // Replace earlier onboarding answers: manual workplace(s) and requests to other studios.
            UserStudio::query()
                ->where('user_id', $artist->id)
                ->where(function ($query) use ($studio) {
                    $query->where(fn ($q) => $q->where('status', UserStudio::STATUS_ACTIVE)->whereNull('studio_id'))
                        ->orWhere(fn ($q) => $q->where('status', UserStudio::STATUS_JOIN_PENDING)->where('studio_id', '!=', $studio->id));
                })
                ->update(['status' => UserStudio::STATUS_INACTIVE, 'updated_at' => now()]);

            $link = UserStudio::findReusableForUser((int) $artist->id, null, (int) $studio->id)
                ?? new UserStudio(['user_id' => (int) $artist->id]);
            $wasPending = $link->exists && (int) $link->status === UserStudio::STATUS_JOIN_PENDING;

            $link->fill([
                'status' => UserStudio::STATUS_JOIN_PENDING,
                'studio_id' => $studio->id,
                'connection_type' => UserStudio::CONNECTION_ON_BOOKPAY,
                'studio_name' => $studio->name,
                'studio_address' => $studio->address,
                'street_name' => $studio->street_name,
                'street_number' => $studio->street_number,
                'city' => $studio->city,
                'state' => $studio->state,
                'postal_code' => $studio->postal_code,
                'country' => $studio->country,
                'google_maps_link' => $studio->google_maps_link,
                'workspace_type' => self::workspaceType($studio->studio_type),
                'relationship' => $relationship,
                'payout' => false, // paid directly; the studio can propose a revenue split when it accepts
                'revenue_split' => null,
            ]);
            $link->save();

            return [$link, $wasPending];
        });

        // Going back and saving the step again doesn't email the studio twice.
        $sent = ! $wasPending && app(ArtistStudioJoinRequestNotifier::class)->send($artist, $link, $studio, false);

        return ['link' => $link, 'sent' => $sent];
    }

    /** Onboarding: the artist chose a manual workplace instead, so drop their pending join requests. */
    public function cancelPendingJoins(User $artist): void
    {
        if (! UserStudio::tableReady()) {
            return;
        }

        UserStudio::query()
            ->where('user_id', $artist->id)
            ->where('status', UserStudio::STATUS_JOIN_PENDING)
            ->update(['status' => UserStudio::STATUS_INACTIVE, 'updated_at' => now()]);
    }

    /** The artist's open join request from onboarding, if any. */
    public function pendingJoin(User $artist): ?UserStudio
    {
        if (! UserStudio::tableReady()) {
            return null;
        }

        return UserStudio::query()
            ->where('user_id', $artist->id)
            ->where('status', UserStudio::STATUS_JOIN_PENDING)
            ->whereNotNull('studio_id')
            ->latest('id')
            ->first();
    }

    public static function workspaceType(?string $type): string
    {
        $type = strtolower(trim((string) $type));

        return match (true) {
            in_array($type, ['private', 'private studio'], true) => 'private',
            in_array($type, ['home', 'home studio'], true) => 'home',
            $type === 'collective' => 'collective',
            default => 'shop',
        };
    }

    public static function typeLabel(?string $type): string
    {
        return match (self::workspaceType($type)) {
            'private' => 'Private Studio',
            'home' => 'Home Studio',
            'collective' => 'Collective',
            default => 'Tattoo Shop',
        };
    }
}
