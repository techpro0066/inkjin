@if($isFounding)
  <section class="account-plan-card" aria-labelledby="accountPlanTitle">
    <div class="account-plan-header">
      <div>
        <p class="account-plan-eyebrow">Your plan</p>
        <div class="account-plan-title-row">
          <h2 id="accountPlanTitle">Founding</h2>
          <span class="account-plan-badge"><svg class="fmark-i" viewBox="0 0 24 24" width="12" height="12" aria-hidden="true" focusable="false"><g stroke="currentColor" stroke-width="3.2" stroke-linecap="round"><path d="M12 3.5v17"></path><path d="M4.6 7.75l14.8 8.5"></path><path d="M4.6 16.25l14.8-8.5"></path></g></svg>Founding {{auth()->user()->role}}</span>
          <span class="account-plan-current">Current plan</span>
        </div>
        <p class="account-plan-description">Today’s terms, for as long as your account is active.</p>
      </div>
    </div>

    <div class="account-plan-terms" aria-label="Founding plan terms">
      <div class="account-plan-term"><strong>No subscription</strong><span>€0/month</span></div>
      <div class="account-plan-term"><strong>No commission</strong><span>0% per booking</span></div>
      @if(auth()->user()->role === 'artist')
        @if(!empty($foundingBookingFee))
          {{-- Amount from Admin → Platform fees; payer from the artist's booking fee setting. --}}
          <div class="account-plan-term"><strong>{{ $foundingBookingFee['label'] }}</strong><span>{{ $foundingBookingFee['payer'] }}</span></div>
        @endif
      @elseif(auth()->user()->role === 'studio')
        <div class="account-plan-term"><strong>Artists</strong><span>@if(!empty($artistUsage)){{ $artistUsage['count'] }} of 6 artists · plus guests @else Up to 6 artists · plus guests @endif</span></div>
      @endif
      <div class="account-plan-term"><strong>Card fees</strong><span>Stripe’s fees, paid by you</span></div>
    </div>

    <p class="account-plan-note">You're a Founding {{auth()->user()->role}}. You'll always have access to this plan, whatever plans we add may later.</p>
  </section>
@elseif(!empty($currentPlan))
  {{-- Artist on an admin-managed plan (user_details.plan_id). --}}
  @php
    // Price as the artist pays it: per month, or per year if they chose annual billing.
    $isAnnual = ($billingPeriod ?? null) === 'annual' && ! $currentPlan['is_free'];
    $planPriceLabel = $isAnnual ? $currentPlan['yearly_total_label'].'/year' : $currentPlan['monthly_label'].'/month';
  @endphp
  <section class="account-plan-card" aria-labelledby="accountPlanTitle">
    <div class="account-plan-header">
      <div>
        <p class="account-plan-eyebrow">Your plan</p>
        <div class="account-plan-title-row">
          <h2 id="accountPlanTitle">{{ $currentPlan['name'] }}</h2>
          @if(!empty($foundingEligible))
            <span class="account-plan-badge"><svg class="fmark-i" viewBox="0 0 24 24" width="12" height="12" aria-hidden="true" focusable="false"><g stroke="currentColor" stroke-width="3.2" stroke-linecap="round"><path d="M12 3.5v17"></path><path d="M4.6 7.75l14.8 8.5"></path><path d="M4.6 16.25l14.8-8.5"></path></g></svg>Founding {{ auth()->user()->role }}</span>
          @endif
          @if(!empty($currentTrial))
            <span class="account-plan-badge account-plan-trial-badge">Free trial · {{ $currentTrial['days_left'] > 0 ? $currentTrial['days_left'].' '.\Illuminate\Support\Str::plural('day', $currentTrial['days_left']).' left' : 'last day' }}</span>
          @else
            <span class="account-plan-current">Current plan</span>
          @endif
        </div>
        @if(!empty($currentTrial))
          @php
            $trialTerms = [];
            if (! $currentPlan['is_free']) $trialTerms[] = $planPriceLabel;
            $trialTerms[] = (float) $currentPlan['commission'] > 0 ? $currentPlan['commission'].'% commission' : 'no commission';
          @endphp
          <p class="account-plan-description">
            Free until {{ $currentTrial['ends_label'] }}, then {{ implode(' · ', $trialTerms) }}@if(filled($currentPlan['tagline'])) · {{ rtrim($currentPlan['tagline'], '. ') }}@endif.
            If you don't upgrade, you move to {{ $currentTrial['then_label'] }}.
          </p>
        @elseif(filled($currentPlan['tagline']))
          <p class="account-plan-description">{{ $currentPlan['tagline'] }}</p>
        @endif
      </div>
      @if(!empty($foundingEligible))
        @if(!empty($billing['founding_booked']))
          <button type="button" class="account-plan-action" disabled aria-disabled="true">Founding from {{ $billing['founding_on'] }}</button>
        @else
          <button type="button" class="account-plan-action" data-plan-founding="{{ $foundingUrl ?? route('settings.plans.founding') }}" data-on-trial="{{ !empty($currentTrial) ? 1 : 0 }}" data-founding-on="{{ $billing['founding_on'] ?? '' }}">{{ !empty($billing['founding_on']) ? 'Switch to Founding on '.$billing['founding_on'] : 'Switch back to Founding' }}</button>
        @endif
      @endif
    </div>

    <div class="account-plan-terms" aria-label="{{ $currentPlan['name'] }} plan terms">
      <div class="account-plan-term"><strong>{{ $currentPlan['is_free'] ? 'No subscription' : $planPriceLabel }}</strong><span>{{ $currentPlan['is_free'] ? $currentPlan['monthly_label'].'/month' : (! empty($billing['pending'])
            ? ($isAnnual ? 'Billed yearly' : 'Billed monthly').' until '.$billing['pending']['on'].', then '.(! empty($billing['pending']['stop']) ? $billing['pending']['plan_name'].' (no payments)' : ($billing['pending']['same_plan'] ? '' : $billing['pending']['plan_name'].' at ').$billing['pending']['amount'])
            : ($isAnnual ? 'Billed yearly · '.$currentPlan['yearly_per_month_label'].'/month' : 'Billed monthly')) }}</span></div>
      <div class="account-plan-term"><strong>{{ (float) $currentPlan['commission'] > 0 ? $currentPlan['commission'].'% commission' : 'No commission' }}</strong><span>{{ $currentPlan['commission'] }}% per booking</span></div>
      @if(auth()->user()->role === 'studio')
        {{-- Studio plans: artists included, and the price of each extra artist. --}}
        <div class="account-plan-term"><strong>Artists</strong><span>@if(!empty($artistUsage) && $artistUsage['included'] !== null){{ $artistUsage['count'] }} of {{ $artistUsage['included'] }} included{{ $artistUsage['extras'] > 0 ? ' · '.$artistUsage['extras'].' extra'.($artistUsage['extra_label'] ? ' ('.$artistUsage['extra_label'].')' : '') : '' }}@else{{ $currentPlan['included_artists'] !== null ? 'Up to '.$currentPlan['included_artists'].' '.\Illuminate\Support\Str::plural('artist', $currentPlan['included_artists']) : 'Unlimited artists' }}@endif{{ $currentPlan['extra_artist_label'] ? ' · '.$currentPlan['extra_artist_label'].'/month per extra artist' : '' }}</span></div>
      @else
        <div class="account-plan-term"><strong>{{ $currentPlan['client_booking_fee'] ? 'Booking fee' : 'No booking fee' }}</strong><span>{{ $currentPlan['client_booking_fee'] ? 'Paid by your client' : 'Clients pay nothing extra' }}</span></div>
      @endif
      <div class="account-plan-term"><strong>Card fees</strong><span>Stripe’s fees, paid by you</span></div>
    </div>

    @if(!empty($foundingEligible))
      <p class="account-plan-note">You keep the Founding {{ auth()->user()->role }} badge whatever plan you choose, and you can switch back to Founding anytime.</p>
    @endif
  </section>

@else
  <section class="account-plan-card account-plan-empty" aria-labelledby="accountPlanTitle">
    <p class="account-plan-eyebrow">Your plan</p>
    @if(in_array(auth()->user()->role, ['artist', 'studio'], true))
      <h2 id="accountPlanTitle">You don’t have a plan yet</h2>
      <p>Choose a plan below to get started.</p>
    @else
      <h2 id="accountPlanTitle">Plan details aren’t available yet</h2>
      <p>Your current plan and its terms will appear here when plan details are available for your account.</p>
    @endif
  </section>
@endif

@if(!empty($billing))
  {{-- Billing (Stripe): card, next payment, invoices. --}}
  <section class="account-plan-card account-billing" aria-labelledby="accountBillingTitle">
    <h3 id="accountBillingTitle" class="account-billing-title">Billing</h3>

    @if($billing['failed'])
      <div class="account-billing-alert" role="alert">
        <span class="material-symbols-outlined" aria-hidden="true">error</span>
        <span>Your last payment didn’t go through. Update your card to keep {{ $billing['plan_name'] }}.</span>
      </div>
    @endif

    <div class="account-billing-row">
      <div>
        <strong>Payment method</strong>
        @if($billing['has_card'])
          <span>{{ $billing['card_label'] }}@if($billing['card_exp']) · Expires {{ $billing['card_exp'] }}@endif</span>
        @else
          <span>No card added yet</span>
        @endif
      </div>
      <button type="button" class="{{ $billing['has_card'] ? 'account-plan-action' : 'account-billing-add' }}" data-billing-card="{{ $billing['card_url'] }}">{{ $billing['has_card'] ? 'Change card' : 'Add card' }}</button>
    </div>

    <div class="account-billing-row">
      <div>
        <strong>Next payment</strong>
        <span>{{ $billing['next']['text'] }}</span>
      </div>
      @if(!empty($billing['next']['amount']))
        <b class="account-billing-amount">{{ $billing['next']['amount'] }}</b>
      @endif
    </div>

    <p class="account-billing-note">
      @if($billing['note'] !== ''){{ $billing['note'] }} @endif Your card is kept by Stripe, never by Bookpay.
    </p>
  </section>

  {{-- Invoices (Stripe): plan payments and any other charges, with a filter. --}}
  @php
    $invoiceRows = $billing['invoices'] ?? [];
  @endphp
  <section class="account-plan-card account-invoices" aria-labelledby="accountInvoicesTitle" data-invoices>
    <div class="account-invoices-head">
      <div>
        <h3 id="accountInvoicesTitle" class="account-invoices-title">Invoices</h3>
        @if(!empty($invoiceRows))
          <div class="account-invoices-tabs" role="tablist" aria-label="Filter invoices">
            <button type="button" class="is-on" role="tab" aria-selected="true" data-invoice-filter="all">All</button>
            <button type="button" role="tab" aria-selected="false" data-invoice-filter="plan">Plan</button>
            <button type="button" role="tab" aria-selected="false" data-invoice-filter="fees">Booking fees</button>
          </div>
        @endif
      </div>
      @if(!empty($billing['invoice_email']))
        <span class="account-invoices-email">Also emailed to {{ $billing['invoice_email'] }}</span>
      @endif
    </div>

    @if(empty($invoiceRows))
      <p class="account-invoices-empty">No invoices yet. They show here after your first payment.</p>
    @else
      <div class="account-invoices-table" role="table" aria-label="Invoices">
        <div class="account-invoices-row is-head" role="row">
          <span role="columnheader">Date</span>
          <span role="columnheader">For</span>
          <span role="columnheader">Status</span>
          <span role="columnheader" class="is-amount">Amount</span>
          <span role="columnheader"><span class="sr-only">Download</span></span>
        </div>
        @foreach($invoiceRows as $invoice)
          <div class="account-invoices-row" role="row" data-invoice-type="{{ $invoice['type'] }}">
            <span role="cell" class="account-invoices-date">{{ $invoice['date'] }}</span>
            <span role="cell" class="account-invoices-for">
              <strong>{{ $invoice['title'] }}</strong>
              @if($invoice['detail'] !== '')<small>{{ $invoice['detail'] }}</small>@endif
            </span>
            <span role="cell"><span class="account-invoice-status is-{{ \Illuminate\Support\Str::slug($invoice['status']) }}">{{ $invoice['status'] }}</span></span>
            <span role="cell" class="account-invoices-amount is-amount">{{ $invoice['amount'] }}</span>
            <span role="cell" class="account-invoices-action">
              @if($invoice['status'] === 'Due' && $invoice['url'])
                <a href="{{ $invoice['url'] }}" target="_blank" rel="noopener" class="is-pay">Pay now</a>
              @elseif($invoice['pdf'])
                <a href="{{ $invoice['pdf'] }}" target="_blank" rel="noopener" aria-label="Download invoice {{ $invoice['number'] ?: $invoice['date'] }} as PDF"><span class="material-symbols-outlined" aria-hidden="true">download</span>PDF</a>
              @elseif($invoice['url'])
                <a href="{{ $invoice['url'] }}" target="_blank" rel="noopener">View</a>
              @endif
            </span>
          </div>
        @endforeach
        <p class="account-invoices-empty" data-invoice-none hidden></p>
      </div>
    @endif

    <p class="account-invoices-foot">Invoices are issued by Stripe for Bookpay. Stripe’s card fees aren’t added to them.</p>
  </section>

  @once
  <script>
    document.addEventListener('click', function (event) {
      var tab = event.target.closest('[data-invoice-filter]');
      if (!tab) return;
      var root = tab.closest('[data-invoices]');
      var type = tab.getAttribute('data-invoice-filter');
      root.querySelectorAll('[data-invoice-filter]').forEach(function (b) {
        var on = b === tab;
        b.classList.toggle('is-on', on);
        b.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      var shown = 0;
      root.querySelectorAll('[data-invoice-type]').forEach(function (row) {
        var show = type === 'all' || row.getAttribute('data-invoice-type') === type;
        row.hidden = !show;
        if (show) shown++;
      });
      var none = root.querySelector('[data-invoice-none]');
      if (none) {
        none.hidden = shown > 0;
        none.textContent = type === 'fees' ? 'No booking fee invoices yet.' : 'No plan invoices yet.';
      }
    });
  </script>
  @endonce
@endif
