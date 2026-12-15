<div class="detail-panel {{ !empty($open) ? 'open' : '' }} bg-surface-container-low/50 border-t border-outline-variant/15">
  <div class="p-6 space-y-5">
    <div class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-6 gap-3">
      <div class="bg-white rounded-xl p-3 border border-outline-variant/15 text-center">
        <p class="text-lg font-bold">{{ number_format($user['bookings']) }}</p>
        <p class="text-xs text-on-surface-variant">Bookings</p>
      </div>
      <div class="bg-white rounded-xl p-3 border border-outline-variant/15 text-center">
        <p class="text-lg font-bold">€{{ number_format($user['revenue'], 0) }}</p>
        <p class="text-xs text-on-surface-variant">Revenue</p>
      </div>
      <div class="bg-white rounded-xl p-3 border border-outline-variant/15 text-center">
        <p class="text-lg font-bold">{{ number_format($user['designs']) }}</p>
        <p class="text-xs text-on-surface-variant">Designs</p>
      </div>
      <div class="bg-white rounded-xl p-3 border border-outline-variant/15 text-center">
        <p class="text-lg font-bold">{{ number_format($user['portfolio_items']) }}</p>
        <p class="text-xs text-on-surface-variant">Portfolio Items</p>
      </div>
      <div class="bg-white rounded-xl p-3 border border-outline-variant/15 text-center">
        <p class="text-lg font-bold">{{ $user['email_verified'] ? 'Yes' : 'No' }}</p>
        <p class="text-xs text-on-surface-variant">Email Verified</p>
      </div>
      <div class="bg-white rounded-xl p-3 border border-outline-variant/15 text-center">
        <p class="text-lg font-bold">{{ $user['join_date_label'] }}</p>
        <p class="text-xs text-on-surface-variant">Joined</p>
      </div>
    </div>

    <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
      <h4 class="text-sm font-bold mb-2">Profile Info</h4>
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Name</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ $user['name'] }}</span>
      </div>
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Email</span>
        <span class="text-sm font-semibold text-on-surface text-right break-all">{{ $user['email'] }}</span>
      </div>
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Phone</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ $user['phone'] }}</span>
      </div>
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Last login</span>
        <span class="text-sm font-semibold text-on-surface text-right" title="Greece time (Europe/Athens)">{{ $user['last_login_label'] ?? 'Never' }}</span>
      </div>
      @if(in_array($user['role'], ['artist', 'studio'], true) && $user['username'])
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Username</span>
          <span class="text-sm font-semibold text-on-surface text-right"><a href="https://inkjin.com/{{ '@' . $user['username'] }}" target="_blank">{{ '@' . $user['username'] }}</a></span>
        </div>
      @endif
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Role</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ $user['role_label'] ?? ($user['role'] === 'artist' ? 'Artist' : ($user['role'] === 'studio' ? 'Studio' : 'Client')) }}</span>
      </div>
      @if(in_array($user['role'], ['artist', 'studio'], true))
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Acquisition Source</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['acquisition_source'] ?? '—' }}</span>
        </div>
      @endif
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Join Date</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ $user['join_date_label'] }}</span>
      </div>
      <div class="flex justify-between py-2 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Location</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ $user['location'] }}</span>
      </div>
    </div>

    @if(in_array($user['role'], ['artist', 'studio'], true) && !empty($user['onboarding_progress']))
      @include('admin.users.partials.onboarding-progress', ['user' => $user])
    @endif

    @if($user['role'] === 'artist')
      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
        <h4 class="text-sm font-bold mb-2">Feature status</h4>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Books</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['books_mode'] ?? '—' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Connected Instagram</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ !empty($user['instagram_connected']) ? 'Yes' : 'No' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Smart Pricing</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ !empty($user['smart_pricing_on']) ? 'On' : 'Off' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Guest Spots</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ !empty($user['guest_spots_on']) ? 'On' : 'Off' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">FAQ</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ !empty($user['faq_on']) ? 'On' : 'Off' }}</span>
        </div>
        <div class="flex justify-between py-2 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Consent form</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ !empty($user['consent_form_on']) ? 'On' : 'Off' }}</span>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
        <h4 class="text-sm font-bold mb-2">Studio & Scheduling</h4>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Primary studio</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['studio'] }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Primary address</span>
          <span class="text-sm font-semibold text-on-surface text-right">
            {{ $user['studio_address'] ?: '—' }}
            @if(!empty($user['studio_maps']))
              <a href="{{ $user['studio_maps'] }}" target="_blank" rel="noopener noreferrer" class="block text-xs font-medium text-primary mt-0.5">Open map</a>
            @endif
          </span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Scheduling</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['scheduling_mode'] ?? ($user['scheduling_type'] ?: '—') }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Google Calendar</span>
          <span class="text-sm font-semibold text-on-surface text-right">
            @if(!empty($user['google_calendar_connected']))
              Connected
              @if(!empty($user['google_calendar_email']))
                <span class="block text-xs font-medium text-on-surface-variant mt-0.5 break-all">{{ $user['google_calendar_email'] }}</span>
              @endif
            @else
              Not connected
            @endif
          </span>
        </div>
        <div class="flex justify-between py-2 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Availability slots</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ number_format($user['availability_slots']) }}</span>
        </div>
      </div>

      @php
        $linkedStudios = $user['studio_links'] ?? [];
        $guestSpots = $user['guest_spots'] ?? [];
      @endphp

      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
        <div class="flex items-center justify-between gap-3 mb-2">
          <h4 class="text-sm font-bold m-0">Linked studios & workplaces</h4>
          <span class="text-[11px] font-semibold text-on-surface-variant">{{ count($linkedStudios) }}</span>
        </div>
        @if(!empty($linkedStudios))
          @foreach($linkedStudios as $index => $link)
            <div @class([
              'py-2.5 space-y-1',
              'border-b border-outline-variant/10' => $index < count($linkedStudios) - 1,
            ])>
              <div class="flex justify-between gap-4 items-start">
                <div class="min-w-0">
                  <div class="text-sm font-semibold text-on-surface">{{ $link['studio_name'] }}</div>
                  @if(!empty($link['studio_username']))
                    <div class="text-[11px] text-on-surface-variant">{{ '@'.ltrim($link['studio_username'], '@') }}</div>
                  @endif
                </div>
                @if(!empty($link['is_bookpay_studio']))
                  <span class="text-[10px] font-semibold uppercase tracking-wide text-on-surface-variant shrink-0">On Inkjin</span>
                @endif
              </div>
              <div class="flex justify-between gap-4">
                <span class="text-sm text-on-surface-variant shrink-0">Address</span>
                <span class="text-sm font-semibold text-on-surface text-right">
                  {{ $link['address'] ?: '—' }}
                  @if(!empty($link['maps_link']))
                    <a href="{{ $link['maps_link'] }}" target="_blank" rel="noopener noreferrer" class="block text-xs font-medium text-primary mt-0.5">Open map</a>
                  @endif
                </span>
              </div>
              @if(!empty($link['relationship']) || !empty($link['connection_type']))
                <div class="flex justify-between gap-4">
                  <span class="text-sm text-on-surface-variant shrink-0">Relationship</span>
                  <span class="text-sm font-semibold text-on-surface text-right">{{ $link['relationship'] ?: ($link['connection_type'] ?: '—') }}</span>
                </div>
              @endif
              <div class="flex justify-between gap-4">
                <span class="text-sm text-on-surface-variant shrink-0">Revenue split</span>
                <span class="text-sm font-semibold text-on-surface text-right">
                  {{ $link['split_label'] }}
                  @if(!empty($link['is_payout_split']))
                    <span class="text-[11px] font-medium text-on-surface-variant">(payout)</span>
                  @endif
                </span>
              </div>
            </div>
          @endforeach
        @else
          <p class="text-sm text-on-surface-variant py-1">No linked studios or workplaces.</p>
        @endif
      </div>

      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
        <div class="flex items-center justify-between gap-3 mb-2">
          <h4 class="text-sm font-bold m-0">Guest spots</h4>
          <span class="text-[11px] font-semibold text-on-surface-variant">{{ count($guestSpots) }}</span>
        </div>
        @if(!empty($guestSpots))
          @foreach($guestSpots as $index => $spot)
            <div @class([
              'py-2.5 space-y-1',
              'border-b border-outline-variant/10' => $index < count($guestSpots) - 1,
            ])>
              <div class="flex justify-between gap-4 items-start">
                <div class="min-w-0">
                  <div class="text-sm font-semibold text-on-surface">
                    {{ $spot['studio_name'] ?: ($spot['city'] ?: 'Guest spot') }}
                  </div>
                  <div class="text-[11px] text-on-surface-variant">
                    {{ collect([$spot['city'] ?? null, $spot['country'] ?? null])->filter()->implode(', ') }}
                  </div>
                </div>
                <span class="text-[10px] font-semibold uppercase tracking-wide text-on-surface-variant shrink-0">{{ $spot['status'] }}</span>
              </div>
              <div class="flex justify-between gap-4">
                <span class="text-sm text-on-surface-variant shrink-0">Address</span>
                <span class="text-sm font-semibold text-on-surface text-right">{{ $spot['address'] ?: '—' }}</span>
              </div>
              @if(!empty($spot['dates']))
                <div class="flex justify-between gap-4">
                  <span class="text-sm text-on-surface-variant shrink-0">Dates</span>
                  <span class="text-sm font-semibold text-on-surface text-right">{{ $spot['dates'] }}</span>
                </div>
              @endif
              @php
                $spotSlotsTotal = $spot['slots_total'] ?? null;
                $spotSlotsRemaining = $spot['slots_remaining'] ?? null;
              @endphp
              @if(!empty($spotSlotsTotal) || $spotSlotsRemaining !== null)
                <div class="flex justify-between gap-4">
                  <span class="text-sm text-on-surface-variant shrink-0">Slots</span>
                  <span class="text-sm font-semibold text-on-surface text-right">
                    @if($spotSlotsRemaining !== null && !empty($spotSlotsTotal))
                      {{ $spotSlotsRemaining }} / {{ $spotSlotsTotal }} left
                    @elseif(!empty($spotSlotsTotal))
                      {{ $spotSlotsTotal }} total
                    @else
                      {{ $spotSlotsRemaining }} left
                    @endif
                  </span>
                </div>
              @endif
            </div>
          @endforeach
        @else
          <p class="text-sm text-on-surface-variant py-1">No guest spots linked.</p>
        @endif
      </div>
    @endif

    @if($user['role'] === 'studio')
      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
        <h4 class="text-sm font-bold mb-2">Studio details</h4>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Studio</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['studio'] }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Type</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['studio_type'] ?: '—' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Address</span>
          <span class="text-sm font-semibold text-on-surface text-right">
            {{ $user['studio_address'] ?: '—' }}
            @if(!empty($user['studio_maps']))
              <a href="{{ $user['studio_maps'] }}" target="_blank" rel="noopener noreferrer" class="block text-xs font-medium text-primary mt-0.5">Open map</a>
            @endif
          </span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Contact email</span>
          <span class="text-sm font-semibold text-on-surface text-right break-all">{{ $user['studio_email'] ?: '—' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Business phone</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['studio_phone'] ?: '—' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Connected Instagram</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ !empty($user['instagram_connected']) ? 'Yes' : 'No' }}</span>
        </div>
        <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Currency</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['currency'] ?: '—' }}</span>
        </div>
        <div class="flex justify-between py-2 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Timezone</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['timezone'] ?: '—' }}</span>
        </div>
      </div>

      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
        <h4 class="text-sm font-bold mb-2">Revenue split</h4>
        <div class="flex justify-between py-2 gap-4">
          <span class="text-sm text-on-surface-variant shrink-0">Default split</span>
          <span class="text-sm font-semibold text-on-surface text-right">{{ $user['default_revenue_split_label'] ?? 'No revenue split' }}</span>
        </div>
      </div>

      @php
        $joinedArtists = $user['joined_artists'] ?? ($user['studio_links'] ?? []);
        $joinedCount = (int) ($user['joined_artists_count'] ?? count($joinedArtists));
      @endphp
      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
        <div class="flex items-center justify-between gap-3 mb-2">
          <h4 class="text-sm font-bold m-0">Joined artists</h4>
          <span class="text-[11px] font-semibold text-on-surface-variant">{{ $joinedCount }}</span>
        </div>
        @if(!empty($joinedArtists))
          @foreach($joinedArtists as $index => $link)
            <div @class([
              'py-2.5 space-y-1',
              'border-b border-outline-variant/10' => $index < count($joinedArtists) - 1,
            ])>
              <div class="flex justify-between gap-4 items-start">
                <div class="min-w-0">
                  <div class="text-sm font-semibold text-on-surface">{{ $link['artist_name'] }}</div>
                  @if(!empty($link['artist_username']) || !empty($link['artist_email']))
                    <div class="text-[11px] text-on-surface-variant break-all">
                      {{ $link['artist_username'] ?? $link['artist_email'] }}
                    </div>
                  @endif
                </div>
                <span class="shrink-0 inline-flex items-center rounded-full px-2 py-0.5 text-[10px] font-semibold
                  {{ ($link['status'] ?? null) === 1 ? 'bg-green-50 text-green-700' : (($link['status'] ?? null) === 3 ? 'bg-amber-50 text-amber-800' : 'bg-surface-container text-on-surface-variant') }}">
                  {{ $link['status_label'] ?? 'Joined' }}
                </span>
              </div>
              <div class="flex justify-between gap-4">
                <span class="text-xs text-on-surface-variant shrink-0">Relationship</span>
                <span class="text-xs font-semibold text-on-surface text-right">{{ $link['relationship'] ?: '—' }}</span>
              </div>
              <div class="flex justify-between gap-4">
                <span class="text-xs text-on-surface-variant shrink-0">Split</span>
                <span class="text-xs font-semibold text-on-surface text-right">
                  {{ $link['split_label'] }}
                  @if(!empty($link['is_payout_split']))
                    <span class="text-[10px] font-medium text-on-surface-variant">(payout)</span>
                  @endif
                </span>
              </div>
              @if(!empty($link['joined_via']))
                <div class="flex justify-between gap-4">
                  <span class="text-xs text-on-surface-variant shrink-0">Joined via</span>
                  <span class="text-xs font-semibold text-on-surface text-right">{{ $link['joined_via'] }}</span>
                </div>
              @endif
            </div>
          @endforeach
        @else
          <p class="text-sm text-on-surface-variant py-2">No artists have joined this studio yet.</p>
        @endif
      </div>
    @endif

    @if(in_array($user['role'], ['artist', 'studio'], true))
      <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-4">
        <div>
          <h4 class="text-sm font-bold mb-2">Styles</h4>
          @if(!empty($user['styles']))
          <div class="flex flex-wrap gap-2">
            @foreach($user['styles'] as $style)
              <span class="inline-block bg-primary/5 text-primary text-xs font-semibold px-3 py-1 rounded-full">{{ $style }}</span>
            @endforeach
          </div>
          @else
            <p class="text-sm text-on-surface-variant">No styles selected.</p>
          @endif
        </div>

        <div class="border-t border-outline-variant/10 pt-4">
          <h4 class="text-sm font-bold mb-2">Social</h4>
          @if(!empty($user['social']))
            <div class="space-y-0">
              @foreach($user['social'] as $index => $social)
                <div @class([
                  'flex justify-between py-2 gap-4',
                  'border-b border-outline-variant/10' => $index < count($user['social']) - 1,
                ])>
                  <span class="text-sm text-on-surface-variant shrink-0">{{ $social['label'] }}</span>
                  <a href="{{ $social['url'] }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-primary text-right break-all hover:underline">
                    {{ $social['handle'] ?: $social['url'] }}
                  </a>
                </div>
              @endforeach
            </div>
          @else
            <p class="text-sm text-on-surface-variant">No social links added.</p>
      @endif
        </div>
      </div>

      @if($user['role'] === 'artist')
      <div class="flex flex-wrap gap-2 text-xs font-semibold text-primary">
        <span>{{ number_format($user['designs']) }} designs</span>
        <span class="text-outline">·</span>
        <span>{{ number_format($user['portfolio_items']) }} portfolio items</span>
      </div>
      @else
        <div class="flex flex-wrap gap-2 text-xs font-semibold text-primary">
          <span>{{ number_format($user['portfolio_items']) }} portfolio items</span>
        </div>
      @endif
    @endif

    <div class="bg-white rounded-xl border border-outline-variant/15 p-4 space-y-0">
      <h4 class="text-sm font-bold mb-2">Payments</h4>
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Payment type</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ $user['payment_type'] ?: '—' }}</span>
      </div>
      <div class="flex justify-between py-2 border-b border-outline-variant/10 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Payment status</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ $user['payment_status'] ?: '—' }}</span>
      </div>
      <div class="flex justify-between py-2 gap-4">
        <span class="text-sm text-on-surface-variant shrink-0">Currency</span>
        <span class="text-sm font-semibold text-on-surface text-right">{{ !empty($user['currency']) ? strtoupper((string) $user['currency']) : '—' }}</span>
      </div>
    </div>

    <div>
      <h4 class="text-sm font-bold mb-2">Payout History</h4>
      <div class="bg-white rounded-xl border border-outline-variant/15 overflow-hidden">
        <table class="w-full text-sm">
          <thead>
            <tr class="bg-surface-container-low/50 text-on-surface-variant text-xs uppercase tracking-wider">
              <th class="text-left px-4 py-2 font-semibold">Period</th>
              <th class="text-left px-4 py-2 font-semibold">Amount</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td colspan="2" class="px-4 py-3 text-sm text-outline">No payouts yet</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    @if(in_array($user['role'], ['artist', 'studio'], true))
      <div class="bg-white rounded-xl border {{ !empty($user['is_deactivated']) ? 'border-green-200' : 'border-red-200' }} p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h4 class="text-sm font-bold {{ !empty($user['is_deactivated']) ? 'text-green-700' : 'text-red-700' }} mb-0.5">{{ !empty($user['is_deactivated']) ? 'Activate account' : 'Deactivate account' }}</h4>
          <p class="text-xs text-on-surface-variant">
            @if(!empty($user['is_deactivated']))
              Make this {{ strtolower($user['role_label'] ?? 'account') }} visible on the public site again and allow login.
            @else
              Hide this {{ strtolower($user['role_label'] ?? 'account') }} from clients and block login. Reversible anytime.
            @endif
          </p>
        </div>
        <button
          type="button"
          class="js-admin-deactivate-user inline-flex items-center justify-center min-w-[120px] px-5 py-3 rounded-xl font-semibold text-sm transition-colors shadow-sm shrink-0 {{ !empty($user['is_deactivated']) ? 'bg-green-600 text-white hover:bg-green-700' : 'bg-red-600 text-white hover:bg-red-700' }}"
          data-user-id="{{ $user['id'] }}"
          data-user-name="{{ $user['name'] }}"
          data-user-email="{{ $user['email'] }}"
          data-user-role="{{ $user['role'] }}"
          data-is-deactivated="{{ !empty($user['is_deactivated']) ? '1' : '0' }}"
        >
          {{ !empty($user['is_deactivated']) ? 'Activate' : 'Deactivate' }}
        </button>
      </div>
    @endif

    <div class="bg-white rounded-xl border border-error/20 p-4 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
      <div>
        <h4 class="text-sm font-bold text-error mb-0.5">Delete account</h4>
        <p class="text-xs text-on-surface-variant">Closes this {{ strtolower($user['role_label'] ?? 'user') }} account and emails them a notice. Bookings and payouts are kept. Cannot be undone.</p>
      </div>
      <button
        type="button"
        class="js-admin-delete-user inline-flex items-center justify-center gap-2 bg-red-600 text-white px-4 py-2.5 rounded-xl font-semibold text-sm hover:bg-red-700 transition-colors shadow-sm shrink-0"
        data-user-id="{{ $user['id'] }}"
        data-user-name="{{ $user['name'] }}"
        data-user-email="{{ $user['email'] }}"
        data-delete-block-reason="{{ $user['delete_block_reason'] ?? '' }}"
      >
        <span class="material-symbols-outlined text-lg">delete</span>
        Delete user
      </button>
    </div>
  </div>
</div>
