{{-- Adding this artist goes above the plan's included number: what it costs, before anything is charged. --}}
@if(! empty($nextArtistQuote))
  @php($q = $nextArtistQuote)
  <div class="extra-artist-note" role="note" style="display:flex;gap:10px;align-items:flex-start;margin-top:14px;padding:12px 14px;border:1px solid #E4D4F5;border-radius:10px;background:#FBF7FF;color:#3B2A4D;font-size:12.5px;line-height:1.5">
    <span class="ms" aria-hidden="true" style="font-size:18px;color:#3E007C">group_add</span>
    <div>
      <b>This is artist {{ $q['number'] }}. {{ $q['plan'] }} includes {{ $q['included'] }}.</b>
      Each extra artist is {{ $q['per_period'] }}.
      @if($q['charge_now'])
        <b>{{ $q['charge_now'] }} is charged now</b> for the rest of this period, then it's part of your plan price from {{ $q['renews_on'] }}.
      @else
        Nothing is charged now; it's part of your plan price from your next payment.
      @endif
      Pending invites count. If you remove the artist later, the fee stops at the end of the period, with no refund.
      @if($q['charge_now'] && ! $q['has_card'])
        <br><a href="{{ route('studio.account.plans') }}" style="color:#3E007C;font-weight:700;text-decoration:underline">Add a card on your Plan page</a> first.
      @endif
    </div>
  </div>
@endif
