@php
  $authUser = auth()->user();
  $artistName = trim(($authUser?->first_name ?? '') . ' ' . ($authUser?->last_name ?? ''));
  if ($artistName === '') {
    $artistName = $authUser?->email ?? 'Artist';
  }
  $artistEmail = $authUser?->email ?? '';
  $artistInitials = strtoupper(substr(preg_replace('/\s+/', '', $artistName) ?: 'AR', 0, 2));
  $activeNav = $activeNav ?? null;

  $avatarUrl = null;
  $avatarPath = trim((string) ($authUser?->userDetail?->avatar ?? ''));
  if ($avatarPath !== '') {
    $avatarUrl = str_starts_with($avatarPath, 'http')
      ? $avatarPath
      : asset(ltrim($avatarPath, '/'));
  }

@endphp
<!DOCTYPE html>
<html lang="en">
<head>
  @include('layouts.partials.google-analytics')
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="only light">
  <meta name="csrf-token" content="{{ csrf_token() }}">
  <title>@yield('title', 'Artist dashboard') — Bookpay</title>
  <link rel="icon" href="{{ asset('design/images/icons/favicon.png') }}">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@24,400,0,0&display=block" rel="stylesheet">
  <style>
    :root{
      --bg:#FFF6FF;--card:#fff;--line:#E8DFEA;--tint:#FAF0FB;--tintline:#F1E7F3;--ink:#1A1A1A;
      --muted:#6F6874;--faint:#9A929E;--pri:#3E007C;--pril:#F3E8FF;--chip:#F0EDF2;--green:#00A650;--greenl:#E6F8EE;
      --amber:#B86E00;--amberl:#FFF3DE;--red:#C62828;--redl:#FDECEC;--blue:#1E5BD8;--bluel:#E8F0FF
    }
    *{box-sizing:border-box;margin:0;padding:0}
    html{height:100%}
    body{
      font-family:'Plus Jakarta Sans',system-ui,sans-serif;
      background:var(--bg);color:var(--ink);font-size:14px;
      width:100%;display:flex;
      height:100vh;height:100dvh;overflow:hidden;
    }
    a{color:inherit;text-decoration:none}
    .ms{
      font-family:'Material Symbols Outlined';font-weight:normal;font-style:normal;font-size:20px;line-height:1;
      display:inline-block;-webkit-font-smoothing:antialiased;
      font-variation-settings:'FILL' 0,'wght' 400,'GRAD' 0,'opsz' 24;vertical-align:middle
    }

    /* Fixed viewport shell: sidebar stays put; only main scrolls */
    aside{
      width:232px;background:#1A1A1A;color:#DEDEDE;padding:22px 14px 18px;
      display:flex;flex-direction:column;flex-shrink:0;
      height:100%;min-height:0;overflow:visible;position:relative;z-index:40;
    }
    .logo{
      font-family:'Space Grotesk',system-ui,sans-serif;font-size:25px;font-weight:700;
      letter-spacing:-.055em;color:#fff;text-decoration:none;padding-left:6px;display:block
    }
    .tag{font-size:8.5px;letter-spacing:1.4px;color:#8C8C8C;padding-left:6px;margin-top:2px;line-height:1.35}
    .topline{display:flex;align-items:center;justify-content:space-between;gap:8px;flex-shrink:0}
    .burger{display:none;background:none;border:0;color:#fff;padding:6px;border-radius:8px;cursor:pointer}
    .burger .ms{font-size:26px}

    aside nav{
      margin-top:14px;display:flex;flex-direction:column;gap:3px;
      flex:1;min-height:0;overflow-x:hidden;overflow-y:auto;overscroll-behavior:contain
    }
    aside nav a,aside nav button.navlink{
      display:flex;align-items:center;gap:12px;padding:9px 12px;border-radius:12px;
      font-family:inherit;font-weight:500;font-size:14.5px;line-height:normal;
      color:#DEDEDE;text-decoration:none;
      border:0;background:none;cursor:pointer;width:100%;text-align:left
    }
    aside nav a .ms,aside nav button.navlink .ms{font-size:21px;color:#DEDEDE}
    aside nav a.on,aside nav button.navlink.on{background:#fff;color:var(--pri);font-weight:600}
    aside nav a.on .ms,aside nav button.navlink.on .ms{color:var(--pri)}
    .badge{background:#fff;color:#1A1A1A;border-radius:6px;font-size:11px;padding:2px 7px;font-weight:600}
    .cnt{margin-left:auto;background:#3A3A3A;color:#fff;border-radius:10px;font-size:11px;padding:1px 8px;font-weight:600;line-height:1.4;min-width:1.4em;text-align:center}
    .cnt.hidden,[hidden].cnt{display:none!important}
    aside nav a.on .cnt{background:var(--pri)}
    .ndot{margin-left:auto;width:8px;height:8px;border-radius:50%;background:var(--blue);flex-shrink:0}
    .ndot.hidden,[hidden].ndot{display:none!important}
    aside nav a.on .ndot{background:var(--blue)}
    .sep{height:1px;background:#333;margin:10px 4px;flex-shrink:0}

    .foot{margin-top:auto;flex-shrink:0}
    .foot > nav{margin:0}
    .foot .logout-btn{
      display:flex;align-items:center;gap:12px;width:100%;padding:9px 12px;border:0;border-radius:12px;
      background:none;color:#a8a8a8;font-family:inherit;font-weight:500;font-size:14.5px;line-height:normal;
      cursor:pointer;text-align:left
    }
    .foot .logout-btn .ms{font-size:21px;color:#a8a8a8}
    .user{
      display:flex;gap:10px;align-items:center;padding:14px 8px 0;border-top:1px solid #333;margin-top:10px;
      text-decoration:none;color:inherit
    }
    .av{
      width:36px;height:36px;border-radius:50%;background:var(--pri);color:#fff;
      display:flex;align-items:center;justify-content:center;font-weight:700;font-size:13px;
      flex:none;overflow:hidden;position:relative
    }
    .av.has-img{background:#fff}
    .av img{position:absolute;inset:0;width:100%;height:100%;object-fit:cover;display:block;z-index:2;background:#fff}
    .av .ini{position:relative;z-index:1}
    .av.has-img .ini{display:none}
    .user b{font-size:13px;font-weight:700;color:#fff;display:block}
    .user span{font-size:11.5px;font-weight:400;color:#9a9a9a;display:block;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:140px}

    main{
      flex:1;min-width:0;min-height:0;height:100%;
      overflow-x:hidden;overflow-y:auto;overscroll-behavior:contain;
      padding:36px 48px 56px
    }
    .wrap{max-width:1112px}

    .head{display:flex;align-items:flex-start;justify-content:space-between;gap:24px;flex-wrap:wrap}
    h1{font-size:30px;font-weight:800;letter-spacing:-.6px;margin:0}
    .sub{color:var(--muted);font-size:14.5px;margin-top:4px;line-height:1.45}
    .btn{
      display:inline-flex;align-items:center;justify-content:center;gap:8px;
      background:var(--ink);color:#fff;border:0;border-radius:10px;padding:10px 16px;
      font-family:inherit;font-weight:600;font-size:13.5px;line-height:normal;
      white-space:nowrap;cursor:pointer;text-decoration:none
    }
    .btn .ms{font-size:18px}
    .btn.ghost{background:#fff;color:var(--ink);border:1px solid var(--line)}
    .btn.sm{padding:6px 11px;font-size:12.5px;border-radius:8px}
    .btn.pri{background:var(--pri)}
    .btns{display:flex;gap:10px;flex-wrap:wrap}
    .tabs{display:flex;gap:28px;border-bottom:1px solid var(--line);margin:26px 0 24px;overflow-x:auto;scrollbar-width:none}
    .tabs::-webkit-scrollbar{display:none}
    .tabs a,.tabs div{padding:0 2px 12px;font-weight:600;color:var(--muted);font-size:14.5px;display:flex;gap:7px;align-items:center;white-space:nowrap;flex-shrink:0;cursor:pointer}
    .tabs a.on,.tabs div.on{color:var(--ink);box-shadow:inset 0 -2.5px 0 var(--ink)}
    .tabs .n{background:var(--chip);color:var(--muted);border-radius:10px;font-size:11px;padding:1px 7px}
    .tabs .n.zero{background:#FFF3DE;color:#B86E00}
    .tabs a.on .n,.tabs div.on .n{background:var(--ink);color:#fff}
    .tabs a.on .n.zero,.tabs div.on .n.zero{background:#FFF3DE;color:#B86E00}
    .card{background:var(--card);border:1px solid var(--line);border-radius:16px}
    .pad{padding:20px 22px}
    .tint{background:var(--tint);border:1px solid var(--tintline);border-radius:16px}
    .ch{display:flex;align-items:center;justify-content:space-between;padding:18px 22px;border-bottom:1px solid var(--line)}
    .ch h3,h3{font-size:16px;font-weight:700;margin:0}
    .ch .l{font-weight:600;font-size:13px;display:inline-flex;gap:4px;align-items:center;color:var(--pri);text-decoration:none}
    .ch .l:hover{text-decoration:underline}
    .btn.disabled,.btn[aria-disabled="true"]{opacity:.45;pointer-events:none;cursor:not-allowed}
    .bpw-toast{position:fixed;top:22px;right:24px;bottom:auto;background:#1A1A1A;color:#fff;padding:12px 18px;border-radius:10px;font-weight:600;font-size:14px;z-index:2000;box-shadow:0 10px 30px rgba(0,0,0,.22);display:flex;gap:10px;align-items:center;max-width:calc(100% - 32px);opacity:0;transform:translateY(-8px);pointer-events:none;transition:opacity .2s,transform .2s}
    .bpw-toast.on{opacity:1;transform:translateY(0);pointer-events:auto}
    @media (max-width:600px){.bpw-toast{left:16px;right:16px;top:74px}}
    .bpw-toast .ms{color:#3DD68C}
    .muted{color:var(--muted)}.faint{color:var(--faint)}
    .pill{display:inline-flex;align-items:center;gap:5px;border-radius:20px;font-size:11.5px;font-weight:600;padding:3px 9px;white-space:nowrap}
    .pill:before{content:'';width:5px;height:5px;border-radius:50%;background:currentColor}
    .pill.nd:before{display:none}
    .g{background:var(--greenl);color:var(--green)}.p{background:var(--pril);color:#7A1FC4}.a{background:var(--amberl);color:var(--amber)}
    .r{background:var(--redl);color:var(--red)}.b{background:var(--bluel);color:var(--blue)}.k{background:var(--chip);color:var(--muted)}
    .chips{display:flex;gap:8px;flex-wrap:wrap}
    .chip{border:1px solid var(--line);background:#fff;border-radius:20px;padding:6px 13px;font-size:12.5px;font-weight:600;color:var(--muted)}
    .chip.on{background:var(--pri);border-color:var(--pri);color:#fff}
    .lbl{font-size:11px;letter-spacing:.8px;font-weight:700;color:var(--muted);text-transform:uppercase}
    .fl{font-size:13px;font-weight:700;margin-bottom:6px;display:block}
    .help{font-size:12px;color:var(--faint);margin-top:6px}
    .in{
      background:#fff;border:1px solid var(--line);border-radius:10px;padding:10px 13px;
      font-family:inherit;font-size:13.5px;font-weight:400;line-height:normal;
      display:flex;align-items:center;gap:8px;min-height:40px;width:100%;color:var(--ink);outline:none
    }
    input.in{display:block}
    .in.ph{color:var(--faint)}
    input.in:focus,.in:focus-within{border-color:#3E007C;box-shadow:0 0 0 3px #F3E8FF}
    .in .ms{font-size:18px;color:var(--faint)}
    table{width:100%;border-collapse:collapse}
    th{font-size:11px;letter-spacing:.8px;color:var(--muted);text-align:left;font-weight:700;padding:11px 16px;background:#FBF8FC;border-bottom:1px solid var(--line)}
    td{padding:14px 16px;border-bottom:1px solid #F3EEF4;font-size:13.5px;vertical-align:middle}
    tr:last-child td{border-bottom:0}
    .grid{display:grid;gap:16px}
    .ic{width:38px;height:38px;border-radius:10px;background:var(--chip);display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .ic .ms{font-size:20px}
    .ini{width:34px;height:34px;border-radius:50%;background:var(--ink);color:#fff;font-size:12px;font-weight:700;display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .row{display:flex;align-items:center;gap:12px}
    .note{border:1.5px dashed #B99BE0;background:#FBF5FF;border-radius:12px;padding:10px 14px;font-size:12.5px;color:#5B2A94;display:flex;gap:8px;align-items:center}
    .note .ms{font-size:18px}
    .help-q{display:inline-flex;align-items:center;justify-content:center;width:26px;height:26px;margin-left:8px;border-radius:50%;color:#9A929E;vertical-align:middle;text-decoration:none;position:relative;top:-2px}
    .help-q .ms{font-size:22px}.help-q:hover{color:#3E007C;background:#F3E8FF}
    .help-q:focus-visible{outline:2px solid #3E007C;outline-offset:2px}
    .acct-deact-banner{
      display:flex;align-items:center;gap:14px;flex-wrap:wrap;
      background:#FFF3DE;border:1px solid #E8C48A;border-radius:14px;
      padding:14px 16px;margin:0 0 22px
    }
    .acct-deact-banner .ico{
      width:38px;height:38px;border-radius:50%;background:#FFE7BF;color:#B86E00;
      display:flex;align-items:center;justify-content:center;flex-shrink:0
    }
    .acct-deact-banner .ico .ms{font-size:22px}
    .acct-deact-banner .txt{flex:1;min-width:200px}
    .acct-deact-banner .txt b{display:block;font-size:14.5px;font-weight:700;color:#7A4A00;margin-bottom:2px}
    .acct-deact-banner .txt span{display:block;font-size:13px;line-height:1.45;color:#8A5A18}
    .acct-deact-banner .btn{flex-shrink:0}
    .acct-deact-banner .btn:disabled{opacity:.55;cursor:not-allowed}

    @media (max-width:900px){
      body{flex-direction:column;height:auto;min-height:100vh;min-height:100dvh;overflow:auto}
      aside{width:100%;height:auto;min-height:0;padding:12px 16px;position:sticky;top:0;z-index:30;overflow:visible;background:#1A1A1A}
      aside .tag{display:none}
      .burger{display:inline-flex}
      aside nav,.foot,.navsearch{display:none}
      body.navopen{overflow:hidden;height:100vh;height:100dvh}
      body.navopen aside{
        position:fixed;inset:0;width:100%;height:100vh;height:100dvh;
        max-height:none;min-height:100vh;min-height:100dvh;
        overflow-x:hidden;overflow-y:auto;overscroll-behavior:contain;
        z-index:40;isolation:isolate;background:#1A1A1A
      }
      body.navopen aside nav{display:flex;overflow:visible;flex:none}
      body.navopen .navsearch{display:block;margin-top:12px}
      body.navopen aside .foot{display:block;margin-top:8px}
      body.navopen main{visibility:hidden;pointer-events:none}
      aside nav{margin-top:12px}
      main{height:auto;overflow:visible;padding:22px 16px 48px}
      h1{font-size:25px}
    }
  </style>
  @stack('styles')
  @yield('styles')
  {{-- Re-assert after Tailwind CDN preflight (resets heading weight to inherit) --}}
  <style>
    .head h1{font-size:30px;font-weight:800;letter-spacing:-.6px;margin:0;color:var(--ink)}
    @media(max-width:900px){.head h1{font-size:25px}}
  </style>
</head>
<body>
  <aside>
    <div class="topline">
      <a href="{{ route('artist.dashboard') }}" class="logo">bookpay</a>
      <button class="burger" type="button" aria-label="Open menu" onclick="document.body.classList.toggle('navopen')">
        <span class="ms">menu</span>
      </button>
    </div>
    <div class="tag">TATTOO ARTIST PLATFORM<br>BY INKJIN</div>

    @php
      $artistPublicUsername = trim((string) ($authUser?->userDetail?->user_name ?? ''));
      $artistPublicUrl = $artistPublicUsername !== ''
        ? route('public.artist', ['username' => $artistPublicUsername])
        : route('personal-page.index');
      $artistSearchTry = [
        ['label' => 'Day off', 'section' => 'Schedule › Availability', 'url' => route('availability.index').'#blocked-dates', 'icon' => 'arrow_forward', 'type' => 'action'],
        ['label' => 'Deposit', 'section' => 'Money › Deposits & rates', 'url' => route('settings.preferences'), 'icon' => 'arrow_forward', 'type' => 'action'],
        ['label' => 'Consent form', 'section' => 'Client Flow', 'url' => route('artist.forms.consent'), 'icon' => 'badge', 'type' => 'page'],
      ];
      $artistSearchItems = [
        // Pages / settings — keywords aligned with account-state.js
        ['label' => 'Home', 'section' => 'Home', 'url' => route('artist.dashboard'), 'keys' => 'dashboard overview start today', 'type' => 'page', 'icon' => 'space_dashboard'],
        ['label' => 'Requests', 'section' => 'Bookings', 'url' => route('artist.requests.index'), 'keys' => 'enquiries inquiries new request custom pending approve decline quote', 'type' => 'page', 'icon' => 'inbox'],
        ['label' => 'Bookings', 'section' => 'Bookings', 'url' => route('artist.bookings.index'), 'keys' => 'appointments sessions upcoming past confirmed cancel reschedule booking number', 'type' => 'page', 'icon' => 'calendar_month'],
        ['label' => 'Payment links', 'section' => 'Bookings', 'url' => route('artist.bookings.payment-links'), 'keys' => 'pay link send invoice charge balance take payment', 'type' => 'page', 'icon' => 'link', 'when' => 'account_active'],
        ['label' => 'Availability', 'section' => 'Schedule', 'url' => route('availability.index'), 'keys' => 'hours working days open times weekly schedule opening', 'type' => 'page', 'icon' => 'schedule'],
        ['label' => 'Blocked dates', 'section' => 'Schedule › Availability', 'url' => route('availability.index').'#blocked-dates', 'keys' => 'day off holiday vacation time off closed away leave sick block date', 'type' => 'setting', 'icon' => 'event_busy'],
        ['label' => 'Guest spots', 'section' => 'Schedule', 'url' => route('guest-spots.index'), 'keys' => 'guest spot travel visit another studio guesting add guest spot', 'type' => 'page', 'icon' => 'flight'],
        ['label' => 'Calendar sync', 'section' => 'Schedule', 'url' => route('schedule.calendar-sync'), 'keys' => 'google calendar apple ical outlook connect sync', 'type' => 'page', 'icon' => 'sync'],
        ['label' => 'Booking rules', 'section' => 'Schedule', 'url' => route('schedule.booking-rules'), 'keys' => 'rules notice minimum advance cancellation window lead time max per day buffer close books books closed', 'type' => 'page', 'icon' => 'rule'],
        ['label' => 'Inbox', 'section' => 'Inbox', 'url' => route('artist.chat.index'), 'keys' => 'messages emails chat replies client messages mail', 'type' => 'page', 'icon' => 'mail'],
        ['label' => 'Clients', 'section' => 'Clients', 'url' => route('artist.clients.index'), 'keys' => 'customers people list contacts history notes', 'type' => 'page', 'icon' => 'group'],
        ['label' => 'Waitlist', 'section' => 'Clients', 'url' => route('artist.clients.index', ['tab' => 'waitlist']), 'keys' => 'waitlist waiting list queue cancellations fill gaps', 'type' => 'page', 'icon' => 'hourglass_empty'],
        ['label' => 'Earnings', 'section' => 'Money', 'url' => route('artist.payments.index'), 'keys' => 'income revenue sales totals tax report how much earned money', 'type' => 'page', 'icon' => 'payments'],
        ['label' => 'Deposits & rates', 'section' => 'Money', 'url' => route('settings.preferences'), 'keys' => 'price prices pricing rates hourly day rate deposit percent fixed amount charge cost fee', 'type' => 'page', 'icon' => 'payments'],
        ['label' => 'Payouts', 'section' => 'Money', 'url' => route('settings.payment'), 'keys' => 'stripe bank account transfer paid out when do i get paid payout schedule iban', 'type' => 'page', 'icon' => 'account_balance'],
        ['label' => 'About', 'section' => 'My Page', 'url' => route('personal-page.index'), 'keys' => 'bio profile photo name handle instagram link location my public page', 'type' => 'page', 'icon' => 'folder_open'],
        ['label' => 'Designs', 'section' => 'My Page', 'url' => route('artist-designs.index'), 'keys' => 'flash available designs sheets prints shop upload design', 'type' => 'page', 'icon' => 'palette'],
        ['label' => 'Portfolio', 'section' => 'My Page', 'url' => route('portfolio.index'), 'keys' => 'gallery photos work images tattoos healed', 'type' => 'page', 'icon' => 'photo_library'],
        ['label' => 'FAQ', 'section' => 'My Page', 'url' => route('artist.faq.index'), 'keys' => 'questions answers common questions', 'type' => 'page', 'icon' => 'quiz'],
        ['label' => 'Policies', 'section' => 'My Page', 'url' => route('personal-page.policies'), 'keys' => 'refund cancellation policy rules terms touch up no show late', 'type' => 'page', 'icon' => 'policy'],
        ['label' => 'Appearance', 'section' => 'My Page', 'url' => route('personal-page.appearance'), 'keys' => 'appearance colours colors theme layout cover banner font design of my page look feel', 'type' => 'page', 'icon' => 'palette'],
        ['label' => 'Intake forms', 'section' => 'Client Flow', 'url' => route('artist.forms.index', ['tab' => 'booking']), 'keys' => 'questionnaire booking form questions what clients fill in request form fields', 'type' => 'page', 'icon' => 'edit_note'],
        ['label' => 'Consent form', 'section' => 'Client Flow', 'url' => route('artist.forms.consent'), 'keys' => 'waiver release agreement sign signature legal age id health form', 'type' => 'page', 'icon' => 'badge'],
        ['label' => 'Aftercare', 'section' => 'Client Flow', 'url' => route('artist.aftercare.index'), 'keys' => 'healing care instructions after tattoo email follow up', 'type' => 'page', 'icon' => 'healing'],
        ['label' => 'Profile', 'section' => 'Account', 'url' => route('profile.edit'), 'keys' => 'my details name email phone photo deactivate account delete account close account pause', 'type' => 'page', 'icon' => 'person'],
        ['label' => 'Deactivate account', 'section' => 'Account › Profile', 'url' => route('profile.edit').'#accDeactCard', 'keys' => 'turn off pause close stop bookings hide page leave stop taking bookings', 'type' => 'action', 'icon' => 'pause_circle', 'when' => 'account_active'],
        ['label' => 'Reactivate account', 'section' => 'Account › Profile', 'url' => route('profile.edit').'#accDeactCard', 'keys' => 'turn back on reopen account come back reactivate', 'type' => 'action', 'icon' => 'play_circle', 'when' => 'account_deactivated'],
        ['label' => 'Password', 'section' => 'Account', 'url' => route('profile.password'), 'keys' => 'change password login security sign in forgot two factor', 'type' => 'page', 'icon' => 'lock'],
        ['label' => 'Studio', 'section' => 'Account', 'url' => route('settings.studio'), 'keys' => 'my studio workstation rent revenue split invite studio change studio leave studio', 'type' => 'page', 'icon' => 'storefront'],
        ['label' => 'Regional', 'section' => 'Account', 'url' => route('settings.regional'), 'keys' => 'currency language time zone timezone country date format euro pound dollar vat', 'type' => 'page', 'icon' => 'public'],
        ['label' => 'Styles', 'section' => 'Account', 'url' => route('settings.styles'), 'keys' => 'tattoo styles social links', 'type' => 'page', 'icon' => 'brush'],
        ['label' => 'Referrals', 'section' => 'Referrals', 'url' => route('artist.refer-earn.index'), 'keys' => 'invite friends earn 20 refer artist reward', 'type' => 'page', 'icon' => 'redeem'],
        // Actions
        ['label' => 'New payment link', 'section' => 'Action', 'url' => route('artist.bookings.payment-links'), 'keys' => 'create send charge take payment', 'type' => 'action', 'icon' => 'bolt', 'when' => 'account_active'],
        ['label' => 'Add guest spot', 'section' => 'Action', 'url' => route('guest-spots.index'), 'keys' => 'new guest spot travel', 'type' => 'action', 'icon' => 'bolt'],
        ['label' => 'Close books', 'section' => 'Action', 'url' => route('schedule.booking-rules'), 'keys' => 'stop taking bookings books closed open books pause bookings rules', 'type' => 'action', 'icon' => 'bolt'],
        ['label' => 'Add a day off', 'section' => 'Action', 'url' => route('availability.index').'#blocked-dates', 'keys' => 'block a date holiday vacation day off', 'type' => 'action', 'icon' => 'bolt'],
        ['label' => 'Change my deposit', 'section' => 'Action', 'url' => route('settings.preferences'), 'keys' => 'deposit amount percent', 'type' => 'action', 'icon' => 'bolt'],
        ['label' => 'Edit consent form', 'section' => 'Action', 'url' => route('artist.forms.consent'), 'keys' => 'waiver change wording', 'type' => 'action', 'icon' => 'bolt'],
        ['label' => 'Open my page', 'section' => 'Action', 'url' => $artistPublicUrl, 'keys' => 'public page link copy link qr code share preview', 'type' => 'action', 'icon' => 'bolt'],
        ['label' => 'Add work', 'section' => 'Action', 'url' => route('portfolio.index'), 'keys' => 'upload photo add tattoo portfolio piece add work', 'type' => 'action', 'icon' => 'bolt'],
        // Help
        ['label' => 'How do I refund a client?', 'section' => 'Help', 'url' => 'https://help.inkjin.com', 'keys' => 'refund money back return', 'type' => 'help', 'icon' => 'help'],
        ['label' => 'When do I get paid?', 'section' => 'Help', 'url' => 'https://help.inkjin.com', 'keys' => 'payout paid stripe days', 'type' => 'help', 'icon' => 'help'],
        ['label' => 'How do I change my deposit?', 'section' => 'Help', 'url' => route('settings.preferences'), 'keys' => 'deposit', 'type' => 'help', 'icon' => 'help'],
        ['label' => 'How do I take a day off?', 'section' => 'Help', 'url' => route('availability.index').'#blocked-dates', 'keys' => 'day off holiday vacation', 'type' => 'help', 'icon' => 'help'],
        ['label' => 'Get Help', 'section' => '', 'url' => 'https://help.inkjin.com', 'keys' => 'support help center ask us contact', 'type' => 'page', 'icon' => 'help'],
      ];
    @endphp
    @include('layouts.partials.dashboard-nav-search', [
      'navSearchItems' => $artistSearchItems,
      'navSearchTry' => $artistSearchTry,
      'navSearchRecentKey' => 'bp-artist-nav-search-recent',
      'navSearchAccountDeactivated' => (bool) ($authUser && $authUser->isDeactivated()),
    ])
    <nav>
      <a href="{{ route('artist.dashboard') }}" class="{{ $activeNav === 'home' || request()->routeIs('artist.dashboard') ? 'on' : '' }}">
        <span class="ms">space_dashboard</span>Home
      </a>
      <a href="{{ route('artist.bookings.index') }}" class="{{ $activeNav === 'bookings' || request()->routeIs('artist.bookings.*') || request()->routeIs('artist.requests.*') || request()->routeIs('artist.custom-requests.*') || request()->routeIs('artist.guest-requests.*') ? 'on' : '' }}">
        <span class="ms">calendar_month</span>Bookings
        <span id="bookingsNavCount" class="cnt hidden" style="display:none" aria-hidden="true"></span>
      </a>
      <a href="{{ route('availability.index') }}" class="{{ $activeNav === 'schedule' || request()->routeIs('availability.*') || request()->routeIs('guest-spots.*') || request()->routeIs('schedule.*') ? 'on' : '' }}">
        <span class="ms">schedule</span>Schedule
      </a>
      <a href="{{ route('artist.chat.index') }}" class="{{ $activeNav === 'inbox' || request()->routeIs('artist.chat.*') ? 'on' : '' }}">
        <span class="ms">mail</span>Inbox
        <span id="inboxUnreadDot" class="cnt hidden" style="display:none" aria-hidden="true"></span>
      </a>
      <a href="{{ route('artist.clients.index') }}" class="{{ $activeNav === 'clients' || request()->routeIs('artist.clients.*') ? 'on' : '' }}">
        <span class="ms">group</span>Clients
        <span id="clientsNavDot" class="ndot hidden" style="display:none" aria-hidden="true"></span>
      </a>
      <a href="{{ route('artist.payments.index') }}" class="{{ $activeNav === 'money' || request()->routeIs('artist.payments.*') || request()->routeIs('settings.preferences') || request()->routeIs('settings.payment') || request()->routeIs('settings.payment.*') ? 'on' : '' }}">
        <span class="ms">payments</span>Money
      </a>
      <a href="{{ route('personal-page.index') }}" class="{{ $activeNav === 'my-page' || request()->routeIs('personal-page.*') || request()->routeIs('portfolio.*') || request()->routeIs('artist-designs.*') || request()->routeIs('artist.faq.*') ? 'on' : '' }}">
        <span class="ms">folder_open</span>My Page
      </a>
      <a href="{{ route('artist.forms.index', ['tab' => 'booking']) }}" class="{{ $activeNav === 'client-flow' || request()->routeIs('artist.forms.*') || request()->routeIs('artist.aftercare.*') ? 'on' : '' }}">
        <span class="ms">edit_note</span>Client Flow
      </a>
      <a href="{{ route('profile.edit') }}" class="{{ $activeNav === 'account' || request()->routeIs('profile.*') || (request()->routeIs('settings.*') && ! request()->routeIs('settings.preferences') && ! request()->routeIs('settings.preferences.*') && ! request()->routeIs('settings.payment') && ! request()->routeIs('settings.payment.*')) ? 'on' : '' }}">
        <span class="ms">settings</span>Account
      </a>

      <div class="sep"></div>

      <a href="{{ route('artist.refer-earn.index') }}" class="{{ $activeNav === 'referrals' || request()->routeIs('artist.refer-earn.*') ? 'on' : '' }}">
        <span class="ms">redeem</span>Referrals <span class="badge">Earn €20</span>
      </a>
      <a href="https://help.inkjin.com" target="_blank" rel="noopener" data-intercom-get-help>
        <span class="ms">help</span>Get Help
      </a>
      <a href="https://www.instagram.com/direct/t/17845585272021190/" target="_blank" rel="noopener" class="reqf" aria-label="Request feature (opens in a new tab)">
        <span class="ms">lightbulb</span>Request feature
        <span class="ms" aria-hidden="true" style="font-size:15px;margin-left:auto;opacity:.55">open_in_new</span>
      </a>
    </nav>

    <div class="foot">
      <nav>
        <form method="POST" action="{{ route('logout') }}">
          @csrf
          <button type="submit" class="logout-btn">
            <span class="ms">logout</span>Log Out
          </button>
        </form>
      </nav>
      <a href="{{ route('profile.edit') }}" class="user" title="Account">
        <div class="av{{ $avatarUrl ? ' has-img' : '' }}">
          @if ($avatarUrl)
            <img src="{{ $avatarUrl }}" alt="">
          @endif
          <span class="ini">{{ $artistInitials }}</span>
        </div>
        <div>
          <b>{{ $artistName }}</b>
          <span>{{ $artistEmail }}</span>
        </div>
      </a>
    </div>
  </aside>

  <main>
    <div class="wrap">
      @if ($authUser && $authUser->role === 'artist' && $authUser->isDeactivated())
        <div class="acct-deact-banner" id="acctDeactBanner" role="status">
          <div class="ico" aria-hidden="true"><span class="ms">pause_circle</span></div>
          <div class="txt">
            <b>Your account is deactivated</b>
            <span>Your page is hidden and clients can’t make new bookings. The bookings you already have are not changed.</span>
          </div>
          <button type="button" class="btn" id="acctDeactBannerReactivate">
            <span class="ms">play_circle</span>Reactivate account
          </button>
        </div>
      @endif
      @yield('content')
    </div>
  </main>

  <script src="{{ asset('js/heic-support.js') }}?v=2"></script>
  <script src="{{ asset('js/inkjin-toast.js') }}?v=1"></script>
  @stack('scripts')
  @yield('scripts')
  @include('layouts.partials.intercom-messenger')
  {{-- Badges load after paint (idle) — never computed in this Blade layout. --}}
  <script src="{{ asset('js/artist-nav-badges.js') }}?v=2" defer data-api-url="{{ route('artist.nav-badges') }}"></script>
  <script src="{{ asset('js/chat-unread-badge.js') }}?v=3" defer data-api-base="{{ url('/api/chat') }}"></script>
  @if ($authUser && $authUser->role === 'artist' && $authUser->isDeactivated())
  <script>
    (function () {
      var btn = document.getElementById('acctDeactBannerReactivate');
      if (!btn) return;
      btn.addEventListener('click', function () {
        if (btn.disabled) return;
        var original = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<span class="ms">hourglass_empty</span>Reactivating…';
        fetch(@json(route('profile.reactivate')), {
          method: 'POST',
          headers: {
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest',
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '',
            'Content-Type': 'application/json'
          },
          body: '{}'
        })
          .then(function (res) { return res.json().then(function (data) { return { ok: res.ok, data: data }; }); })
          .then(function (result) {
            if (!result.ok || !result.data || !result.data.success) {
              throw new Error((result.data && result.data.message) || 'Could not reactivate.');
            }
            window.location.reload();
          })
          .catch(function () {
            btn.disabled = false;
            btn.innerHTML = original;
          });
      });
    })();
  </script>
  @endif
</body>
</html>
