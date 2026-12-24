{{--
  Plan catalog for the account "Plan" tab. Buttons choose a plan, start a free trial, or charge through Stripe.
  Data comes from admin Plans: status On, shown on the Plan tab, matching audience.

  @param array<int, array<string, mixed>> $catalogPlans  Plan::toCatalogArray() rows
  @param array<int, string>               $catalogFeatures  Feature names in admin order
--}}
@php
  $catalogPlans = $catalogPlans ?? [];
  $catalogFeatures = $catalogFeatures ?? [];
  $hasPaidPlan = collect($catalogPlans)->contains(fn ($p) => ! $p['is_free']);
  // Card payments for plans. $routePrefix: settings.plans (artists) or studio.account.plans (studios).
  $billingEnabled = $billingEnabled ?? true;
  $routePrefix = $routePrefix ?? 'settings.plans';
  $paidNames = collect($catalogPlans)->reject(fn ($p) => $p['is_free'])->pluck('name')->all();
  $paidNamesLabel = count($paidNames) > 1
      ? implode(', ', array_slice($paidNames, 0, -1)).' and '.end($paidNames)
      : ($paidNames[0] ?? '');
  $tick = fn (string $color) => '<svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="'.$color.'" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12l5 5L20 7"/></svg>';
  $bigTick = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#3e007c" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-label="Included"><path d="M5 12l5 5L20 7"/></svg>';
  $columns = max(1, min(3, count($catalogPlans)));
@endphp

@once
<style>
  .pcat { color: #1d1a21; margin-top: 26px; }
  .pcat-h { margin: 0 0 14px; font-size: 16px; font-weight: 800; color: #1d1a21; }
  .pcat-per-wrap { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 12px; margin: 0 0 26px; }
  .pcat-per { display: inline-flex; gap: 2px; padding: 4px; border: 1px solid #ece0f0; border-radius: 999px; background: #fff; }
  .pcat-per button { display: inline-flex; align-items: center; gap: 8px; border: 0; border-radius: 999px; background: none; padding: 8px 16px; color: #4b4452; font: inherit; font-size: 13.5px; font-weight: 700; white-space: nowrap; cursor: pointer; }
  .pcat-per button.on { background: #3e007c; color: #fff; }
  .pcat-save { border-radius: 999px; background: #dff5e7; color: #1b7a3d; padding: 2px 8px; font-size: 11px; font-weight: 800; }
  .pcat-per-note { margin: 0; color: #7a7280; font-size: 12.5px; }

  .pcat-plans { display: grid; grid-template-columns: repeat(var(--pcat-cols, 3), minmax(0, 1fr)); gap: 1.25rem; align-items: stretch; }
  .pcat-plan { position: relative; display: flex; flex-direction: column; border: 1px solid #ece0f0; border-radius: 16px; background: #fff; padding: 1.75rem 1.5rem 1.5rem; }
  .pcat-plan.pro { border: 2px solid #3e007c; box-shadow: 0 6px 24px rgba(62, 0, 124, .08); }
  .pcat-badge { position: absolute; top: -12px; left: 1.5rem; border-radius: 999px; background: #3e007c; color: #fff; padding: .3rem .7rem; font-size: 11px; font-weight: 700; letter-spacing: .03em; }
  .pcat-name { font-size: 20px; font-weight: 800; }
  .pcat-tagline { min-height: 2.6em; margin-top: .3rem; color: #4b4452; font-size: 13px; }
  .pcat-price { display: flex; align-items: baseline; gap: .35rem; margin: 1.25rem 0 .25rem; }
  .pcat-amount { font-size: 34px; font-weight: 800; letter-spacing: -.02em; }
  .pcat-perlabel { color: #7a7280; font-size: 14px; font-weight: 500; }
  .pcat-note { min-height: 1.4em; color: #4b4452; font-size: 13px; }
  .pcat-fees { margin: 1.1rem 0 1.25rem; border-radius: 10px; background: #faf0fb; padding: .75rem .9rem; color: #4b4452; font-size: 12px; line-height: 1.55; }
  .pcat-fees b, .pcat-fees .k { color: #1d1a21; }
  .pcat-fees .k { display: block; margin-bottom: .15rem; font-weight: 700; }
  .pcat-list-title { margin-bottom: .7rem; color: #7a7280; font-size: 12px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
  .pcat-plan ul { display: flex; flex-direction: column; gap: .6rem; margin: 0 0 1.5rem; padding: 0; list-style: none; }
  .pcat-plan li { display: flex; align-items: flex-start; gap: .6rem; font-size: 14px; line-height: 1.4; }
  .pcat-tick { display: flex; flex-shrink: 0; align-items: center; justify-content: center; width: 18px; height: 18px; margin-top: 1px; border-radius: 50%; background: #eceaee; }
  .pcat-plan.pro .pcat-tick { background: #edd9ff; }
  .pcat-terms { margin: 1rem 0 1.25rem; border-top: 1px solid #f4edf6; }
  .pcat-term { display: flex; justify-content: space-between; gap: 10px; padding: 10px 0; border-bottom: 1px solid #f4edf6; font-size: 14px; }
  .pcat-cta { margin-top: auto; }
  .pcat-btn { width: 100%; border-radius: 10px; padding: .9rem 1rem; font: inherit; font-size: 15px; font-weight: 700; cursor: pointer; transition: background .15s, border-color .15s; }
  .pcat-btn.primary { border: 0; background: #3e007c; color: #fff; }
  .pcat-btn.primary:hover { background: #2f005f; }
  .pcat-btn.ghost { border: 1.5px solid #d9d2dc; background: #fff; color: #1d1a21; }
  .pcat-btn.ghost:hover { border-color: #1d1a21; }
  .pcat-fine { min-height: 2.6em; margin: .7rem 0 0; color: #7a7280; font-size: 12px; line-height: 1.5; text-align: center; }

  .pcat-cmp { margin-top: 22px; }
  .pcat-cmp > summary { display: inline-flex; align-items: center; gap: 6px; color: #3e007c; font-size: 14px; font-weight: 700; list-style: none; cursor: pointer; }
  .pcat-cmp > summary::-webkit-details-marker { display: none; }
  .pcat-cmp > summary .material-symbols-outlined { transition: transform .15s; }
  .pcat-cmp[open] > summary .material-symbols-outlined { transform: rotate(180deg); }
  .pcat-table-wrap { margin-top: 14px; overflow-x: auto; border: 1px solid #ece0f0; border-radius: 16px; background: #fff; }
  .pcat-table { width: 100%; border-collapse: collapse; table-layout: fixed; }
  .pcat-table thead th { padding: 1.25rem 1rem; border-bottom: 1px solid #ece0f0; background: #fff; text-align: center; vertical-align: bottom; }
  .pcat-table thead th:first-child { width: 34%; text-align: left; }
  .pcat-table .pro { background: #faf3fd !important; }
  .pcat-table .plan-name { font-size: 17px; font-weight: 800; }
  .pcat-table .plan-price { margin-top: .2rem; color: #4b4452; font-size: 12px; line-height: 1.4; }
  .pcat-table .plan-price b { color: #3e007c; }
  .pcat-table tr.group th { padding: 1.25rem 1.25rem .5rem; background: #fff; color: #7a7280; font-size: 12px; font-weight: 700; letter-spacing: .05em; text-align: left; text-transform: uppercase; }
  .pcat-table td { padding: .8rem 1.25rem; border-top: 1px solid #f4edf6; font-size: 14px; overflow-wrap: anywhere; }
  .pcat-table tr.group + tr td { border-top: 0; }
  .pcat-table td.c { text-align: center; }
  .pcat-table .dash { color: #c9c1cc; font-weight: 700; }
  .pcat-empty { border: 1px dashed #e3d8e8; border-radius: 16px; background: #fff; padding: 22px; color: #7a7280; font-size: 14px; }

  @media (max-width: 980px) { .pcat-plans { grid-template-columns: minmax(0, 1fr); } .pcat-plan.pro { order: -1; margin-top: .5rem; } .pcat-tagline, .pcat-note, .pcat-fine { min-height: 0; } }
  @media (max-width: 600px) {
    .pcat-table thead th { padding: .9rem .5rem; }
    .pcat-table td { padding: .7rem .6rem; font-size: 13px; }
    .pcat-table tr.group th { padding: 1rem .6rem .4rem; }
  }
</style>
@endonce

<section class="pcat" aria-labelledby="pcatTitle" data-pcat-default="{{ ($catalogPeriod ?? 'm') === 'y' ? 'y' : 'm' }}" data-has-card="{{ !empty($billingCard['has_card']) ? 1 : 0 }}" data-card-label="{{ $billingCard['card_label'] ?? '' }}" data-has-subscription="{{ !empty($billingCard['has_subscription']) ? 1 : 0 }}" data-has-paid-period="{{ !empty($billingCard['has_paid_period']) ? 1 : 0 }}" data-paid-period-end="{{ $billingCard['paid_period_end'] ?? '' }}" data-paid-period-interval="{{ $billingCard['paid_period_interval'] ?? '' }}" data-on-trial="{{ !empty($billingCard['on_trial']) ? 1 : 0 }}">
  <h2 class="pcat-h" id="pcatTitle">Plans</h2>

  @if (count($catalogPlans) === 0)
    <div class="pcat-empty">No plans are available yet. Check back soon.</div>
  @else
    @if ($hasPaidPlan)
      <div class="pcat-per-wrap">
        <div class="pcat-per" role="group" aria-label="Billing period">
          <button type="button" class="on" data-pcat-per="m" aria-pressed="true">Monthly</button>
          <button type="button" data-pcat-per="y" aria-pressed="false">Annual<span class="pcat-save">Save 30%</span></button>
        </div>
        <p class="pcat-per-note" data-pcat-text data-m="{{ $paidNamesLabel }} {{ count($paidNames) > 1 ? 'are' : 'is' }} billed every month." data-y="{{ $paidNamesLabel }} {{ count($paidNames) > 1 ? 'are' : 'is' }} billed once a year.">{{ $paidNamesLabel }} {{ count($paidNames) > 1 ? 'are' : 'is' }} billed every month.</p>
      </div>
    @endif

    <div class="pcat-plans" style="--pcat-cols: {{ $columns }}">
      @foreach ($catalogPlans as $plan)
        @php $isPro = filled($plan['badge']); @endphp
        <article class="pcat-plan {{ $isPro ? 'pro' : '' }}">
          @if ($isPro)
            <span class="pcat-badge">{{ $plan['badge'] }}</span>
          @endif
          <div class="pcat-name">{{ $plan['name'] }}</div>

          @if ($plan['layout'] === 'terms')
            @if (filled($plan['terms_intro']))
              <div class="pcat-tagline">{{ $plan['terms_intro'] }}</div>
            @endif
            <div class="pcat-terms">
              @foreach ($plan['terms'] as $term)
                <div class="pcat-term"><span>{{ $term['label'] ?? '' }}</span><b>{{ $term['value'] ?? '' }}</b></div>
              @endforeach
            </div>
            <div class="pcat-cta">
              <button type="button" class="pcat-btn ghost" @if (($plan['state'] ?? null) === 'current') disabled aria-disabled="true" @if (! empty($plan['current_period'])) data-plan-current-period="{{ $plan['current_period'] }}" @if (! empty($plan['pending_period'])) data-plan-pending-period="{{ $plan['pending_period'] }}" @endif @if (! empty($plan['pending_other'])) data-plan-pending-other="{{ $plan['pending_other'] }}" @endif @if (! empty($plan['renews_on'])) data-plan-renews-on="{{ $plan['renews_on'] }}" @endif data-plan-select="{{ $plan['select_url'] }}" data-plan-name="{{ $plan['name'] }}" data-plan-trial-days="0" @if ($billingEnabled) data-plan-charge-m="{{ $plan['charge_m'] ?? $plan['monthly_label'] }}" data-plan-charge-y="{{ $plan['charge_y'] ?? $plan['yearly_total_label'] }}" @endif @endif @elseif (! empty($plan['select_url'])) data-plan-select="{{ $plan['select_url'] }}" data-plan-name="{{ $plan['name'] }}" data-plan-trial-days="{{ ($plan['state'] ?? null) === 'trial' ? $plan['trial_days'] : 0 }}" data-plan-then="{{ $plan['trial_then_label'] ?? '' }}" data-plan-trial-resume="{{ !empty($plan['trial_resume']) ? 1 : 0 }}" @if (! $plan['is_free'] && $billingEnabled) data-plan-charge-m="{{ $plan['charge_m'] ?? $plan['monthly_label'] }}" data-plan-charge-y="{{ $plan['charge_y'] ?? $plan['yearly_total_label'] }}" @endif @if (! empty($plan['paid_period'])) data-plan-paid-period="{{ $plan['paid_period'] }}" data-plan-paid-until="{{ $plan['paid_until_label'] }}" @endif @if (! empty($plan['downgrade_on'])) data-plan-downgrade-on="{{ $plan['downgrade_on'] }}" data-plan-from="{{ $plan['downgrade_from'] ?? '' }}" data-plan-label="{{ $plan['button_label'] }}" @if (! empty($plan['pending_target_period'])) data-plan-pending-target-period="{{ $plan['pending_target_period'] }}" @endif @endif @endif >{{ $plan['button_label'] }}</button>
              @if (filled($plan['terms_note']))
                <p class="pcat-fine">{{ $plan['terms_note'] }}</p>
              @endif
            </div>
          @else
            <div class="pcat-tagline">{{ $plan['tagline'] }}</div>

            <div class="pcat-price">
              @if ($plan['is_free'])
                <span class="pcat-amount">{{ $plan['monthly_label'] }}</span>
              @else
                <span class="pcat-amount" data-pcat-text data-m="{{ $plan['monthly_label'] }}" data-y="{{ $plan['yearly_per_month_label'] }}">{{ $plan['monthly_label'] }}</span>
              @endif
              <span class="pcat-perlabel">/month</span>
            </div>

            <div class="pcat-note">
              @if (! $plan['is_free'])
                <span data-pcat-text data-m="Billed monthly." data-y="Billed {{ $plan['yearly_total_label'] }} a year.">Billed monthly.</span>
              @endif
              @if (filled($plan['price_note']))
                {{ $plan['price_note'] }}
              @endif
              @if ($plan['trial_days'] > 0)
                {{ !empty($plan['trial_resume']) ? 'Your free trial has '.$plan['trial_days'].' '.\Illuminate\Support\Str::plural('day', $plan['trial_days']).' left, no card needed.' : 'Free for '.$plan['trial_days'].' days, no card needed.' }}
              @endif
            </div>

            <div class="pcat-fees">
              <span class="k">Fees</span>
              @if ((float) $plan['commission'] > 0)
                <b>{{ $plan['commission'] }}% commission</b> per booking. You pay Stripe&rsquo;s card fees.
              @else
                <b>0% commission.</b> You pay Stripe&rsquo;s card fees only.
              @endif
              {{ $plan['client_booking_fee'] ? 'A booking fee is added for your clients.' : '' }}
            </div>

            @if (count($plan['included_items']) > 0)
              <div class="pcat-list-title">{{ $plan['list_title'] }}</div>
              <ul>
                @foreach ($plan['included_items'] as $item)
                  <li><span class="pcat-tick">{!! $tick($isPro ? '#3e007c' : '#5f5e5a') !!}</span>{{ $item }}</li>
                @endforeach
              </ul>
            @endif

            <div class="pcat-cta">
              <button type="button" class="pcat-btn {{ $isPro && ($plan['state'] ?? null) !== 'current' ? 'primary' : 'ghost' }}" @if (($plan['state'] ?? null) === 'current') disabled aria-disabled="true" @if (! empty($plan['current_period'])) data-plan-current-period="{{ $plan['current_period'] }}" @if (! empty($plan['pending_period'])) data-plan-pending-period="{{ $plan['pending_period'] }}" @endif @if (! empty($plan['pending_other'])) data-plan-pending-other="{{ $plan['pending_other'] }}" @endif @if (! empty($plan['renews_on'])) data-plan-renews-on="{{ $plan['renews_on'] }}" @endif data-plan-select="{{ $plan['select_url'] }}" data-plan-name="{{ $plan['name'] }}" data-plan-trial-days="0" @if ($billingEnabled) data-plan-charge-m="{{ $plan['charge_m'] ?? $plan['monthly_label'] }}" data-plan-charge-y="{{ $plan['charge_y'] ?? $plan['yearly_total_label'] }}" @endif @endif @elseif (! empty($plan['select_url'])) data-plan-select="{{ $plan['select_url'] }}" data-plan-name="{{ $plan['name'] }}" data-plan-trial-days="{{ ($plan['state'] ?? null) === 'trial' ? $plan['trial_days'] : 0 }}" data-plan-then="{{ $plan['trial_then_label'] ?? '' }}" data-plan-trial-resume="{{ !empty($plan['trial_resume']) ? 1 : 0 }}" @if (! $plan['is_free'] && $billingEnabled) data-plan-charge-m="{{ $plan['charge_m'] ?? $plan['monthly_label'] }}" data-plan-charge-y="{{ $plan['charge_y'] ?? $plan['yearly_total_label'] }}" @endif @if (! empty($plan['paid_period'])) data-plan-paid-period="{{ $plan['paid_period'] }}" data-plan-paid-until="{{ $plan['paid_until_label'] }}" @endif @if (! empty($plan['downgrade_on'])) data-plan-downgrade-on="{{ $plan['downgrade_on'] }}" data-plan-from="{{ $plan['downgrade_from'] ?? '' }}" data-plan-label="{{ $plan['button_label'] }}" @if (! empty($plan['pending_target_period'])) data-plan-pending-target-period="{{ $plan['pending_target_period'] }}" @endif @endif @endif >{{ $plan['button_label'] }}</button>
              <p class="pcat-fine">{{ $plan['button_note'] }}</p>
            </div>
          @endif
        </article>
      @endforeach
    </div>

    <details class="pcat-cmp">
      <summary>Compare all features<span class="material-symbols-outlined" aria-hidden="true">expand_more</span></summary>
      <div class="pcat-table-wrap">
        <table class="pcat-table">
          <thead>
            <tr>
              <th></th>
              @foreach ($catalogPlans as $plan)
                <th class="{{ filled($plan['badge']) ? 'pro' : '' }}">
                  <div class="plan-name">{{ $plan['name'] }}</div>
                  <div class="plan-price">
                    @if ($plan['is_free'])
                      {{ $plan['monthly_label'] }}/month
                    @else
                      <b data-pcat-text data-m="{{ $plan['monthly_label'] }}/month" data-y="{{ $plan['yearly_total_label'] }}/year">{{ $plan['monthly_label'] }}/month</b>
                    @endif
                  </div>
                </th>
              @endforeach
            </tr>
          </thead>
          <tbody>
            <tr class="group"><th colspan="{{ count($catalogPlans) + 1 }}">Fees</th></tr>
            <tr>
              <td>Monthly price</td>
              @foreach ($catalogPlans as $plan)
                <td class="c {{ filled($plan['badge']) ? 'pro' : '' }}">{{ $plan['monthly_label'] }}</td>
              @endforeach
            </tr>
            <tr>
              <td>Commission per booking</td>
              @foreach ($catalogPlans as $plan)
                <td class="c {{ filled($plan['badge']) ? 'pro' : '' }}">{{ $plan['commission'] }}%</td>
              @endforeach
            </tr>
            <tr>
              <td>Client booking fee</td>
              @foreach ($catalogPlans as $plan)
                <td class="c {{ filled($plan['badge']) ? 'pro' : '' }}">{{ $plan['client_booking_fee'] ? 'Yes' : 'None' }}</td>
              @endforeach
            </tr>
            <tr>
              <td>Stripe card fees</td>
              @foreach ($catalogPlans as $plan)
                <td class="c {{ filled($plan['badge']) ? 'pro' : '' }}">Paid by you</td>
              @endforeach
            </tr>
            <tr>
              <td>Free trial</td>
              @foreach ($catalogPlans as $plan)
                <td class="c {{ filled($plan['badge']) ? 'pro' : '' }}">{{ $plan['trial_days'] > 0 ? $plan['trial_days'].' days, no card' : 'None' }}</td>
              @endforeach
            </tr>

            @if (count($catalogFeatures) > 0)
              <tr class="group"><th colspan="{{ count($catalogPlans) + 1 }}">Features</th></tr>
              @foreach ($catalogFeatures as $feature)
                <tr>
                  <td>{{ $feature }}</td>
                  @foreach ($catalogPlans as $plan)
                    <td class="c {{ filled($plan['badge']) ? 'pro' : '' }}">
                      @if (in_array($feature, $plan['features'], true))
                        {!! $bigTick !!}
                      @else
                        <span class="dash" aria-label="Not included">&ndash;</span>
                      @endif
                    </td>
                  @endforeach
                </tr>
              @endforeach
            @endif

            @if ($hasPaidPlan)
              <tr class="group"><th colspan="{{ count($catalogPlans) + 1 }}">Annual billing</th></tr>
              <tr>
                <td>Annual price</td>
                @foreach ($catalogPlans as $plan)
                  <td class="c {{ filled($plan['badge']) ? 'pro' : '' }}">{{ $plan['is_free'] ? 'None' : $plan['yearly_total_label'].'/year' }}</td>
                @endforeach
              </tr>
            @endif
          </tbody>
        </table>
      </div>
    </details>
  @endif
</section>

@once
<style>
  .pcat-toast {
    position: fixed; top: 22px; right: 24px; z-index: 400; display: flex; gap: 10px; align-items: center;
    padding: 12px 18px; border-radius: 10px; background: #1A1A1A; color: #fff; font-size: 14px; font-weight: 600;
    box-shadow: 0 10px 30px rgba(0,0,0,.22); opacity: 0; transform: translateX(calc(100% + 40px));
    transition: opacity .25s, transform .35s; pointer-events: none;
  }
  .pcat-toast.show { opacity: 1; transform: none; pointer-events: auto; }
  .pcat-toast .material-symbols-outlined { color: #3DD68C; font-size: 20px; }
  .pcat-toast.error .material-symbols-outlined { color: #ff8a80; }
  @media (max-width: 900px) { .pcat-toast { left: 16px; right: 16px; top: 74px; } }

  /* Plan confirm modal — same look as the dashboard's confirm modals (cs-modal-panel). */
  .pcat-modal { position: fixed; inset: 0; z-index: 300; display: none; align-items: center; justify-content: center; padding: 24px; background: rgba(26, 26, 26, .45); opacity: 0; transition: opacity .2s ease; }
  .pcat-modal.open { display: flex; }
  .pcat-modal.visible { opacity: 1; }
  .pcat-modal-panel { width: 100%; max-width: 440px; max-height: calc(100vh - 48px); overflow: auto; border: 1px solid #ece0f0; border-radius: 16px; background: #fff; padding: 24px; box-shadow: 0 18px 50px rgba(0, 0, 0, .18); transform: scale(.96) translateY(10px); opacity: 0; transition: transform .32s cubic-bezier(.22, 1, .36, 1), opacity .28s ease; }
  .pcat-modal.visible .pcat-modal-panel { transform: none; opacity: 1; }
  .pcat-modal-icon { display: flex; align-items: center; justify-content: center; width: 44px; height: 44px; margin-bottom: 14px; border-radius: 12px; background: #f3eafd; color: #3e007c; }
  .pcat-modal-icon .material-symbols-outlined { font-size: 24px; }
  .pcat-modal-title { margin: 0 0 8px; color: #1d1a21; font-size: 18px; font-weight: 800; line-height: 1.3; }
  .pcat-modal-body { margin: 0; color: #4b4452; font-size: 14px; line-height: 1.55; }
  .pcat-modal-points { display: grid; gap: 8px; margin: 14px 0 0; padding: 0; list-style: none; }
  .pcat-modal-points li { display: flex; gap: 8px; align-items: flex-start; color: #4b4452; font-size: 13.5px; line-height: 1.45; }
  .pcat-modal-points li .material-symbols-outlined { flex: none; color: #3e007c; font-size: 18px; }
  .pcat-modal-actions { display: flex; justify-content: flex-end; gap: 10px; margin-top: 22px; }
  .pcat-modal-actions button { border-radius: 10px; padding: 11px 18px; font: inherit; font-size: 14px; font-weight: 700; cursor: pointer; }
  .pcat-modal-cancel { border: 1.5px solid #d9d2dc; background: #fff; color: #1d1a21; }
  .pcat-modal-cancel:hover { border-color: #1d1a21; }
  .pcat-modal-confirm { border: 0; background: #3e007c; color: #fff; }
  .pcat-modal-confirm:hover { background: #2f005f; }
  .pcat-modal-actions button:disabled { cursor: wait; opacity: .65; }
  .pcat-card-panel { max-width: 480px; }
  .pcat-card-element { min-height: 112px; margin-top: 16px; }
  .pcat-card-loading { display: flex; align-items: center; gap: 8px; padding: 22px 0; color: #77707f; font-size: 14px; }
  .pcat-card-error { margin: 12px 0 0; color: #C62828; font-size: 13.5px; font-weight: 600; line-height: 1.45; }
  .pcat-card-secure { display: flex; align-items: center; gap: 6px; margin: 14px 0 0; color: #77707f; font-size: 12.5px; }
  .pcat-card-secure .material-symbols-outlined { font-size: 16px; }
  @media (max-width: 480px) {
    .pcat-modal { align-items: flex-end; padding: 0; }
    .pcat-modal-panel { max-width: none; border-radius: 16px 16px 0 0; }
    .pcat-modal-actions { flex-direction: column-reverse; }
    .pcat-modal-actions button { width: 100%; }
  }
</style>
<div class="pcat-toast" id="pcatToast" role="status" aria-live="polite" data-flash="{{ session('plans_toast') }}" data-flash-error="{{ session('plans_error') }}"><span class="material-symbols-outlined" aria-hidden="true">check_circle</span><span id="pcatToastText"></span></div>
<div class="pcat-modal" id="pcatCardModal" role="dialog" aria-modal="true" aria-labelledby="pcatCardTitle" hidden
  @if ($billingEnabled)
  data-card-url="{{ route($routePrefix.'.billing.card') }}"
  data-confirm-url="{{ route($routePrefix.'.billing.card-confirm') }}"
  data-return-url="{{ route($routePrefix.'.billing.card-return') }}"
  @endif>
  <div class="pcat-modal-panel pcat-card-panel">
    <div class="pcat-modal-icon"><span class="material-symbols-outlined" aria-hidden="true">credit_card</span></div>
    <h3 class="pcat-modal-title" id="pcatCardTitle">Add a card</h3>
    <p class="pcat-modal-body" id="pcatCardBody"></p>
    <div class="pcat-card-element" id="pcatCardElement"></div>
    <p class="pcat-card-error" id="pcatCardError" role="alert" hidden></p>
    <p class="pcat-card-secure"><span class="material-symbols-outlined" aria-hidden="true">lock</span>Your card details go straight to Stripe and are never stored by Bookpay.</p>
    <div class="pcat-modal-actions">
      <button type="button" class="pcat-modal-cancel" data-pcat-card-cancel>Cancel</button>
      <button type="button" class="pcat-modal-confirm" id="pcatCardConfirm" disabled>Save card</button>
    </div>
  </div>
</div>
<div class="pcat-modal" id="pcatModal" role="dialog" aria-modal="true" aria-labelledby="pcatModalTitle" aria-describedby="pcatModalBody" hidden>
  <div class="pcat-modal-panel">
    <div class="pcat-modal-icon"><span class="material-symbols-outlined" id="pcatModalIcon" aria-hidden="true">workspace_premium</span></div>
    <h3 class="pcat-modal-title" id="pcatModalTitle"></h3>
    <p class="pcat-modal-body" id="pcatModalBody"></p>
    <ul class="pcat-modal-points" id="pcatModalPoints"></ul>
    <div class="pcat-modal-actions">
      <button type="button" class="pcat-modal-cancel" data-pcat-modal-cancel>Cancel</button>
      <button type="button" class="pcat-modal-confirm" id="pcatModalConfirm"></button>
    </div>
  </div>
</div>
<script>
  // Plan selection: records the plan, starts a free trial when available, and charges through Stripe when due.
  (function () {
    var TOAST_KEY = 'pcat-toast';
    var timer = null;

    function toast(message, isError) {
      var el = document.getElementById('pcatToast');
      if (!el) return;
      el.classList.toggle('error', !!isError);
      el.querySelector('.material-symbols-outlined').textContent = isError ? 'error' : 'check_circle';
      document.getElementById('pcatToastText').textContent = message;
      el.classList.add('show');
      clearTimeout(timer);
      timer = setTimeout(function () { el.classList.remove('show'); }, 2800);
    }

    // Messages from the server after coming back from Stripe (card saved / payment problem).
    (function () {
      var el = document.getElementById('pcatToast');
      if (!el) return;
      var ok = el.getAttribute('data-flash');
      var err = el.getAttribute('data-flash-error');
      if (err) setTimeout(function () { toast(err, true); }, 150);
      else if (ok) setTimeout(function () { toast(ok); }, 150);
    })();

    // Show the toast saved before the reload.
    try {
      var pending = sessionStorage.getItem(TOAST_KEY);
      if (pending) {
        sessionStorage.removeItem(TOAST_KEY);
        setTimeout(function () { toast(pending); }, 150);
      }
    } catch (e) {}

    // ---- Confirm modal -------------------------------------------------------
    var modal = document.getElementById('pcatModal');
    var confirmBtn = document.getElementById('pcatModalConfirm');
    var pendingAction = null;
    var returnFocus = null;

    function openModal(options) {
      document.getElementById('pcatModalIcon').textContent = options.icon || 'workspace_premium';
      document.getElementById('pcatModalTitle').textContent = options.title;
      document.getElementById('pcatModalBody').textContent = options.body || '';
      var points = document.getElementById('pcatModalPoints');
      points.innerHTML = '';
      (options.points || []).forEach(function (text) {
        var li = document.createElement('li');
        li.innerHTML = '<span class="material-symbols-outlined" aria-hidden="true">check</span>';
        li.appendChild(document.createTextNode(text));
        points.appendChild(li);
      });
      points.hidden = !(options.points || []).length;
      confirmBtn.textContent = options.confirmLabel;
      confirmBtn.dataset.label = options.confirmLabel;
      confirmBtn.dataset.busyLabel = options.busyLabel || 'Please wait…';
      confirmBtn.disabled = false;
      pendingAction = options.onConfirm;
      returnFocus = document.activeElement;

      modal.hidden = false;
      modal.classList.add('open');
      document.body.style.overflow = 'hidden';
      requestAnimationFrame(function () { modal.classList.add('visible'); });
      setTimeout(function () { confirmBtn.focus(); }, 60);
    }

    function closeModal() {
      if (!modal.classList.contains('open') || confirmBtn.disabled) return;
      modal.classList.remove('visible');
      document.body.style.overflow = '';
      setTimeout(function () {
        modal.classList.remove('open');
        modal.hidden = true;
      }, 200);
      pendingAction = null;
      if (returnFocus && returnFocus.focus) returnFocus.focus();
    }

    confirmBtn.addEventListener('click', function () {
      if (!pendingAction) return;
      confirmBtn.disabled = true;
      confirmBtn.textContent = confirmBtn.dataset.busyLabel;
      pendingAction();
    });
    modal.addEventListener('click', function (event) {
      if (event.target === modal || event.target.closest('[data-pcat-modal-cancel]')) closeModal();
    });
    document.addEventListener('keydown', function (event) {
      if (!modal.classList.contains('open')) return;
      if (event.key === 'Escape') closeModal();
      if (event.key === 'Tab') {
        // Keep focus inside the dialog.
        var focusable = modal.querySelectorAll('button:not([disabled])');
        if (!focusable.length) return;
        var first = focusable[0];
        var last = focusable[focusable.length - 1];
        if (event.shiftKey && document.activeElement === first) { last.focus(); event.preventDefault(); }
        else if (!event.shiftKey && document.activeElement === last) { first.focus(); event.preventDefault(); }
      }
    });

    // ---- Card form (Stripe Elements, on our page) -----------------------------
    var cardModal = document.getElementById('pcatCardModal');
    var cardConfirm = document.getElementById('pcatCardConfirm');
    var cardError = document.getElementById('pcatCardError');
    var cardMount = document.getElementById('pcatCardElement');
    var stripeJsPromise = null;
    var stripeByKey = {};
    var card = null; // { stripe, elements, element, busy, reloadOnClose }

    function loadStripeJs() {
      if (window.Stripe) return Promise.resolve();
      if (!stripeJsPromise) {
        stripeJsPromise = new Promise(function (resolve, reject) {
          var script = document.createElement('script');
          script.src = 'https://js.stripe.com/v3/';
          script.onload = resolve;
          script.onerror = function () {
            stripeJsPromise = null;
            reject(new Error('Could not load the card form. Check your connection and try again.'));
          };
          document.head.appendChild(script);
        });
      }
      return stripeJsPromise;
    }

    function showCardError(message) {
      cardError.textContent = message;
      cardError.hidden = !message;
    }

    function jsonPost(url, data) {
      var token = document.querySelector('meta[name="csrf-token"]');
      return fetch(url, {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' },
        body: JSON.stringify(data || {})
      }).then(function (response) {
        return response.json().catch(function () { return {}; }).then(function (body) {
          body.ok = response.ok;
          return body;
        });
      });
    }

    // options: { title, body, confirmLabel, busyLabel, planId, period }
    function openCardModal(options) {
      // Close the confirm modal if it is open.
      if (modal.classList.contains('open')) { confirmBtn.disabled = false; closeModal(); }

      card = { busy: false, reloadOnClose: false, busyLabel: options.busyLabel || 'Saving…', label: options.confirmLabel || 'Save card' };
      document.getElementById('pcatCardTitle').textContent = options.title || 'Add a card';
      document.getElementById('pcatCardBody').textContent = options.body || '';
      cardMount.innerHTML = '<div class="pcat-card-loading"><span class="material-symbols-outlined" aria-hidden="true">progress_activity</span>Loading secure card form…</div>';
      showCardError('');
      cardConfirm.textContent = card.label;
      cardConfirm.disabled = true;

      cardModal.hidden = false;
      cardModal.classList.add('open');
      document.body.style.overflow = 'hidden';
      requestAnimationFrame(function () { cardModal.classList.add('visible'); });

      var state = card;
      jsonPost(cardModal.getAttribute('data-card-url'), { plan_id: options.planId || null, period: options.period || null })
        .then(function (body) {
          if (!body.ok || !body.client_secret) throw new Error(body.message || 'Could not open the card form. Please try again.');
          if (!body.publishable_key) throw new Error('Card payments are not set up yet.');
          return loadStripeJs().then(function () { return body; });
        })
        .then(function (body) {
          if (state !== card) return; // closed meanwhile
          var stripe = stripeByKey[body.publishable_key] || (stripeByKey[body.publishable_key] = window.Stripe(body.publishable_key));
          var font = window.getComputedStyle(document.body).fontFamily;
          var elements = stripe.elements({
            clientSecret: body.client_secret,
            appearance: {
              theme: 'stripe',
              variables: { colorPrimary: '#3e007c', colorText: '#1d1a21', colorDanger: '#C62828', borderRadius: '10px', fontFamily: font, spacingUnit: '4px' }
            }
          });
          var element = elements.create('payment', { layout: 'tabs' });
          cardMount.innerHTML = '';
          element.mount(cardMount);
          element.on('ready', function () { if (state === card) { cardConfirm.disabled = false; element.focus(); } });
          element.on('change', function () { showCardError(''); });
          state.stripe = stripe;
          state.elements = elements;
          state.element = element;
        })
        .catch(function (error) {
          if (state !== card) return;
          cardMount.innerHTML = '';
          showCardError(error.message);
        });
    }

    function closeCardModal() {
      if (!card || card.busy) return;
      var reload = card.reloadOnClose;
      if (card.element) { try { card.element.destroy(); } catch (e) {} }
      card = null;
      cardModal.classList.remove('visible');
      document.body.style.overflow = '';
      setTimeout(function () { cardModal.classList.remove('open'); cardModal.hidden = true; }, 200);
      if (reload) window.location.reload();
    }

    cardConfirm.addEventListener('click', function () {
      if (!card || !card.elements || card.busy) return;
      var state = card;
      state.busy = true;
      cardConfirm.disabled = true;
      cardConfirm.textContent = state.busyLabel;
      showCardError('');

      function fail(message) {
        state.busy = false;
        cardConfirm.disabled = false;
        cardConfirm.textContent = state.label;
        showCardError(message);
      }

      state.stripe.confirmSetup({
        elements: state.elements,
        redirect: 'if_required',
        confirmParams: { return_url: cardModal.getAttribute('data-return-url') }
      }).then(function (result) {
        if (result.error) { fail(result.error.message || 'Your card was not saved.'); return; }
        return jsonPost(cardModal.getAttribute('data-confirm-url'), { setup_intent: result.setupIntent.id }).then(function (body) {
          if (!body.ok) {
            if (body.card_saved) state.reloadOnClose = true; // card is saved even though the plan didn't change
            fail(body.message || 'Your card was not saved. Please try again.');
            return;
          }
          try { sessionStorage.setItem(TOAST_KEY, body.message || 'Card saved.'); } catch (e) {}
          window.location.reload();
        });
      }).catch(function () {
        fail('Something went wrong. Please try again.');
      });
    });

    cardModal.addEventListener('click', function (event) {
      if (event.target === cardModal || event.target.closest('[data-pcat-card-cancel]')) closeCardModal();
    });
    document.addEventListener('keydown', function (event) {
      if (event.key === 'Escape' && cardModal.classList.contains('open')) closeCardModal();
    });

    // ---- Request -------------------------------------------------------------
    // Billing period shown by the Monthly / Annual toggle: the one the artist is choosing.
    function chosenPeriod(el) {
      var root = el.closest('.pcat') || document;
      var on = root.querySelector('[data-pcat-per].on');
      return on && on.getAttribute('data-pcat-per') === 'y' ? 'annual' : 'monthly';
    }

    // Billing context for the confirm texts.
    var pcatRoot = document.querySelector('.pcat');
    var hasCard = !!pcatRoot && pcatRoot.getAttribute('data-has-card') === '1';
    var cardLabel = (pcatRoot && pcatRoot.getAttribute('data-card-label')) || 'your card';
    var hasSubscription = !!pcatRoot && pcatRoot.getAttribute('data-has-subscription') === '1';
    var onTrialNow = !!pcatRoot && pcatRoot.getAttribute('data-on-trial') === '1';
    // A paid period is still running (maybe not renewing).
    var hasPaidPeriod = !!pcatRoot && pcatRoot.getAttribute('data-has-paid-period') === '1';
    // Its renewal date and billing type: an upgrade charges the difference for the time left now;
    // a different billing type chosen with it starts on that date.
    var paidPeriodEnd = (hasPaidPeriod && pcatRoot.getAttribute('data-paid-period-end')) || '';
    var paidPeriodInterval = (hasPaidPeriod && pcatRoot.getAttribute('data-paid-period-interval')) || '';

    // What this plan costs for the period being chosen ('' = free plan).
    function chargeFor(el, period) {
      return el.getAttribute(period === 'annual' ? 'data-plan-charge-y' : 'data-plan-charge-m') || '';
    }

    function post(url, button) {
      var token = document.querySelector('meta[name="csrf-token"]');
      button.disabled = true;
      fetch(url, {
        method: 'POST',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': token ? token.content : '' },
        body: JSON.stringify({ period: chosenPeriod(button) })
      }).then(function (response) {
        return response.json().catch(function () { return {}; }).then(function (body) {
          if (!response.ok) throw new Error(body.message || 'Could not change your plan. Please try again.');
          return body;
        });
      }).then(function (body) {
        if (body.needs_card) {
          // The server wants a card first (no card on file): show the card form for this plan.
          button.disabled = false;
          var charge = chargeFor(button, body.period);
          openCardModal({
            title: 'Switch to ' + (button.getAttribute('data-plan-name') || 'this plan'),
            body: charge ? charge + ' is charged now, then ' + (body.period === 'annual' ? 'every year' : 'every month') + '.' : 'Add a card to continue.',
            confirmLabel: charge ? 'Pay ' + charge + ' and switch' : 'Save card',
            busyLabel: 'Charging…',
            planId: body.plan_id,
            period: body.period
          });
          return;
        }
        try { sessionStorage.setItem(TOAST_KEY, body.message || 'Plan updated.'); } catch (e) {}
        window.location.reload();
      }).catch(function (error) {
        button.disabled = false;
        confirmBtn.disabled = false;
        closeModal();
        toast(error.message, true);
      });
    }

    document.addEventListener('click', function (event) {
      var select = event.target.closest('[data-plan-select]');
      if (select) {
        var name = select.getAttribute('data-plan-name');
        var days = parseInt(select.getAttribute('data-plan-trial-days'), 10) || 0;
        var then = select.getAttribute('data-plan-then') || 'your previous plan';
        var url = select.getAttribute('data-plan-select');

        var resume = select.getAttribute('data-plan-trial-resume') === '1';
        var period = chosenPeriod(select);
        var billedText = period === 'annual' ? 'billed yearly' : 'billed monthly';
        var every = period === 'annual' ? 'every year' : 'every month';
        var charge = chargeFor(select, period);
        var trialCardPoint = charge && hasCard
          ? 'Your card (' + cardLabel + ') is charged ' + charge + ' when the trial ends, then ' + every + '.'
          : 'No card needed to start.';

        var pendingPeriod = select.getAttribute('data-plan-pending-period');
        var renewsOn = select.getAttribute('data-plan-renews-on');
        var pendingOther = select.getAttribute('data-plan-pending-other');
        if (select.hasAttribute('data-plan-current-period') && pendingOther && period === select.getAttribute('data-plan-current-period')) {
          // A move to another plan is booked: picking this plan again keeps it.
          openModal({
            icon: 'event_repeat',
            title: 'Stay on ' + name + '?',
            body: 'Your move to ' + pendingOther + ' on ' + renewsOn + ' is cancelled. ' + name + ' renews on ' + renewsOn + ' at ' + charge + (period === 'annual' ? ' for the year.' : ' for the month.'),
            confirmLabel: 'Stay on ' + name,
            busyLabel: 'Saving…',
            onConfirm: function () { post(url, select); }
          });
          return;
        }
        if (select.hasAttribute('data-plan-current-period') && pendingPeriod && period !== pendingPeriod) {
          // A billing type switch is booked: picking the current one again keeps it.
          var keepWord = period === 'annual' ? 'yearly' : 'monthly';
          openModal({
            icon: 'event_repeat',
            title: 'Keep ' + keepWord + ' billing?',
            body: 'Your switch to ' + (pendingPeriod === 'annual' ? 'yearly' : 'monthly') + ' on ' + renewsOn + ' is cancelled. ' + name + ' renews on ' + renewsOn + ' at ' + charge + (period === 'annual' ? ' for the year.' : ' for the month.'),
            confirmLabel: 'Keep ' + keepWord,
            busyLabel: 'Saving…',
            onConfirm: function () { post(url, select); }
          });
          return;
        }
        if (select.hasAttribute('data-plan-current-period') && renewsOn && period === 'annual' && select.getAttribute('data-plan-current-period') === 'monthly') {
          // Monthly → yearly starts at the next billing date, nothing is charged now.
          openModal({
            icon: 'event_repeat',
            title: 'Switch ' + name + ' to yearly billing?',
            body: 'You stay on monthly billing until ' + renewsOn + '.',
            points: [
              'From ' + renewsOn + ' you pay ' + charge + ' once a year' + (hasCard ? ', charged to ' + cardLabel : '') + '. Annual saves 30%.',
              'Nothing is charged now. You can change your mind before then.'
            ],
            confirmLabel: 'Switch on ' + renewsOn,
            busyLabel: 'Saving…',
            onConfirm: function () { post(url, select); }
          });
          return;
        }
        if (select.hasAttribute('data-plan-current-period') && renewsOn && period === 'monthly' && select.getAttribute('data-plan-current-period') === 'annual') {
          // Year already paid: monthly starts when it ends, nothing is charged now.
          openModal({
            icon: 'event_repeat',
            title: 'Switch ' + name + ' to monthly billing?',
            body: 'Your year is already paid, so you stay on yearly until ' + renewsOn + '.',
            points: [
              'From ' + renewsOn + ' you pay ' + charge + ' every month' + (hasCard ? ', charged to ' + cardLabel : '') + '.',
              'Nothing is charged now. You can change your mind before then.'
            ],
            confirmLabel: 'Switch on ' + renewsOn,
            busyLabel: 'Saving…',
            onConfirm: function () { post(url, select); }
          });
          return;
        }
        if (select.hasAttribute('data-plan-current-period')) {
          openModal({
            icon: 'event_repeat',
            title: 'Switch ' + name + ' to ' + (period === 'annual' ? 'yearly' : 'monthly') + ' billing?',
            body: (!charge
              ? 'You stay on ' + name + ', billed ' + (period === 'annual' ? 'yearly. Annual saves 30%.' : 'monthly.')
              : period === 'annual'
              ? 'You stay on ' + name + ' and pay ' + charge + ' once a year instead of every month. Annual saves 30%.'
              : 'You stay on ' + name + ' and pay ' + charge + ' every month instead of once a year.')
              + (onTrialNow ? ' Your free trial carries on.' : (hasSubscription ? ' The new period is charged now; what’s left of the current one is credited.' : '')),
            confirmLabel: period === 'annual' ? 'Switch to yearly' : 'Switch to monthly',
            busyLabel: 'Switching…',
            onConfirm: function () { post(url, select); }
          });
          return;
        }
        var downgradeOn = select.getAttribute('data-plan-downgrade-on');
        if (downgradeOn && charge) {
          // Cheaper plan: what they paid for runs out first, the new plan starts at renewal.
          var from = select.getAttribute('data-plan-from') || 'your current plan';
          openModal({
            icon: 'event_repeat',
            title: 'Switch to ' + name + ' on ' + downgradeOn + '?',
            body: 'You’ve already paid for ' + from + ', so you keep it until ' + downgradeOn + '.',
            points: [
              'From ' + downgradeOn + ' you’re on ' + name + ' and pay ' + charge + ' ' + every + (hasCard ? ', charged to ' + cardLabel : '') + '.',
              'Nothing is charged now. You can change your mind before then.'
            ],
            confirmLabel: 'Switch on ' + downgradeOn,
            busyLabel: 'Saving…',
            onConfirm: function () { post(url, select); }
          });
          return;
        }
        if (downgradeOn && !charge) {
          // Paid → Free: what they paid for runs out first, then the free plan, no refund.
          var fromPlan = select.getAttribute('data-plan-from') || 'your current plan';
          openModal({
            icon: 'event_repeat',
            title: 'Switch to ' + name + ' on ' + downgradeOn + '?',
            body: 'You’ve already paid for ' + fromPlan + ', so you keep it until ' + downgradeOn + '.',
            points: [
              'From ' + downgradeOn + ' you’re on ' + name + ' and there are no more payments.',
              'Nothing is charged or refunded. You can change your mind before then.'
            ],
            confirmLabel: 'Switch on ' + downgradeOn,
            busyLabel: 'Saving…',
            onConfirm: function () { post(url, select); }
          });
          return;
        }
        var dayWord = days === 1 ? ' day' : ' days';

        if (days > 0 && resume) {
          openModal({
            icon: 'redeem',
            title: 'Resume your ' + name + ' trial?',
            body: 'You left this trial early, so you still have ' + days + dayWord + ' of it free.',
            points: [
              trialCardPoint,
              'Your trial picks up where you left off.',
              "If you don't upgrade, you move to " + then + ' when the trial ends.'
            ],
            confirmLabel: 'Resume free trial',
            busyLabel: 'Resuming trial…',
            onConfirm: function () { post(url, select); }
          });
        } else if (days > 0) {
          openModal({
            icon: 'redeem',
            title: 'Start your ' + days + '-day ' + name + ' trial?',
            body: 'You get everything in ' + name + ' free for ' + days + dayWord + '.',
            points: [
              trialCardPoint,
              'You get one free trial. If you switch to another plan, it ends for good.',
              "If you don't upgrade, you move to " + then + ' when the trial ends.'
            ],
            confirmLabel: 'Start free trial',
            busyLabel: 'Starting trial…',
            onConfirm: function () { post(url, select); }
          });
        } else {
          var paidUntil = select.getAttribute('data-plan-paid-until');
          if (charge && hasCard && paidUntil && select.getAttribute('data-plan-paid-period') === period) {
            // Left this plan but its paid period hasn't ended: switching back is free until then.
            openModal({
              icon: 'replay',
              title: 'Switch back to ' + name + '?',
              body: 'You’ve already paid for ' + name + ' until ' + paidUntil + ', so nothing is charged now.',
              points: [
                'It renews on ' + paidUntil + ' at ' + charge + ' ' + (period === 'annual' ? 'a year' : 'a month') + ', charged to ' + cardLabel + '.',
                'Switch to a free plan anytime to stop payments.'
              ],
              confirmLabel: 'Switch back to ' + name,
              busyLabel: 'Switching…',
              onConfirm: function () { post(url, select); }
            });
          } else if (charge && !hasCard) {
            openCardModal({
              title: 'Switch to ' + name,
              body: charge + ' is charged now, then ' + every + '.' + (onTrialNow ? ' Your free trial ends now.' : '') + ' Switch to a free plan anytime to stop payments.',
              confirmLabel: 'Pay ' + charge + ' and switch',
              busyLabel: 'Charging…',
              planId: (url.match(/plans\/(\d+)\/select/) || [])[1],
              period: period
            });
          } else if (charge && hasCard && paidPeriodEnd) {
            // Upgrade inside a paid period: pay the difference for the time left now. A different
            // billing type chosen with it starts on the renewal date.
            var laterType = paidPeriodInterval && paidPeriodInterval !== period;
            openModal({
              icon: 'upgrade',
              title: 'Switch to ' + name + '?',
              body: 'You get ' + name + ' right away, including its commission rate.',
              points: [
                'The price difference for the rest of your current period (until ' + paidPeriodEnd + ') is charged now to ' + cardLabel + '.',
                laterType
                  ? 'From ' + paidPeriodEnd + ' you pay ' + charge + ' ' + every + ' (' + (period === 'annual' ? 'yearly' : 'monthly') + ' billing starts then).'
                  : 'From ' + paidPeriodEnd + ' you pay ' + charge + ' ' + every + '.',
                'If the payment fails, your plan doesn’t change.'
              ],
              confirmLabel: 'Pay difference and switch',
              busyLabel: 'Charging…',
              onConfirm: function () { post(url, select); }
            });
          } else if (charge) {
            openModal({
              icon: 'credit_card',
              title: 'Switch to ' + name + '?',
              body: charge + ' is charged now to ' + cardLabel + ', then ' + every + '.'
                + (onTrialNow ? ' Your free trial ends now and can’t be restarted.' : '')
                + (hasPaidPeriod ? ' What’s left of your paid period is credited.' : ''),
              points: ['Switch to a free plan anytime to stop payments.'],
              confirmLabel: 'Pay ' + charge + ' and switch',
              busyLabel: 'Charging…',
              onConfirm: function () { post(url, select); }
            });
          } else {
            openModal({
              icon: 'swap_horiz',
              title: 'Switch to ' + name + '?',
              body: 'Your plan changes to ' + name + ' right away.' + (onTrialNow ? ' Your free trial ends for good.' : '')
                + (hasSubscription ? ' Your paid plan won’t renew, so there are no more payments.' : ' You can change it again anytime.'),
              confirmLabel: 'Switch to ' + name,
              busyLabel: 'Switching…',
              onConfirm: function () { post(url, select); }
            });
          }
        }
        return;
      }

      // Billing card: "Add card" / "Change card" → card form in a modal.
      var cardButton = event.target.closest('[data-billing-card]');
      if (cardButton) {
        var changing = hasCard;
        openCardModal({
          title: changing ? 'Change card' : 'Add a card',
          body: changing
            ? 'Your new card is used for your next plan payments.'
            : 'Your card is used for your plan payments.',
          confirmLabel: 'Save card',
          busyLabel: 'Saving…'
        });
        return;
      }

      var founding = event.target.closest('[data-plan-founding]');
      if (founding) {
        var onTrial = founding.getAttribute('data-on-trial') === '1';
        var foundingOn = founding.getAttribute('data-founding-on');
        if (foundingOn) {
          // Paid period running: Founding starts when it ends, nothing is refunded.
          openModal({
            icon: 'verified',
            title: 'Switch to Founding on ' + foundingOn + '?',
            body: 'You’ve already paid for your current plan, so you keep it until ' + foundingOn + '.',
            points: [
              'From ' + foundingOn + ' you’re back on your Founding terms: no subscription and no commission.',
              'Nothing is charged or refunded. You can change your mind before then.'
            ],
            confirmLabel: 'Switch on ' + foundingOn,
            busyLabel: 'Saving…',
            onConfirm: function () { post(founding.getAttribute('data-plan-founding'), founding); }
          });
          return;
        }
        openModal({
          icon: 'verified',
          title: 'Switch back to Founding?',
          body: 'You go back to your Founding terms: no subscription and no commission.' + (onTrial ? ' Your free trial ends now.' : '')
            + (hasSubscription ? ' Your paid plan won’t renew, so there are no more payments.' : ''),
          confirmLabel: 'Switch to Founding',
          busyLabel: 'Switching…',
          onConfirm: function () { post(founding.getAttribute('data-plan-founding'), founding); }
        });
      }
    });
  })();

  // Monthly / Annual toggle: swaps displayed prices and the billing period a plan is chosen with.
  document.addEventListener('click', function (event) {
    var button = event.target.closest('[data-pcat-per]');
    if (!button) return;
    var root = button.closest('.pcat');
    var period = button.getAttribute('data-pcat-per');
    root.querySelectorAll('[data-pcat-per]').forEach(function (b) {
      var active = b === button;
      b.classList.toggle('on', active);
      b.setAttribute('aria-pressed', active ? 'true' : 'false');
    });
    root.querySelectorAll('[data-pcat-text]').forEach(function (el) {
      el.textContent = el.getAttribute('data-' + period);
    });
    // Current paid plan: "Current plan" on its own period, otherwise offer to change billing period.
    root.querySelectorAll('[data-plan-current-period]').forEach(function (btn) {
      var same = (btn.getAttribute('data-plan-current-period') === 'annual') === (period === 'y');
      var pending = btn.getAttribute('data-plan-pending-period');
      var renews = btn.getAttribute('data-plan-renews-on');
      var label;
      if (btn.getAttribute('data-plan-pending-other') && same) {
        // A move to another plan is booked: this side offers to stay.
        same = false;
        label = 'Stay on ' + (btn.getAttribute('data-plan-name') || 'this plan');
      } else if (pending) {
        // A billing type switch is booked for the renewal date: that side is shown as booked, the other keeps the current one.
        same = (pending === 'annual') === (period === 'y');
        label = same
          ? (pending === 'annual' ? 'Yearly from ' : 'Monthly from ') + renews
          : (pending === 'annual' ? 'Keep monthly billing' : 'Keep yearly billing');
      } else {
        label = same ? 'Current plan' : (period === 'y'
          ? (renews ? 'Switch to yearly on ' + renews : 'Switch to yearly billing')
          : (renews ? 'Switch to monthly on ' + renews : 'Switch to monthly billing'));
      }
      btn.disabled = same;
      btn.setAttribute('aria-disabled', same ? 'true' : 'false');
      btn.textContent = label;
    });
    // Plan a downgrade is booked to: that period shows as booked, the other can still be chosen.
    root.querySelectorAll('[data-plan-pending-target-period]').forEach(function (btn) {
      var target = btn.getAttribute('data-plan-pending-target-period');
      var booked = target === 'any' || (target === 'annual') === (period === 'y'); // 'any': a free plan
      btn.disabled = booked;
      btn.setAttribute('aria-disabled', booked ? 'true' : 'false');
      btn.textContent = booked ? 'Starts ' + btn.getAttribute('data-plan-downgrade-on') : btn.getAttribute('data-plan-label');
    });
  });

  // Start the toggle on the artist's own billing period.
  document.querySelectorAll('.pcat[data-pcat-default="y"] [data-pcat-per="y"]').forEach(function (btn) { btn.click(); });
</script>
@endonce
