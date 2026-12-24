@extends('layouts.studio-dashboard-layout')

@section('title', 'Account · Plans')

@push('styles')
@include('shared.account.plan-card-styles')
@endpush

@section('content')
<div class="head">
  <div>
    <h1>Account</h1>
    <div class="sub">Your studio plan and its terms.</div>
  </div>
</div>

@include('studio.account._tabs', ['accountTab' => 'plans'])

@include('shared.account.plan-card', [
  'isFounding' => $isFounding,
  'foundingEligible' => $foundingEligible ?? false,
  'foundingUrl' => route('studio.account.plans.founding'),
  'currentPlan' => $currentPlan ?? null,
  'currentTrial' => $currentTrial ?? null,
  'billingPeriod' => $billingPeriod ?? null,
  'billing' => $billing ?? null,
])

{{-- Studio plans from Admin → Plans (Audience: Studio), billed through Stripe like artist plans. --}}
@include('shared.account.plan-catalog', [
  'catalogPlans' => $catalogPlans ?? [],
  'catalogFeatures' => $catalogFeatures ?? [],
  'catalogPeriod' => $catalogPeriod ?? 'm',
  'billingCard' => $billingCard ?? [],
  'routePrefix' => $routePrefix ?? 'studio.account.plans',
])
@endsection
