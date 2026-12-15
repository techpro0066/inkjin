<?php

namespace App\Models;

use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<\Database\Factories\UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'first_name',
        'last_name',
        'email',
        'phone_number',
        'password',
        'must_set_password',
        'role',
        'studio_registration_source',
        'on_boarding',
        'on_app',
        'app_id',
        'email_verified_at',
        'country_user_belongs_in',
        'hear_about_us',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'deleted_at' => 'datetime',
            'deactivated_at' => 'datetime',
            'last_login_at' => 'datetime',
            'password' => 'hashed',
            'must_set_password' => 'boolean',
            'on_app' => 'boolean',
        ];
    }

    public function isDeleted(): bool
    {
        return $this->deleted_at !== null;
    }

    public function isDeactivated(): bool
    {
        return $this->deactivated_at !== null;
    }

    /**
     * Deactivated accounts keep dashboard access but cannot create new payment links.
     */
    public function paymentLinkCreationBlockedMessage(): string
    {
        return 'Your account is deactivated. You can’t create new payment links, but existing ones still work for clients to pay.';
    }

    /**
     * Artist/studio accounts that clients can see on public pages.
     */
    public function isPubliclyVisible(): bool
    {
        if (! in_array($this->role, ['artist', 'studio'], true)) {
            return false;
        }

        return $this->on_boarding === 'yes'
            && ! $this->isDeleted()
            && ! $this->isDeactivated();
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<User>  $query
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    public function scopeNotDeleted($query)
    {
        return $query->whereNull($query->getModel()->getTable().'.deleted_at');
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<User>  $query
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    public function scopeNotDeactivated($query)
    {
        return $query->whereNull($query->getModel()->getTable().'.deactivated_at');
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<User>  $query
     * @return \Illuminate\Database\Eloquent\Builder<User>
     */
    public function scopePubliclyVisible($query)
    {
        return $query->notDeleted()
            ->notDeactivated()
            ->where('on_boarding', 'yes')
            ->whereIn('role', ['artist', 'studio']);
    }

    /**
     * Send the email verification notification.
     *
     * @return void
     */
    public function sendEmailVerificationNotification()
    {
        $this->notify(new \App\Notifications\VerifyEmailNotification);
    }

    /**
     * Send the password reset notification.
     *
     * @param  string  $token
     * @return void
     */
    public function sendPasswordResetNotification($token)
    {
        $this->notify(new \App\Notifications\ResetPasswordNotification($token));
    }

    /**
     * Get the email address that should be used for password reset.
     *
     * @return string
     */
    public function getEmailForPasswordReset()
    {
        return $this->email;
    }

    public function syncPhoneNumber(?string $phone): void
    {
        $phone = trim((string) $phone);
        if ($phone === '' || $this->phone_number === $phone) {
            return;
        }

        $this->forceFill(['phone_number' => $phone])->save();
    }

    public function syncHearAboutUs(?string $source): void
    {
        $source = trim((string) $source);
        if ($source === '' || filled($this->hear_about_us)) {
            return;
        }

        $this->forceFill(['hear_about_us' => $source])->save();
    }

    /**
     * Signup studios must finish onboarding before using the dashboard.
     * Invite studios may access the dashboard and complete onboarding later.
     */
    public function mustCompleteStudioOnboarding(): bool
    {
        return $this->role === 'studio'
            && $this->studio_registration_source === 'signup'
            && $this->on_boarding !== 'yes';
    }

    public function getNameAttribute(): string
    {
        return trim(($this->first_name ?? '').' '.($this->last_name ?? ''));
    }

    /**
     * True when this email belongs to a login that cannot receive a studio invite
     * (artist, admin, or any role other than studio).
     */
    public static function emailBlockedForStudioInvite(string $email): bool
    {
        $email = strtolower(trim($email));
        if ($email === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $existing = static::query()->whereRaw('LOWER(email) = ?', [$email])->first();
        if (! $existing) {
            return false;
        }

        return ($existing->role ?? '') !== 'studio';
    }

    /**
     * Get the user detail associated with the user.
     */
    public function userDetail()
    {
        return $this->hasOne(UserDetail::class);
    }

    /**
     * Studio memberships / workplaces for this artist.
     */
    public function userStudios()
    {
        return $this->hasMany(UserStudio::class);
    }

    /**
     * Payout options for this artist.
     */
    public function payouts()
    {
        return $this->hasMany(UserPayout::class);
    }

    /**
     * Studio owned by this user (role = studio).
     */
    public function ownedStudio()
    {
        return $this->hasOne(Studio::class);
    }

    public function consentFormSetting()
    {
        return $this->hasOne(ConsentFormSetting::class);
    }

    /**
     * Get the availabilities for the user.
     */
    public function availabilities()
    {
        return $this->hasMany(Availability::class);
    }

    /**
     * Whether the artist has saved at least one weekly availability slot (required before clients can book).
     */
    public function hasWeeklyAvailabilitySlots(): bool
    {
        return $this->availabilities()->exists();
    }

    /**
     * Get the questions for the user.
     */
    public function questions()
    {
        return $this->hasMany(UserQuestion::class);
    }

    /**
     * Inkjin bank details for payouts.
     */
    public function bankDetail()
    {
        return $this->hasOne(UserBankDetail::class);
    }

    public function portfolios()
    {
        return $this->hasMany(Portfolio::class);
    }

    public function guestSpots()
    {
        return $this->hasMany(GuestSpot::class);
    }

    public function artistFaqs()
    {
        return $this->hasMany(ArtistFaq::class);
    }

    public function artistDesigns()
    {
        return $this->hasMany(ArtistDesign::class);
    }

    public function smartPricingSizes()
    {
        return $this->hasMany(SmartPricingSize::class)->ordered();
    }

    public function paymentLinks()
    {
        return $this->hasMany(PaymentLink::class, 'artist_id');
    }
}
