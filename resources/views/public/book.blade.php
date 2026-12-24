<!DOCTYPE html>
<html lang="en">
<head>
  @include('layouts.partials.google-analytics')
  <meta charset="utf-8">
  <meta content="width=device-width, initial-scale=1.0" name="viewport">
  <title>Book Your Tattoo | Inkjin</title>
  <meta name="description" content="Book and pay for your tattoo design — select a date, enter your details, and secure your appointment.">
  <link rel="icon" href="{{ asset('design/images/icons/favicon.png') }}">
  <script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@400;500;600;700&display=swap" rel="stylesheet">
  <link href="https://fonts.googleapis.com/css2?family=Material+Symbols+Outlined:wght,FILL@100..700,0..1&display=swap" rel="stylesheet">
  <link href="css/bookpay.css" rel="stylesheet">
  <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            "primary": "#310f7a",
            "primary-container": "#482d91",
            "on-primary": "#ffffff",
            "on-primary-container": "#b69fff",
            "surface": "#fdf7ff",
            "surface-container": "#f2ecf5",
            "surface-container-high": "#ece6ef",
            "surface-container-highest": "#e6e0ea",
            "surface-container-low": "#f8f1fb",
            "on-surface": "#1c1b21",
            "on-surface-variant": "#494552",
            "outline": "#7a7583",
            "outline-variant": "#cac4d3",
            "secondary": "#625881",
            "secondary-container": "#ddd0ff",
            "inverse-surface": "#322f36",
            "inverse-on-surface": "#f5eff8",
            "error": "#ba1a1a",
          },
          fontFamily: {
            "sans": ["Plus Jakarta Sans", "system-ui", "sans-serif"],
          },
        },
      },
    }
  </script>
  <style>
    body { font-family: 'Plus Jakarta Sans', sans-serif; }
    .material-symbols-outlined { font-variation-settings: 'FILL' 0, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
    .material-symbols-outlined.filled { font-variation-settings: 'FILL' 1, 'wght' 400, 'GRAD' 0, 'opsz' 24; }
    .book-meta-row {
      display: grid;
      grid-template-columns: minmax(5.5rem, 34%) minmax(0, 1fr);
      column-gap: 0.75rem;
      align-items: start;
    }
    .book-meta-row > .book-meta-label {
      color: inherit;
      padding-top: 0.1rem;
    }
    .book-meta-row > .book-meta-value {
      min-width: 0;
      text-align: right;
      overflow-wrap: anywhere;
      word-break: break-word;
      line-height: 1.35;
    }
    .tf-progress { position: fixed; top: 0; left: 0; height: 3px; background: #310f7a; transition: width 0.4s ease; z-index: 100; }
    .step-panel { display: none; }
    .step-panel.active { display: block; animation: fadeUp 0.35s ease-out; }
    .step-panel.active.reverse { animation: fadeDown 0.35s ease-out; }
    @keyframes fadeUp { from { opacity: 0; transform: translateY(24px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes fadeDown { from { opacity: 0; transform: translateY(-24px); } to { opacity: 1; transform: translateY(0); } }
    .question-div { display: none; min-height: 60vh; align-items: center; justify-content: center; padding: 2rem 0; }
    .question-div.active { display: flex; animation: tfSlideIn 0.4s ease-out; }
    .question-div.active.reverse { animation: tfSlideInReverse 0.4s ease-out; }
    /* Register steps: no tall centered gap under Back */
    #stepRegister .question-div { min-height: 0; align-items: flex-start; justify-content: flex-start; padding: 0.25rem 0 1.5rem; }
    @keyframes tfSlideIn { from { opacity: 0; transform: translateY(40px); } to { opacity: 1; transform: translateY(0); } }
    @keyframes tfSlideInReverse { from { opacity: 0; transform: translateY(-40px); } to { opacity: 1; transform: translateY(0); } }
    .cal-card { background: white; border-radius: 1rem; border: 1px solid #e6e0ea; overflow: hidden; box-shadow: 0 4px 24px rgba(49,15,122,0.06); }
    .cal-day { width: 40px; height: 40px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.875rem; cursor: pointer; transition: all 0.15s; }
    .cal-day.available:hover { background: #ece6ef; }
    .cal-day.available { color: #1c1b21; font-weight: 600; }
    .cal-day.unavailable { color: #cac4d3; cursor: default; pointer-events: none; }
    .cal-day.unavailable-future {
      color: #ba1a1a;
      background: #fff1f1;
      text-decoration: line-through;
      text-decoration-thickness: 2px;
      text-decoration-color: #ba1a1a;
      cursor: default;
      pointer-events: none;
      font-weight: 600;
    }
    .cal-day.blocked-by-artist {
      color: #5c4033;
      background: #f4ebe4;
      cursor: default;
      pointer-events: none;
      font-weight: 600;
      font-size: 0.72rem;
    }
    .cal-day.fully-booked-day {
      color: #ba1a1a;
      background: #fff1f1;
      text-decoration: line-through;
      text-decoration-thickness: 2px;
      text-decoration-color: #ba1a1a;
      cursor: default;
      pointer-events: none;
      font-weight: 600;
      font-size: 0.72rem;
    }
    .cal-day.selected { background: #310f7a; color: white; font-weight: 700; }
    .cal-day.today { border: 2px solid #310f7a; }
    .cal-day.empty { pointer-events: none; }
    .time-slot-card { padding: 0.75rem 1.25rem; border-radius: 0.75rem; border: 1.5px solid #cac4d3; font-size: 0.9rem; font-weight: 600; cursor: pointer; transition: all 0.15s; text-align: center; color: #310f7a; background: white; }
    .time-slot-card:hover { border-color: #310f7a; background: #f8f1fb; }
    .time-slot-card.selected { background: #310f7a; color: white; border-color: #310f7a; }
    .time-slot-card.booked { background: #f2ecf5; color: #cac4d3; cursor: default; border-color: transparent; pointer-events: none; }
    .time-slot-wrap { display: flex; flex-direction: row; flex-wrap: nowrap; gap: 0.5rem; align-items: stretch; width: 100%; }
    .time-slot-wrap > .time-slot-card { flex: 1 1 auto; min-width: 0; width: auto !important; }
    .time-slot-confirm { display: none; flex: 0 0 auto; padding: 0.75rem 1rem; border-radius: 0.75rem; background: #310f7a; color: white; font-weight: 700; font-size: 0.85rem; cursor: pointer; transition: all 0.15s; white-space: nowrap; border: 0; align-items: center; gap: 0.35rem; }
    .time-slot-wrap.selected .time-slot-confirm { display: inline-flex; animation: tfSlideIn 0.2s ease-out; }
    .single-choice-radio-button { padding: 0.75rem 1.5rem; border-radius: 9999px; border: 2px solid #cac4d3; font-size: 0.95rem; font-weight: 600; color: #494552; cursor: pointer; transition: all 0.15s; background: white; }
    .single-choice-radio-button:hover { border-color: #310f7a; color: #310f7a; }
    .single-choice-radio-button.selected { background: #310f7a; color: white; border-color: #310f7a; }
    .single-choice-radio-button.option-other { background: #f2ecf5; border-color: #b69fff; color: #310f7a; }
    .single-choice-radio-button.option-other:hover { background: #e8ddff; border-color: #664db1; color: #21005e; }
    .single-choice-radio-button.option-other.selected { background: #310f7a; border-color: #310f7a; color: #ffffff; }
    /* Studio picker (multi-studio) — matches custom request */
    .stpick{display:grid;gap:10px}
    .stc.single-choice-radio-button{display:flex;align-items:center;gap:12px;text-align:left;border:1.5px solid #cac4d3;background:#fff;border-radius:14px;padding:14px 16px;width:100%;box-shadow:none;font-weight:inherit;color:inherit}
    .stc.single-choice-radio-button:hover{border-color:#310f7a;background:#FBF5FF;color:inherit}
    .stc.single-choice-radio-button.selected{border-color:#310f7a;background:#FBF5FF;color:inherit;box-shadow:none}
    .stc .stc-ico{color:#310f7a;font-size:20px;flex:none}
    .stc .stc-txt{flex:1;min-width:0}.stc .stc-txt b{display:block;font-size:15px;color:#1c1b21}.stc .stc-txt small{display:block;font-size:12.5px;color:#494552;margin-top:2px}
    .stc .stc-ck{margin-left:auto;color:#310f7a;visibility:hidden;font-variation-settings:'FILL' 1;font-size:20px}
    .stc.single-choice-radio-button.selected .stc-ck{visibility:visible}
    .style-other-modal { position: fixed; inset: 0; z-index: 200; display: flex; align-items: center; justify-content: center; padding: 1rem; }
    .style-other-modal.hidden { display: none !important; }
    .style-other-modal-backdrop { position: absolute; inset: 0; background: rgba(28, 27, 33, 0.55); backdrop-filter: blur(2px); }
    .style-other-modal-panel { position: relative; z-index: 1; width: 100%; max-width: min(42rem, calc(100vw - 2rem)); background: #ffffff; border-radius: 1.25rem; border: 1px solid #ece6ef; box-shadow: 0 24px 48px rgba(49, 15, 122, 0.18); padding: 1.25rem 1.25rem 1rem; max-height: min(90vh, 40rem); display: flex; flex-direction: column; }
    .style-other-modal-header { display: flex; align-items: center; justify-content: space-between; gap: 1rem; margin-bottom: 1rem; }
    .style-other-modal-title { font-size: 1.125rem; font-weight: 700; color: #1c1b21; }
    .style-other-modal-close { display: inline-flex; align-items: center; justify-content: center; width: 2.25rem; height: 2.25rem; border-radius: 9999px; border: none; background: #f2ecf5; color: #494552; cursor: pointer; transition: background 0.15s, color 0.15s; }
    .style-other-modal-close:hover { background: #e8ddff; color: #310f7a; }
    .style-other-results { margin-top: 0; overflow-y: auto; border: 1px solid #ece6ef; border-radius: 1rem; background: white; padding: 0.75rem; display: flex; flex-wrap: wrap; gap: 0.5rem; align-content: flex-start; flex: 1 1 auto; min-height: 0; max-height: calc(90vh - 7rem); }
    .style-other-results .style-other-empty { width: 100%; }
    .style-other-result-item { display: inline-flex; align-items: center; justify-content: center; width: auto; max-width: 100%; text-align: center; padding: 0.65rem 1rem; font-size: 0.875rem; font-weight: 600; color: #494552; background: white; border: 2px solid #cac4d3; border-radius: 9999px; cursor: pointer; transition: background 0.15s, color 0.15s, border-color 0.15s; line-height: 1.25; white-space: normal; word-break: break-word; }
    .style-other-result-item:hover { background: #f8f1fb; color: #310f7a; border-color: #310f7a; }
    .style-other-result-item.selected { background: #310f7a; color: #ffffff; border-color: #310f7a; }
    .pref-block { background: white; border: 1px solid #e6e0ea; border-radius: 1rem; padding: 1.25rem; }
    .day-pill { padding: 0.5rem 1rem; border-radius: 9999px; border: 1.5px solid #cac4d3; font-size: 0.8rem; font-weight: 600; cursor: pointer; transition: all 0.15s; background: white; }
    .day-pill:hover { border-color: #310f7a; color: #310f7a; }
    .day-pill.selected { background: #310f7a; color: white; border-color: #310f7a; }
    .time-pref-pill { padding: 0.5rem 1rem; border-radius: 9999px; border: 1.5px solid #cac4d3; font-size: 0.8rem; font-weight: 600; cursor: pointer; transition: all 0.15s; background: white; }
    .time-pref-pill:hover { border-color: #310f7a; color: #310f7a; }
    .time-pref-pill.selected { background: #310f7a; color: white; border-color: #310f7a; }
    .social-btn { display: flex; align-items: center; justify-content: center; gap: 0.75rem; padding: 0.875rem 1.5rem; border-radius: 0.75rem; font-weight: 600; font-size: 0.95rem; border: 2px solid #e6e0ea; cursor: pointer; transition: all 0.15s; background: white; width: 100%; }
    .social-btn:hover { border-color: #cac4d3; background: #f8f1fb; }
    .auth-toggle { color: #310f7a; cursor: pointer; font-weight: 600; text-decoration: underline; }
    .mode-toggle { display: inline-flex; background: #f2ecf5; border-radius: 9999px; padding: 3px; gap: 2px; }
    .mode-toggle-btn { padding: 6px 16px; border-radius: 9999px; font-size: 0.75rem; font-weight: 600; cursor: pointer; transition: all 0.15s; color: #494552; }
    .mode-toggle-btn.active { background: #310f7a; color: white; }
    @keyframes checkDraw { from { stroke-dashoffset: 48; } to { stroke-dashoffset: 0; } }
    @keyframes circleDraw { from { stroke-dashoffset: 200; } to { stroke-dashoffset: 0; } }
    @keyframes scaleBounce { 0% { transform: scale(0.5); opacity: 0; } 60% { transform: scale(1.15); } 100% { transform: scale(1); opacity: 1; } }
    .check-circle { animation: circleDraw 0.6s ease-out forwards, scaleBounce 0.5s ease-out; stroke-dasharray: 200; }
    .check-mark { animation: checkDraw 0.4s ease-out 0.4s forwards; stroke-dasharray: 48; stroke-dashoffset: 48; }
    @keyframes spin { to { transform: rotate(360deg); } }
    .spinner { width: 32px; height: 32px; border: 3px solid #ece6ef; border-top-color: #310f7a; border-radius: 50%; animation: spin 0.8s linear infinite; }
    @keyframes shake { 0%,100%{transform:translateX(0)} 20%,60%{transform:translateX(-6px)} 40%,80%{transform:translateX(6px)} }
    @keyframes slideInRight { from { opacity: 0; transform: translateX(20px); } to { opacity: 1; transform: translateX(0); } }
    .slide-in-right { animation: slideInRight 0.3s ease-out; }
    .progress-step .step-dot { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 0.8rem; font-weight: 700; border: 2px solid #cac4d3; color: #cac4d3; transition: all 0.3s; }
    .progress-step.active .step-dot, .progress-step.completed .step-dot { border-color: #310f7a; background: #310f7a; color: white; }
    .progress-step .step-label { font-size: 0.7rem; color: #7a7583; margin-top: 4px; transition: color 0.3s; white-space: nowrap; }
    .progress-step.active .step-label { color: #310f7a; font-weight: 600; }
    .progress-step.completed .step-label { color: #310f7a; }
    .progress-line { height: 2px; background: #cac4d3; flex: 1; margin: 0 4px; margin-top: -12px; transition: background 0.3s; min-width: 12px; }
    .progress-line.completed { background: #310f7a; }
    .info-tooltip { position: relative; display: inline-flex; cursor: help; }
    .info-tooltip .tooltip-text { visibility: hidden; opacity: 0; position: absolute; bottom: calc(100% + 8px); left: 50%; transform: translateX(-50%); background: #322f36; color: white; padding: 8px 12px; border-radius: 8px; font-size: 0.75rem; width: 260px; text-align: left; transition: opacity 0.2s; z-index: 10; line-height: 1.4; }
    .info-tooltip:hover .tooltip-text { visibility: visible; opacity: 1; }
    .card-type-icon { width: 32px; height: 20px; border-radius: 3px; background: #f2ecf5; display: inline-flex; align-items: center; justify-content: center; font-size: 0.6rem; font-weight: 700; color: #494552; }
    .card-type-icon.active { background: #310f7a; color: white; }
    .consult-type-card { padding: 1.25rem; border-radius: 1rem; border: 2px solid #cac4d3; cursor: pointer; transition: all 0.2s; background: white; text-align: left; }
    .consult-type-card:hover { border-color: #310f7a; background: #f8f1fb; }
    .consult-type-card.selected { border-color: #310f7a; background: #f8f1fb; box-shadow: 0 0 0 1px #310f7a; }
    .consult-type-card .ct-icon { width: 44px; height: 44px; border-radius: 12px; background: #f2ecf5; display: flex; align-items: center; justify-content: center; transition: all 0.2s; }
    .consult-type-card.selected .ct-icon { background: #310f7a; }
    .consult-type-card .ct-icon .material-symbols-outlined { color: #310f7a; font-size: 22px; }
    .consult-type-card.selected .ct-icon .material-symbols-outlined { color: white; }
    .confirm-chip { display: inline-flex; align-items: center; gap: 0.5rem; padding: 0.5rem 1rem; border-radius: 9999px; font-size: 0.85rem; font-weight: 600; background: #310f7a; color: white; }
    .section-disabled { opacity: 0.4; pointer-events: none; filter: grayscale(0.3); }
    /* Match client-book .chip0 / .back on questions */
    .question-kicker,.chip0{
      display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;
      border:1px solid #E6D6F1;background:var(--pl,#F5ECFB);
      color:var(--p,#3E007C);font-size:11.5px;font-weight:700;margin:0 0 10px;letter-spacing:0;
      box-shadow:none;
    }
    .question-kicker .dot,.chip0:before{content:'';width:5px;height:5px;border-radius:999px;background:var(--p,#3E007C);display:inline-block;flex:none}
    .q-back{font-size:12.5px;display:inline-flex;align-items:center;gap:4px;color:var(--ink,#1D1A21);text-decoration:none;margin-bottom:12px;background:none;border:0;padding:0;cursor:pointer;font-family:inherit}
    .q-back .ms,.q-back .material-symbols-outlined{font-size:16px}
    .select2-container--default .select2-selection--single {
      height: 58px;
      border: 1px solid rgba(122, 117, 131, 0.35);
      border-radius: 1rem;
      background: #ffffff;
      display: flex;
      align-items: center;
      box-shadow: 0 1px 4px rgba(49, 15, 122, 0.04);
      transition: border-color 0.15s ease, box-shadow 0.15s ease;
    }
    .select2-container--default.select2-container--focus .select2-selection--single {
      border-color: rgba(49, 15, 122, 0.55);
      box-shadow: 0 0 0 3px rgba(49, 15, 122, 0.14);
    }
    .select2-container--default .select2-selection--single .select2-selection__rendered {
      color: #1c1b21;
      line-height: 58px;
      font-size: 1rem;
      padding-left: 1rem;
      padding-right: 2.2rem;
    }
    .select2-container--default .select2-selection--single .select2-selection__arrow {
      height: 56px;
      right: 10px;
    }
    .select2-dropdown {
      border: 1px solid #ddd0ff;
      border-radius: 0.9rem;
      box-shadow: 0 12px 28px rgba(49, 15, 122, 0.12);
      overflow: hidden;
    }
    .select2-container--default .select2-results__option {
      padding: 0.7rem 0.9rem;
      font-size: 0.95rem;
    }
    .select2-container--default .select2-results__option--highlighted.select2-results__option--selectable {
      background: #310f7a;
      color: #fff;
    }
    .q-toggle-row {
      display: flex;
      align-items: flex-start;
      gap: 0.85rem;
      padding: 1rem;
      border: 1px solid rgba(122, 117, 131, 0.32);
      border-radius: 0.9rem;
      background: #ffffff;
    }
    .q-toggle-control {
      position: relative;
      display: inline-flex;
      width: 54px;
      min-width: 54px;
      height: 31px;
      margin-top: 1px;
      flex-shrink: 0;
    }
    .q-toggle-label {
      font-size: 0.95rem;
      color: #1c1b21;
      line-height: 1.45;
      font-weight: 500;
      flex: 1;
      min-width: 0;
    }
    .q-toggle-input {
      position: absolute;
      opacity: 0;
      width: 0;
      height: 0;
      pointer-events: none;
    }
    .q-toggle-ui {
      position: relative;
      display: inline-block;
      width: 54px;
      height: 31px;
      border-radius: 9999px;
      background: #a8c7ff;
      transition: all 0.2s ease;
      flex-shrink: 0;
      box-shadow: inset 0 0 0 1px rgba(0, 0, 0, 0.05);
      cursor: pointer;
    }
    .q-toggle-ui::after {
      content: "";
      position: absolute;
      top: 3px;
      left: 3px;
      width: 25px;
      height: 25px;
      border-radius: 50%;
      background: #ffffff;
      box-shadow: 0 2px 7px rgba(0, 0, 0, 0.2);
      transition: transform 0.2s ease;
    }
    .q-toggle-input:checked + .q-toggle-ui {
      background: linear-gradient(90deg, #1e6bff 0%, #3f86ff 100%);
    }
    .q-toggle-input:checked + .q-toggle-ui::after {
      transform: translateX(23px);
    }
    .q-toggle-input:focus-visible + .q-toggle-ui {
      box-shadow: 0 0 0 3px rgba(30, 107, 255, 0.22);
    }

    /* Design chrome — match client-book .dc / dcard() */
    :root{--p:#3E007C;--p2:#5A238E;--pl:#F5ECFB;--ink:#1D1A21;--muted:#6E6475;--line:#EFE3F2;--bg:#FFF6FF}
    .bk-top{display:block;width:100%;background:#fff;border-bottom:1px solid var(--line);position:sticky;top:0;z-index:50}
    .bk-top .in{max-width:640px;margin:0 auto;padding:12px 16px;display:flex;align-items:center;justify-content:space-between;gap:12px;box-sizing:border-box}
    .bk-top .logo{display:flex;align-items:center;gap:6px;font-weight:800;font-size:17px;color:var(--p);letter-spacing:-.3px;font-family:'Space Grotesk',system-ui,sans-serif;text-decoration:none}
    .bk-top .logo i{width:22px;height:22px;border-radius:50%;background:var(--p);color:#fff;font-style:normal;font-size:11px;display:flex;align-items:center;justify-content:center;font-family:'Plus Jakarta Sans',system-ui,sans-serif;font-weight:700}
    .bk-top .back{font-size:12.5px;display:inline-flex;align-items:center;gap:4px;color:var(--ink);text-decoration:none;white-space:nowrap}
    .bk-top .back .ms{font-size:16px}
    .bk-prog{height:2px;background:var(--p);width:0;max-width:100%;transition:width .3s}
    .dc{background:#fff;border:1px solid var(--line);border-radius:14px;padding:14px;display:flex;gap:14px;align-items:center;margin-bottom:18px}
    .dc .im{width:72px;height:72px;border-radius:6px;background:#F3F0F5 center/contain no-repeat;flex:none}
    .dc h2{font-size:15px;margin:0 0 3px;font-weight:700;color:var(--ink);letter-spacing:-.2px}
    .dc .m{display:flex;flex-wrap:wrap;gap:4px 12px;font-size:12px;color:var(--muted)}
    .dc .m span{display:inline-flex;align-items:center;gap:3px}.dc .m .ms{font-size:14px}
    .dc .w{font-size:12px;margin-top:5px;line-height:1.6;color:var(--ink)}
    .dc .w i{width:18px;height:18px;border-radius:50%;background:var(--p);color:#fff;font-style:normal;font-size:8.5px;font-weight:700;margin-right:5px;vertical-align:middle;display:inline-flex;align-items:center;justify-content:center}
    #bookingMainContent{max-width:60rem}
    .loc{background:var(--pl,#F5ECFB);border-radius:12px;padding:12px 14px;display:flex;gap:10px;margin:14px 0 16px;font-size:12px;align-items:flex-start}
    .loc .ms{color:var(--p,#3E007C);font-size:17px;margin-top:1px;flex:none}
    .loc b{display:block;font-size:12.5px;color:var(--ink,#1D1A21);font-weight:700}
    .loc .loc-addr{display:block;color:#3F3A45;line-height:1.45}
    .loc a{color:var(--p,#3E007C);font-weight:600;text-decoration:none;display:block;margin-top:3px}
    .loc a:hover{text-decoration:underline}
    .err-t{color:var(--bad,#C0262D);font-size:12.5px;margin-top:8px;display:flex;gap:5px;align-items:center}
    .err-t .ms,.err-t .material-symbols-outlined{font-size:15px;line-height:1}
    .js-question-input.err,.js-select2-question.err,.in.err{border-color:var(--bad,#C0262D)!important}
  </style>
</head>
<body class="bg-surface text-on-surface min-h-screen" style="background:var(--bg)">
  <!-- HEADER — match client-book .top -->
  <header class="bk-top">
    <div class="in">
      <a class="logo" href="{{ route('public.artist', ['username' => $userDetail->user_name]) }}"><i>ij</i>inkjin</a>
      <a class="back" href="{{ route('public.artist', ['username' => $userDetail->user_name]) }}"><span class="material-symbols-outlined ms">arrow_back</span>Back to {{ $userDetail->publicDisplayName() }}</a>
      </div>
    <div class="bk-prog" id="topProgressBar"></div>
  </header>

  <!-- BOOKINGS CLOSED OVERLAY (hidden by default) -->
  <div id="bookingsClosedOverlay" class="hidden">
    <div class="min-h-screen flex items-center justify-center p-6">
      <div class="text-center max-w-md">
        <span class="material-symbols-outlined text-6xl text-on-surface-variant mb-4">event_busy</span>
        <h2 class="text-2xl font-bold text-on-surface mb-2">Bookings Are Closed</h2>
        <p class="text-on-surface-variant mb-6">This artist is currently not accepting new bookings. Check back soon or browse their portfolio.</p>
        <a href="artist-page.html" class="inline-flex items-center gap-2 px-6 py-3 bg-primary text-on-primary rounded-full font-semibold text-sm hover:bg-primary-container transition-colors">
          <span class="material-symbols-outlined text-lg">arrow_back</span> Back to Artist Page
        </a>
      </div>
    </div>
  </div>

  <main class="mx-auto px-4 py-6" id="bookingMainContent" style="width:100%;box-sizing:border-box">

    @php
      $guestSpot = $guestSpot ?? null;
      $guestSpotId = $guestSpotId ?? ($guestSpot?->id);
      $activeStudioLink = $userDetail->activeUserStudio();
      if ($guestSpot) {
          $studioNamePlain = $guestSpot->studioDisplayName() ?: 'Guest studio';
      $studioCityCountry = trim(implode(', ', array_filter([
              trim((string) ($guestSpot->city ?? '')),
              trim((string) ($guestSpot->country ?? '')),
      ])));
          $studioNameDisplay = $studioNamePlain;
      if ($studioCityCountry !== '') {
          $studioNameDisplay .= ' (' . $studioCityCountry . ')';
      }
          $studioAddressLine = $guestSpot->listLocationLabel() ?: '';
          $studioMapsLink = trim((string) ($guestSpot->google_maps_link ?? ''));
      } else {
          $studioCityCountry = trim(implode(', ', array_filter([
              $activeStudioLink?->city ?? ($userDetail->city ?? ''),
              $activeStudioLink?->country ?? ($userDetail->country ?? ''),
          ])));
          $studioNamePlain = trim((string) ($userDetail->resolvedStudioName() ?: ($userDetail->studio_name ?? ''))) ?: 'Studio';
          $studioNameDisplay = $studioNamePlain;
          if ($studioCityCountry !== '') {
              $studioNameDisplay .= ' (' . $studioCityCountry . ')';
          }
          $studioAddressLine = $userDetail->publicStudioAddressLine();
          $studioMapsLink = $userDetail->publicStudioMapsLink();
      }
    @endphp

    <!-- STEP DOTS -->
    <div class="flex items-start justify-center mb-10" id="progressDots">
      <div class="progress-step active text-center" data-step="1"><div class="step-dot mx-auto">1</div><div class="step-label">Questions</div></div>
      <div class="progress-line mt-4" data-line="1"></div>
      <div class="progress-step text-center" data-step="2"><div class="step-dot mx-auto">2</div><div class="step-label" id="step2Label">Schedule</div></div>
      <div class="progress-line mt-4" data-line="2"></div>
      <div class="progress-step text-center" data-step="3"><div class="step-dot mx-auto">3</div><div class="step-label">Register</div></div>
      <div class="progress-line mt-4" data-line="3"></div>
      <div class="progress-step text-center" data-step="4"><div class="step-dot mx-auto">4</div><div class="step-label" id="step4Label">Payment</div></div>
      <div class="progress-line mt-4" data-line="4"></div>
      <div class="progress-step text-center" data-step="5"><div class="step-dot mx-auto">5</div><div class="step-label" id="step5Label">Confirmed</div></div>
    </div>

    {{-- Design card — match client-book dcard() for flash --}}
    <div class="dc">
      <div class="im" style="background-image:url('{{ asset($tattoo->display_image) }}');background-size:{{ $tattoo->display_image_fit }};background-position:center;background-repeat:no-repeat;background-color:#fff" role="img" aria-label="{{ $tattoo->title }}"></div>
      <div>
        <h2 class="cc-designTitle">{{ $tattoo->title }}</h2>
        <div class="m">
          <span><span class="material-symbols-outlined ms">brush</span><span class="cc-designStyle">{{ ucwords(str_replace('-', ' ', $tattoo->primary_style)) }}</span></span>
          <span class="cc-designPrice">{{ \App\Support\MoneyCurrency::format((float) $tattoo->min_price, $currencyCode ?? $userDetail->currency, true) }} – {{ \App\Support\MoneyCurrency::format((float) $tattoo->max_price, $currencyCode ?? $userDetail->currency, true) }}</span>
          <span><span class="material-symbols-outlined ms">schedule</span><span class="cc-designTime">{{ $tattoo->sessionDurationLabel() }}</span></span>
        </div>
        <div class="w"><i class="cc-artistAvatar">{{ $userDetail->publicDisplayInitials() }}</i>with <b class="cc-artistName">{{ $userDetail->publicDisplayName() }}</b> at <b class="cc-studioName">{{ $studioNameDisplay }}</b></div>
          </div>
        </div>

    <!-- ================================== -->
    <!-- STEP 1: QUESTIONS (Typeform-style) -->
    <!-- ================================== -->
    <div class="step-panel active" id="stepQuestions">
      <div id="questionsMount"></div>
      <div id="styleOtherModal" class="style-other-modal hidden" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="styleOtherModalTitle">
        <div class="style-other-modal-backdrop js-style-other-close" aria-hidden="true"></div>
        <div class="style-other-modal-panel">
          <div class="style-other-modal-header">
            <h3 id="styleOtherModalTitle" class="style-other-modal-title">Choose a style</h3>
            <button type="button" class="style-other-modal-close js-style-other-close" aria-label="Close">
              <span class="material-symbols-outlined text-[20px]">close</span>
            </button>
          </div>
          <div class="js-style-other-results style-other-results"></div>
        </div>
      </div>
    </div>

    <!-- ====================================== -->
    <!-- STEP 2A: CALENDAR (no consultation)   -->
    <!-- ====================================== -->
    <div class="step-panel" id="step2Calendar">
      <button class="js-back-to-questions flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors" onclick="goToStep(1, true)"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back to Questions</button>
      <div class="cal-card">
        <div class="flex flex-col md:flex-row">
          <div class="flex-1 p-6 border-b md:border-b-0 md:border-r border-outline-variant/20">
            <div class="flex items-center justify-between mb-5">
              <button id="calPrev" class="p-1.5 rounded-lg hover:bg-surface-container transition-colors"><span class="material-symbols-outlined text-on-surface-variant">chevron_left</span></button>
              <span class="font-bold text-base" id="calMonth"></span>
              <button id="calNext" class="p-1.5 rounded-lg hover:bg-surface-container transition-colors"><span class="material-symbols-outlined text-on-surface-variant">chevron_right</span></button>
            </div>
            <div class="grid grid-cols-7 gap-1 text-center mb-2"><div class="text-xs font-semibold text-on-surface-variant py-1">Mon</div><div class="text-xs font-semibold text-on-surface-variant py-1">Tue</div><div class="text-xs font-semibold text-on-surface-variant py-1">Wed</div><div class="text-xs font-semibold text-on-surface-variant py-1">Thu</div><div class="text-xs font-semibold text-on-surface-variant py-1">Fri</div><div class="text-xs font-semibold text-on-surface-variant py-1">Sat</div><div class="text-xs font-semibold text-on-surface-variant py-1">Sun</div></div>
            <div class="grid grid-cols-7 gap-1 justify-items-center" id="calGrid"></div>
          </div>
          <div class="md:w-[340px] p-6" id="timeSlotsPanel">
            <div id="timeSlotsEmpty" class="flex flex-col items-center justify-center h-full min-h-[200px] text-center"><span class="material-symbols-outlined text-outline-variant text-4xl mb-2">calendar_today</span><p class="text-sm text-on-surface-variant">Select a date to see<br>available times</p></div>
            <div id="timeSlotsContent" class="hidden slide-in-right">
              <h3 class="font-bold text-base mb-1" id="selectedDateLabel">—</h3>
              <p class="text-xs text-on-surface-variant mb-4">Choose a time slot</p>
              <div class="space-y-2 max-h-[320px] overflow-y-auto pr-1" id="timeSlots"></div>
              <p class="text-xs text-on-surface-variant mt-4 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">public</span> {{$userDetail->timezone}}</p>
            </div>
          </div>
        </div>
      </div>
      <div class="loc">
        <span class="material-symbols-outlined ms">location_on</span>
        <div>
          <b class="cc-studioName">{{ $studioNamePlain }}</b>
          <span class="loc-addr cc-studioAddress">{{ $studioAddressLine }}</span>
          <a class="bk-studioDirections" href="{{ $studioMapsLink !== '' ? $studioMapsLink : '#' }}" target="_blank" rel="noopener noreferrer" @if($studioMapsLink === '') style="display:none" @endif>Get directions →</a>
        </div>
      </div>
      <div id="confirmBar" class="hidden mt-6 bg-white rounded-2xl border border-primary/20 p-4 flex flex-col sm:flex-row items-center justify-between gap-3 shadow-sm">
        <div class="flex items-center gap-3"><span class="material-symbols-outlined text-primary">event_available</span><span class="text-sm font-semibold" id="confirmBarText">—</span></div>
        <button id="btnContinue" onclick="goToStep(3)" class="px-6 py-2.5 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors shadow-md shadow-primary/20 flex items-center gap-2">Continue <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button>
      </div>
    </div>

    <!-- =========================================== -->
    <!-- STEP 2B: CALENDAR + CONSULTATION            -->
    <!-- =========================================== -->
    <div class="step-panel" id="step2CalendarConsult">
      <button class="js-back-to-questions flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors" onclick="goToStep(1, true)"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back to Questions</button>
      <!-- Consultation banner -->
      <div class="bg-gradient-to-r from-primary/5 to-secondary-container/30 rounded-2xl border border-primary/10 p-5 mb-6">
        <div class="flex items-start gap-3">
          <span class="material-symbols-outlined text-primary text-2xl mt-0.5">video_camera_front</span>
          <div>
            <h3 class="text-base font-bold text-on-surface mb-1"><span class="cc-artistName">Julian Ink</span> includes a free consultation before your tattoo session</h3>
            <p class="text-sm text-on-surface-variant">You'll have a 15-minute call to discuss your design, placement, and any questions.</p>
          </div>
        </div>
      </div>
      <!-- Consultation type selector -->
      <div class="mb-6" id="ccTypeSection">
        <h3 class="text-lg font-bold text-on-surface mb-1">How would you like to have your consultation?</h3>
        <p class="text-sm text-on-surface-variant mb-4">Choose the format that works best for you.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" id="ccConsultTypeCards">
          <div class="consult-type-card" data-type="video" onclick="selectConsultType(this,'video')">
            <div class="ct-icon mb-3"><span class="material-symbols-outlined">videocam</span></div>
            <h4 class="font-bold text-sm text-on-surface mb-0.5">📹 Video Call</h4>
            <p class="text-xs text-on-surface-variant">15-minute call on Inkjin</p>
            <p class="text-xs text-on-surface-variant mt-1">Convenient — join from anywhere</p>
          </div>
          <div class="consult-type-card" data-type="phone" onclick="selectConsultType(this,'phone')">
            <div class="ct-icon mb-3"><span class="material-symbols-outlined">call</span></div>
            <h4 class="font-bold text-sm text-on-surface mb-0.5">Phone Call</h4>
            <p class="text-xs text-on-surface-variant">15-minute phone consultation</p>
            <p class="text-xs text-on-surface-variant mt-1">Quick and easy</p>
          </div>
          <div class="consult-type-card" data-type="studio" onclick="selectConsultType(this,'studio')">
            <div class="ct-icon mb-3"><span class="material-symbols-outlined">storefront</span></div>
            <h4 class="font-bold text-sm text-on-surface mb-0.5">In-Studio Visit</h4>
            <p class="text-xs text-on-surface-variant">Visit <span class="cc-studioName">{{ $studioNameDisplay }}</span> in person</p>
            <p class="text-xs text-on-surface-variant mt-1">Meet your artist and see the space</p>
            @if ($studioAddressLine !== '')
            <p class="text-xs text-primary font-medium mt-1 cc-studioAddress">{{ $studioAddressLine }}</p>
            @endif
          </div>
        </div>
        <p id="ccConsultTypeError" class="hidden text-sm text-error mt-3">Please select a consultation type before continuing.</p>
      </div>
      <!-- Section 1: Schedule Consultation (hidden until type selected) -->
      <div id="ccConsultSection" class="mb-6 hidden">
        <div class="flex items-center gap-2 mb-1"><span class="text-lg" id="ccConsultEmoji">📹</span><h3 class="text-lg font-bold text-on-surface" id="ccConsultTitle">Schedule Your Consultation</h3></div>
        <p class="text-sm text-on-surface-variant mb-4" id="ccConsultSubtitle">15-minute video call on Inkjin</p>
        <div class="cal-card mb-4">
          <div class="flex flex-col md:flex-row">
            <div class="flex-1 p-6 border-b md:border-b-0 md:border-r border-outline-variant/20">
              <div class="flex items-center justify-between mb-5">
                <button class="p-1.5 rounded-lg hover:bg-surface-container transition-colors" onclick="ccCalNav(-1)"><span class="material-symbols-outlined text-on-surface-variant">chevron_left</span></button>
                <span class="font-bold text-base" id="ccCalMonth"></span>
                <button class="p-1.5 rounded-lg hover:bg-surface-container transition-colors" onclick="ccCalNav(1)"><span class="material-symbols-outlined text-on-surface-variant">chevron_right</span></button>
              </div>
              <div class="grid grid-cols-7 gap-1 text-center mb-2"><div class="text-xs font-semibold text-on-surface-variant py-1">Mon</div><div class="text-xs font-semibold text-on-surface-variant py-1">Tue</div><div class="text-xs font-semibold text-on-surface-variant py-1">Wed</div><div class="text-xs font-semibold text-on-surface-variant py-1">Thu</div><div class="text-xs font-semibold text-on-surface-variant py-1">Fri</div><div class="text-xs font-semibold text-on-surface-variant py-1">Sat</div><div class="text-xs font-semibold text-on-surface-variant py-1">Sun</div></div>
              <div class="grid grid-cols-7 gap-1 justify-items-center" id="ccCalGrid"></div>
            </div>
            <div class="md:w-[340px] p-6">
              <div id="ccTimeSlotsEmpty" class="flex flex-col items-center justify-center h-full min-h-[200px] text-center"><span class="material-symbols-outlined text-outline-variant text-4xl mb-2">calendar_today</span><p class="text-sm text-on-surface-variant">Select a date to see<br>available times</p></div>
              <div id="ccTimeSlotsContent" class="hidden slide-in-right">
                <h3 class="font-bold text-base mb-1" id="ccSelectedDateLabel">—</h3>
                <p class="text-xs text-on-surface-variant mb-4">Choose a time (15 min slots)</p>
                <div class="space-y-2 max-h-[300px] overflow-y-auto" id="ccTimeSlots"></div>
                <p class="text-xs text-on-surface-variant mt-4 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">public</span> Central European Time (CET)</p>
              </div>
            </div>
          </div>
        </div>
        <div id="ccConsultChip" class="hidden mb-2"><div class="confirm-chip" id="ccConsultChipText">📹 Consultation: —</div></div>
      </div>
      <!-- Section 2: Schedule Tattoo (disabled until consultation picked) -->
      <div id="ccTattooSection" class="mb-6 hidden">
        <div class="flex items-center gap-2 mb-1"><span class="text-lg">🎨</span><h3 class="text-lg font-bold text-on-surface">Schedule Your Tattoo Session</h3></div>
        <p class="text-sm text-on-surface-variant mb-4">Choose a date after your consultation</p>
        <div id="ccTattooCalWrap">
          <div class="cal-card mb-4">
            <div class="flex flex-col md:flex-row">
              <div class="flex-1 p-6 border-b md:border-b-0 md:border-r border-outline-variant/20">
                <div class="flex items-center justify-between mb-5">
                  <button class="p-1.5 rounded-lg hover:bg-surface-container transition-colors" onclick="ccTatCalNav(-1)"><span class="material-symbols-outlined text-on-surface-variant">chevron_left</span></button>
                  <span class="font-bold text-base" id="ccTatCalMonth"></span>
                  <button class="p-1.5 rounded-lg hover:bg-surface-container transition-colors" onclick="ccTatCalNav(1)"><span class="material-symbols-outlined text-on-surface-variant">chevron_right</span></button>
                </div>
                <div class="grid grid-cols-7 gap-1 text-center mb-2"><div class="text-xs font-semibold text-on-surface-variant py-1">Mon</div><div class="text-xs font-semibold text-on-surface-variant py-1">Tue</div><div class="text-xs font-semibold text-on-surface-variant py-1">Wed</div><div class="text-xs font-semibold text-on-surface-variant py-1">Thu</div><div class="text-xs font-semibold text-on-surface-variant py-1">Fri</div><div class="text-xs font-semibold text-on-surface-variant py-1">Sat</div><div class="text-xs font-semibold text-on-surface-variant py-1">Sun</div></div>
                <div class="grid grid-cols-7 gap-1 justify-items-center" id="ccTatCalGrid"></div>
              </div>
              <div class="md:w-[340px] p-6">
                <div id="ccTatTimeSlotsEmpty" class="flex flex-col items-center justify-center h-full min-h-[200px] text-center"><span class="material-symbols-outlined text-outline-variant text-4xl mb-2">calendar_today</span><p class="text-sm text-on-surface-variant">Select a date to see<br>available times</p></div>
                <div id="ccTatTimeSlotsContent" class="hidden slide-in-right">
                  <h3 class="font-bold text-base mb-1" id="ccTatSelectedDateLabel">—</h3>
                  <p class="text-xs text-on-surface-variant mb-4">Choose a time slot</p>
                  <div class="space-y-2 max-h-[300px] overflow-y-auto pr-1" id="ccTatTimeSlots"></div>
                  <p class="text-xs text-on-surface-variant mt-4 flex items-center gap-1"><span class="material-symbols-outlined text-[14px]">public</span> Central European Time (CET)</p>
                </div>
              </div>
            </div>
          </div>
          <div id="ccTattooChip" class="hidden mb-2"><div class="confirm-chip" id="ccTattooChipText">🎨 Tattoo Session: —</div></div>
        </div>
      </div>
      <div class="loc">
        <span class="material-symbols-outlined ms">location_on</span>
        <div>
          <b class="cc-studioName">{{ $studioNamePlain }}</b>
          <span class="loc-addr cc-studioAddress">{{ $studioAddressLine }}</span>
          <a class="bk-studioDirections" href="{{ $studioMapsLink !== '' ? $studioMapsLink : '#' }}" target="_blank" rel="noopener noreferrer" @if($studioMapsLink === '') style="display:none" @endif>Get directions →</a>
        </div>
      </div>
      <!-- Bottom summary -->
      <div id="ccBottomSummary" class="hidden mt-4 bg-white rounded-2xl border border-primary/20 p-5 shadow-sm">
        <div class="space-y-2 mb-4">
          <p class="text-sm font-semibold" id="ccSumConsult">📹 Consultation: —</p>
          <p class="text-sm font-semibold" id="ccSumTattoo">🎨 Tattoo Session: —</p>
        </div>
        <button onclick="goToStep(3)" class="w-full py-3 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors shadow-md shadow-primary/20 flex items-center justify-center gap-2">Continue to Registration <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button>
      </div>
    </div>

    <!-- ======================================= -->
    <!-- STEP 2C: MANAGED (no consultation)      -->
    <!-- ======================================= -->
    <div class="step-panel" id="step2Managed">
      <button class="js-back-to-questions flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors" onclick="goToStep(1, true)"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back to Questions</button>
      <div class="bg-white rounded-2xl border border-outline-variant/20 p-6 mb-6">
        <div class="mb-6">
          <h3 class="text-xl font-bold text-on-surface mb-1">When are you available?</h3>
          <p class="text-sm text-on-surface-variant"><span id="managedArtistHint">Julian Ink</span> will confirm a time that works for both of you.</p>
        </div>
        <div id="prefBlocks" class="space-y-4 mb-6">
          <div class="pref-block" data-pref="0">
            <p class="text-xs font-bold text-primary uppercase tracking-wider mb-3">Preference 1 <span class="text-error">*</span></p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Date</label><input type="date" class="pref-date w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30"></div>
              <div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Time of day</label><div class="flex flex-wrap gap-1.5"><button class="time-pref-pill" data-value="Morning" onclick="toggleTimePref(this)">Morning</button><button class="time-pref-pill" data-value="Afternoon" onclick="toggleTimePref(this)">Afternoon</button><button class="time-pref-pill" data-value="Evening" onclick="toggleTimePref(this)">Evening</button></div></div>
            </div>
          </div>
          <div class="pref-block" data-pref="1">
            <p class="text-xs font-bold text-primary uppercase tracking-wider mb-3">Preference 2 <span class="text-error">*</span></p>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Date</label><input type="date" class="pref-date w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30"></div>
              <div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Time of day</label><div class="flex flex-wrap gap-1.5"><button class="time-pref-pill" data-value="Morning" onclick="toggleTimePref(this)">Morning</button><button class="time-pref-pill" data-value="Afternoon" onclick="toggleTimePref(this)">Afternoon</button><button class="time-pref-pill" data-value="Evening" onclick="toggleTimePref(this)">Evening</button></div></div>
            </div>
          </div>
        </div>
        <button id="addPrefBtn" onclick="addPreference()" class="text-sm text-primary font-semibold flex items-center gap-1 hover:underline mb-6"><span class="material-symbols-outlined text-[18px]">add</span> Add another preference</button>
        <div class="space-y-4">
          <div><label class="text-xs font-semibold text-on-surface-variant mb-2 block">Preferred days of the week</label><div class="flex flex-wrap gap-1.5" id="dayPills"><button class="day-pill" data-value="Mon" onclick="this.classList.toggle('selected')">Mon</button><button class="day-pill" data-value="Tue" onclick="this.classList.toggle('selected')">Tue</button><button class="day-pill" data-value="Wed" onclick="this.classList.toggle('selected')">Wed</button><button class="day-pill" data-value="Thu" onclick="this.classList.toggle('selected')">Thu</button><button class="day-pill" data-value="Fri" onclick="this.classList.toggle('selected')">Fri</button><button class="day-pill" data-value="Sat" onclick="this.classList.toggle('selected')">Sat</button><button class="day-pill" data-value="Sun" onclick="this.classList.toggle('selected')">Sun</button></div></div>
          <div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Any dates to avoid?</label><input type="text" id="managedAvoid" placeholder="e.g., April 10-15, May 1st" class="w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30"></div>
          <div><label class="text-xs font-semibold text-on-surface-variant mb-2 block">How flexible are you?</label><div class="flex flex-wrap gap-2" id="flexPills"><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="Very flexible" onclick="selectPill(this,'flexPills')">Very flexible</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="Somewhat flexible" onclick="selectPill(this,'flexPills')">Somewhat flexible</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="These are my only options" onclick="selectPill(this,'flexPills')">These are my only options</button></div></div>
          <div><label class="text-xs font-semibold text-on-surface-variant mb-2 block">Urgency</label><div class="flex flex-wrap gap-2" id="urgencyPills"><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="No rush" onclick="selectPill(this,'urgencyPills')">No rush</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="Within 2 weeks" onclick="selectPill(this,'urgencyPills')">Within 2 weeks</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="Within a month" onclick="selectPill(this,'urgencyPills')">Within a month</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="ASAP" onclick="selectPill(this,'urgencyPills')">ASAP</button></div></div>
        </div>
      </div>
      <div class="loc">
        <span class="material-symbols-outlined ms">location_on</span>
        <div>
          <b class="cc-studioName">{{ $studioNamePlain }}</b>
          <span class="loc-addr cc-studioAddress">{{ $studioAddressLine }}</span>
          <a class="bk-studioDirections" href="{{ $studioMapsLink !== '' ? $studioMapsLink : '#' }}" target="_blank" rel="noopener noreferrer" @if($studioMapsLink === '') style="display:none" @endif>Get directions →</a>
        </div>
      </div>
      <button onclick="goToStep(3)" class="w-full py-3.5 rounded-xl font-bold text-white bg-primary hover:opacity-90 transition-all text-sm mt-4">Continue to Your Details</button>
    </div>

    <!-- =========================================== -->
    <!-- STEP 2D: MANAGED + CONSULTATION             -->
    <!-- =========================================== -->
    <div class="step-panel" id="step2ManagedConsult">
      <button class="js-back-to-questions flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors" onclick="goToStep(1, true)"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back to Questions</button>
      <!-- Design card -->
      <!-- Consultation banner -->
      <div class="bg-gradient-to-r from-primary/5 to-secondary-container/30 rounded-2xl border border-primary/10 p-5 mb-6">
        <div class="flex items-start gap-3">
          <span class="material-symbols-outlined text-primary text-2xl mt-0.5">video_camera_front</span>
          <div>
            <h3 class="text-base font-bold text-on-surface mb-1"><span class="mc-artistName">Julian Ink</span> includes a free consultation before your tattoo session</h3>
            <p class="text-sm text-on-surface-variant">You'll have a 15-minute call to discuss your design, placement, and any questions.</p>
          </div>
        </div>
      </div>
      <!-- Consultation type selector -->
      <div class="mb-6">
        <h3 class="text-lg font-bold text-on-surface mb-1">How would you like to have your consultation?</h3>
        <p class="text-sm text-on-surface-variant mb-4">Choose the format that works best for you.</p>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3" id="mcConsultTypeCards">
          <div class="consult-type-card" data-type="video" onclick="selectMcConsultType(this,'video')"><div class="ct-icon mb-3"><span class="material-symbols-outlined">videocam</span></div><h4 class="font-bold text-sm text-on-surface mb-0.5">📹 Video Call</h4><p class="text-xs text-on-surface-variant">15-minute call on Inkjin</p><p class="text-xs text-on-surface-variant mt-1">Convenient — join from anywhere</p></div>
          <div class="consult-type-card" data-type="phone" onclick="selectMcConsultType(this,'phone')"><div class="ct-icon mb-3"><span class="material-symbols-outlined">call</span></div><h4 class="font-bold text-sm text-on-surface mb-0.5">Phone Call</h4><p class="text-xs text-on-surface-variant">15-minute phone consultation</p><p class="text-xs text-on-surface-variant mt-1">Quick and easy</p></div>
          <div class="consult-type-card" data-type="studio" onclick="selectMcConsultType(this,'studio')"><div class="ct-icon mb-3"><span class="material-symbols-outlined">storefront</span></div><h4 class="font-bold text-sm text-on-surface mb-0.5">In-Studio Visit</h4><p class="text-xs text-on-surface-variant">Visit <span class="mc-studioName">{{ $studioNameDisplay }}</span> in person</p><p class="text-xs text-on-surface-variant mt-1">Meet your artist and see the space</p>@if ($studioAddressLine !== '')<p class="text-xs text-primary font-medium mt-1 mc-studioAddress">{{ $studioAddressLine }}</p>@endif</div>
        </div>
      </div>
      <!-- Single availability block (shown after type selected) -->
      <div id="mcAvailSection" class="hidden">
        <div class="bg-white rounded-2xl border border-outline-variant/20 p-6 mb-6">
          <div class="mb-6"><h3 class="text-xl font-bold text-on-surface mb-1">Share your availability</h3><p class="text-sm text-on-surface-variant"><span class="mc-artistName">Julian Ink</span> will schedule both your consultation and tattoo session.</p></div>
          <div id="mcPrefBlocks" class="space-y-4 mb-6">
            <div class="pref-block" data-pref="0">
              <p class="text-xs font-bold text-primary uppercase tracking-wider mb-3">Preference 1 <span class="text-error">*</span></p>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3"><div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Date</label><input type="date" class="mc-pref-date w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30"></div><div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Time of day</label><div class="flex flex-wrap gap-1.5"><button class="time-pref-pill" data-value="Morning" onclick="toggleTimePref(this)">Morning</button><button class="time-pref-pill" data-value="Afternoon" onclick="toggleTimePref(this)">Afternoon</button><button class="time-pref-pill" data-value="Evening" onclick="toggleTimePref(this)">Evening</button></div></div></div>
            </div>
            <div class="pref-block" data-pref="1">
              <p class="text-xs font-bold text-primary uppercase tracking-wider mb-3">Preference 2 <span class="text-error">*</span></p>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3"><div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Date</label><input type="date" class="mc-pref-date w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-2.5 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30"></div><div><label class="text-xs font-semibold text-on-surface-variant mb-1 block">Time of day</label><div class="flex flex-wrap gap-1.5"><button class="time-pref-pill" data-value="Morning" onclick="toggleTimePref(this)">Morning</button><button class="time-pref-pill" data-value="Afternoon" onclick="toggleTimePref(this)">Afternoon</button><button class="time-pref-pill" data-value="Evening" onclick="toggleTimePref(this)">Evening</button></div></div></div>
            </div>
          </div>
          <button id="mcAddPrefBtn" onclick="addMcPreference()" class="text-sm text-primary font-semibold flex items-center gap-1 hover:underline mb-6"><span class="material-symbols-outlined text-[18px]">add</span> Add another preference</button>
          <div class="space-y-4">
            <div><label class="text-xs font-semibold text-on-surface-variant mb-2 block">Preferred days of the week</label><div class="flex flex-wrap gap-1.5" id="mcDayPills"><button class="day-pill" data-value="Mon" onclick="this.classList.toggle('selected')">Mon</button><button class="day-pill" data-value="Tue" onclick="this.classList.toggle('selected')">Tue</button><button class="day-pill" data-value="Wed" onclick="this.classList.toggle('selected')">Wed</button><button class="day-pill" data-value="Thu" onclick="this.classList.toggle('selected')">Thu</button><button class="day-pill" data-value="Fri" onclick="this.classList.toggle('selected')">Fri</button><button class="day-pill" data-value="Sat" onclick="this.classList.toggle('selected')">Sat</button><button class="day-pill" data-value="Sun" onclick="this.classList.toggle('selected')">Sun</button></div></div>
            <div><label class="text-xs font-semibold text-on-surface-variant mb-2 block">How flexible are you?</label><div class="flex flex-wrap gap-2" id="mcFlexPills"><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="Very flexible" onclick="selectPill(this,'mcFlexPills')">Very flexible</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="Somewhat flexible" onclick="selectPill(this,'mcFlexPills')">Somewhat flexible</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="These are my only options" onclick="selectPill(this,'mcFlexPills')">These are my only options</button></div></div>
            <div><label class="text-xs font-semibold text-on-surface-variant mb-2 block">How soon after the consultation would you like your tattoo session?</label><div class="flex flex-wrap gap-2" id="mcGapPills"><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="Same week" onclick="selectPill(this,'mcGapPills')">Same week</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="1-2 weeks after" onclick="selectPill(this,'mcGapPills')">1-2 weeks after</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="2-4 weeks after" onclick="selectPill(this,'mcGapPills')">2-4 weeks after</button><button class="single-choice-radio-button text-sm !py-2 !px-4" data-value="I'm flexible" onclick="selectPill(this,'mcGapPills')">I'm flexible</button></div></div>
          </div>
        </div>
        <div class="bg-surface-container-low rounded-2xl border border-outline-variant/20 p-5 mb-6">
          <p class="text-sm text-on-surface-variant mb-3"><span class="mc-artistName">Julian Ink</span> will review your availability and schedule:</p>
          <div class="space-y-2 mb-1">
            <p class="text-sm font-semibold text-on-surface" id="mcSumLine1">📹 A consultation (Video Call)</p>
            <p class="text-sm font-semibold text-on-surface">🎨 Your tattoo session</p>
          </div>
        </div>
        <div class="loc">
          <span class="material-symbols-outlined ms">location_on</span>
          <div>
            <b class="mc-studioName">{{ $studioNamePlain }}</b>
            <span class="loc-addr mc-studioAddress">{{ $studioAddressLine }}</span>
            <a class="bk-studioDirections" href="{{ $studioMapsLink !== '' ? $studioMapsLink : '#' }}" target="_blank" rel="noopener noreferrer" @if($studioMapsLink === '') style="display:none" @endif>Get directions →</a>
          </div>
        </div>
        <button onclick="goToStep(3)" class="w-full py-3.5 rounded-xl font-bold text-white bg-primary hover:opacity-90 transition-all text-sm flex items-center justify-center gap-2 mt-4">Continue <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button>
      </div>
    </div>

    <!-- =========================== -->
    <!-- STEP 3: REGISTER / LOGIN   -->
    <!-- =========================== -->
    <div class="step-panel" id="stepRegister">
      <button class="flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors" onclick="goToStep(2, true)"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back</button>
      <!-- Name -->
      <div class="question-div active" data-reg="0" id="reg-0">
        <div class="w-full max-w-xl mx-auto">
          <p class="text-sm font-semibold text-primary mb-2">1 →</p>
          <h2 class="text-2xl sm:text-3xl font-bold text-on-surface mb-2">What's your name?</h2>
          <p class="text-on-surface-variant mb-6">So the artist knows who to expect.</p>
          <input type="text" id="bdName" placeholder="Your full name" class="w-full border border-outline-variant/30 bg-white rounded-2xl px-6 py-4 text-lg text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30">
          <p id="bdNameError" class="hidden err-t"><span class="material-symbols-outlined ms">error</span><span class="js-reg-error-text">Please enter your full name.</span></p>
          <div class="flex items-center justify-between mt-6"><button onclick="nextReg()" class="inline-flex items-center gap-2 px-6 py-3 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors">Next <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button><span class="text-sm text-on-surface-variant">press <strong>Enter ↵</strong></span></div>
        </div>
      </div>
      <!-- Email -->
      <div class="question-div" data-reg="1" id="reg-1">
        <div class="w-full max-w-xl mx-auto">
          <button onclick="prevReg()" class="flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back</button>
          <p class="text-sm font-semibold text-primary mb-2">2 →</p>
          <h2 class="text-2xl sm:text-3xl font-bold text-on-surface mb-2">What's your email?</h2>
          <p class="text-on-surface-variant mb-6">We'll send your booking confirmation here.</p>
          <input type="email" id="bdEmail" placeholder="you@example.com" class="w-full border border-outline-variant/30 bg-white rounded-2xl px-6 py-4 text-lg text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30">
          <p id="bdEmailError" class="hidden err-t"><span class="material-symbols-outlined ms">error</span><span class="js-reg-error-text">That email doesn't look right.</span></p>
          <div class="flex items-center justify-between mt-6"><button onclick="nextReg()" class="inline-flex items-center gap-2 px-6 py-3 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors">Next <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button><span class="text-sm text-on-surface-variant">press <strong>Enter ↵</strong></span></div>
        </div>
      </div>
      <!-- Phone -->
      <div class="question-div" data-reg="2" id="reg-2">
        <div class="w-full max-w-xl mx-auto">
          <button onclick="prevReg()" class="flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back</button>
          <p class="text-sm font-semibold text-primary mb-2">3 →</p>
          <h2 class="text-2xl sm:text-3xl font-bold text-on-surface mb-2">Your phone number?</h2>
          <p class="text-on-surface-variant mb-6">In case the artist needs to reach you.</p>
          @include('partials.phone-country-input', ['idPrefix' => 'bd'])
          <div class="flex items-center justify-between mt-6"><button onclick="nextReg()" class="inline-flex items-center gap-2 px-6 py-3 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors">Next <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button><span class="text-sm text-on-surface-variant">press <strong>Enter ↵</strong></span></div>
        </div>
      </div>
      <!-- Auth -->
      <div class="question-div" data-reg="3" id="reg-3">
        <div class="w-full max-w-md mx-auto">
          <button type="button" onclick="editBookingContactDetails()" class="flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-4 transition-colors"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back to edit email or phone</button>
          <div id="bdAuthCreate">
            <div class="text-center mb-6"><span class="material-symbols-outlined text-primary text-4xl mb-2">mark_email_read</span><h2 class="text-2xl sm:text-3xl font-bold text-on-surface mb-2">Verify your email</h2><p class="text-on-surface-variant">We sent a secure 6-digit code to <strong id="bdOtpSentToEmail">your email</strong>. Check your inbox (and spam). You can resend below or go back to change your email or phone.</p></div>
            <div class="mb-4 hidden">
              <label class="text-sm font-semibold text-on-surface-variant ml-1 mb-1 inline-block" for="bdOtpEmail">Email</label>
              <input type="email" id="bdOtpEmail" placeholder="you@example.com" class="w-full border border-outline-variant/30 bg-white rounded-2xl px-6 py-4 text-base text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30" readonly>
            </div>
            <div class="mb-4">
              <label class="text-sm font-semibold text-on-surface-variant ml-1 mb-1 inline-block" for="bdOtpCode">6-digit code</label>
              <input type="text" id="bdOtpCode" maxlength="6" inputmode="numeric" placeholder="123456" class="w-full border border-outline-variant/30 bg-white rounded-2xl px-6 py-4 text-lg tracking-[0.3em] text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30">
              <p id="bdOtpError" class="hidden err-t"><span class="material-symbols-outlined ms">error</span><span class="js-reg-error-text">That code isn't right. Check the email and try again.</span></p>
            </div>
            
            <p id="bdOtpStatus" class="hidden items-center gap-2 text-sm text-green-700 bg-green-50 border border-green-200 rounded-xl px-3 py-2 mb-3"></p>
            
            <div class="mb-5">
              <label class="text-sm font-semibold text-on-surface-variant ml-1" for="bd_referral_source">How did you hear about us? <span class="text-xs text-on-surface-variant font-normal">(optional)</span></label>
              <select id="bd_referral_source" name="referral_source" class="w-full text-sm border border-outline-variant/30 rounded-xl px-4 py-3 bg-white text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30 mt-1.5">
                <option value="">Select...</option>
                <option value="instagram">Instagram</option>
                <option value="tiktok">TikTok</option>
                <option value="google">Google Search</option>
                <option value="ai">AI (ChatGPT, Claude, Gemini, other)</option>
                <option value="friend">Friend / Referral</option>
                <option value="convention">Tattoo Convention</option>
                <option value="blog">Blog / Article</option>
                <option value="other">Other</option>
              </select>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-3">
              <button id="bdSendOtpBtn" onclick="sendBookingOtp()" class="w-full py-3.5 bg-surface-container-high text-on-surface rounded-full font-bold text-sm hover:bg-surface-container transition-colors">Resend code</button>
              <button id="bdVerifyOtpBtn" onclick="verifyBookingOtp()" class="w-full py-3.5 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors shadow-lg shadow-primary/20">Verify & Continue</button>
            </div>
            <p class="text-center text-sm text-on-surface-variant mb-4"><button type="button" onclick="editBookingContactDetails()" class="text-primary font-medium hover:underline">Wrong email or phone? Go back and edit</button></p>
            <p id="bdConnectedUser" class="hidden text-center text-sm text-green-600 mb-4">Already connected user.</p>
            <div class="flex items-center gap-3 mb-4"><div class="flex-1 h-px bg-outline-variant/30"></div><span class="text-sm text-on-surface-variant">or</span><div class="flex-1 h-px bg-outline-variant/30"></div></div>
            <div class="space-y-2 mb-5 hidden">
              <button class="social-btn" onclick="finishRegister()"><svg class="w-5 h-5" viewBox="0 0 24 24"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 01-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg> Continue with Google</button>
              <button class="social-btn" onclick="finishRegister()"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.8-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M13 3.5c.73-.83 1.94-1.46 2.94-1.5.13 1.17-.34 2.35-1.04 3.19-.69.85-1.83 1.51-2.95 1.42-.15-1.15.41-2.35 1.05-3.11z"/></svg> Continue with Apple</button>
            </div>
            <p class="text-center text-sm text-on-surface-variant">Email verified once will stay connected for this booking session.</p>
          </div>
          <div id="bdAuthLogin" class="hidden">
            <div class="text-center mb-6"><span class="material-symbols-outlined text-primary text-4xl mb-2">waving_hand</span><h2 class="text-2xl sm:text-3xl font-bold text-on-surface mb-2">Welcome back!</h2><p class="text-on-surface-variant">Log in to continue with your booking.</p></div>
            <div class="flex items-center gap-2 bg-surface-container rounded-xl px-4 py-3 mb-5"><span class="material-symbols-outlined text-primary text-[18px]">mail</span><span class="text-sm text-on-surface" id="bdAuthLoginEmail">you@example.com</span><span class="material-symbols-outlined text-green-500 text-[16px] ml-auto">check_circle</span></div>
            <div class="mb-5"><input type="password" id="bdLoginPassword" placeholder="Enter your password" class="w-full border border-outline-variant/30 bg-white rounded-2xl px-6 py-4 text-lg text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30"></div>
            <button onclick="finishRegister()" class="w-full py-3.5 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors shadow-lg shadow-primary/20 mb-3">Log In & Continue</button>
            <p class="text-center text-sm text-primary font-medium cursor-pointer mb-5">Forgot password?</p>
            <div class="flex items-center gap-3 mb-4"><div class="flex-1 h-px bg-outline-variant/30"></div><span class="text-sm text-on-surface-variant">or</span><div class="flex-1 h-px bg-outline-variant/30"></div></div>
            <div class="space-y-2 mb-5">
              <button class="social-btn" onclick="finishRegister()"><svg class="w-5 h-5" viewBox="0 0 24 24"><path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92a5.06 5.06 0 01-2.2 3.32v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.1z" fill="#4285F4"/><path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/><path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/><path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/></svg> Continue with Google</button>
              <button class="social-btn" onclick="finishRegister()"><svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24"><path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.8-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M13 3.5c.73-.83 1.94-1.46 2.94-1.5.13 1.17-.34 2.35-1.04 3.19-.69.85-1.83 1.51-2.95 1.42-.15-1.15.41-2.35 1.05-3.11z"/></svg> Continue with Apple</button>
            </div>
            <p class="text-center text-sm text-on-surface-variant">Don't have an account? <span class="auth-toggle" onclick="toggleBdAuth()">Sign up</span></p>
          </div>
        </div>
      </div>
    </div>

    <!-- =================== -->
    <!-- STEP 4: PAYMENT    -->
    <!-- =================== -->
    <div class="step-panel" id="stepPayment">
      <button class="flex items-center gap-1 text-sm text-on-surface-variant hover:text-primary mb-6 transition-colors" onclick="goToStep(3, true)"><span class="material-symbols-outlined text-[18px]">arrow_back</span> Back</button>
      <!-- Calendar mode payment -->
      <div id="paymentCalendarMode">
        <div class="flex flex-col lg:flex-row gap-6">
          <div class="lg:w-[340px] lg:order-2">
            <div class="bg-white rounded-2xl border border-outline-variant/20 p-5 lg:sticky lg:top-24">
              <h3 class="text-sm font-bold text-on-surface-variant uppercase tracking-wider mb-4">Booking Summary</h3>
              <div class="space-y-3 text-sm">
                <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Design</span><span class="book-meta-value font-semibold" id="payDesign">—</span></div>
                <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Artist</span><span class="book-meta-value font-semibold" id="payArtist">—</span></div>
                <div class="book-meta-row hidden" id="payConsultRow"><span class="book-meta-label text-on-surface-variant">Consultation</span><span class="book-meta-value font-semibold" id="payConsultDateTime">—</span></div>
                <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant" id="payDateTimeLabel">Date & Time</span><span class="book-meta-value font-semibold" id="payDateTime">—</span></div>
                <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Duration</span><span class="book-meta-value font-semibold" id="payDuration">—</span></div>
                <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Size</span><span class="book-meta-value font-semibold" id="paySize">—</span></div>
                <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Location</span><span class="book-meta-value font-semibold text-xs sm:text-sm" id="payLocation">—</span></div>
              </div>
              <hr class="border-outline-variant/20 my-4">
              <div class="space-y-2 text-sm mb-3"><div class="flex justify-between"><span class="font-semibold text-on-surface">Price Estimate</span><span class="font-semibold text-on-surface" id="payPriceEstimate">—</span></div></div>
              <div id="payFeeVatNote" class="rounded-xl px-3 py-2.5 mb-3 text-xs leading-relaxed text-on-surface bg-primary/5 border border-primary/10">
                Your deposit is paid to the artist for the tattoo. No Inkjin fee comes out of it. Inkjin's booking fee, shown below, is a separate charge and includes VAT (24%).
              </div>
              <div class="bg-surface-container-low rounded-xl p-3 mb-3">
                <p class="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2">Due Now</p>
                <div class="space-y-1.5 text-sm">
                  <div class="flex justify-between hidden" id="payConsultFeeRow"><span class="text-on-surface-variant">Consultation</span><span class="font-semibold text-green-600">Free</span></div>
                  <div class="flex justify-between"><span class="text-on-surface-variant" id="payDepositLabel">Artist Deposit</span><span class="font-semibold" id="payDeposit">—</span></div>
                  <div class="flex justify-between items-center"><span class="text-on-surface-variant flex items-center gap-1">Inkjin Booking Fee <span class="info-tooltip"><span class="material-symbols-outlined text-[14px] text-outline">info</span><span class="tooltip-text" id="payBookingFeeTooltip">Inkjin's fee for booking, payment processing, and platform support — separate from the artist's price for the tattoo.</span></span></span><span class="font-semibold" id="payBookingFee">—</span></div>
                  <div class="flex justify-between hidden" id="paySubtotalRow"><span class="text-on-surface-variant">Subtotal</span><span class="font-semibold" id="paySubtotal">—</span></div>
                  <div class="flex justify-between hidden" id="payTaxRow"><span class="text-on-surface-variant" id="payTaxLabel">VAT on booking fee (24%)</span><span class="font-semibold" id="payTax">—</span></div>
                  <hr class="border-outline-variant/20">
                  <div class="flex justify-between"><span class="font-bold text-on-surface">Total Due Now</span><span class="font-bold text-primary text-lg" id="payTotal">—</span></div>
                </div>
              </div>
              <div class="bg-surface-container-low rounded-xl p-3"><p class="text-xs font-bold text-on-surface-variant uppercase tracking-wider mb-2">Due at Studio</p><div class="space-y-1.5 text-sm"><div class="flex justify-between"><span class="text-on-surface-variant">Remaining Balance (est.)</span><span class="font-semibold" id="payBalance">—</span></div><p class="text-xs text-on-surface-variant italic mt-1">If you get this design as it is (original size, no changes), expect to pay the minimum. The artist confirms the final price based on size, placement and any changes.</p></div></div>
            </div>
          </div>
          <div class="flex-1 lg:order-1">
            <h2 class="text-xl font-bold mb-1 flex items-center gap-2"><span class="material-symbols-outlined text-[22px] text-primary">lock</span> Secure payment</h2>
            <p class="text-sm text-on-surface-variant mb-2">Your payment is processed securely. You won't be charged until you confirm.</p>

            @include('partials.checkout-payment-tabs', [
              'showIrisTab' => $showIrisTab ?? false,
              'artistSupportsIris' => $artistSupportsIris ?? false,
            ])

            <div id="panelPayCard">
            <div class="bg-white rounded-2xl border border-outline-variant/20 p-6 mb-6">
              <div class="space-y-4">
                <div>
                  <label class="text-xs font-semibold text-on-surface-variant mb-1.5 block">Card Number</label>
                  <div class="relative">
                    <div id="stripeCardNumber" class="w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-3 pr-24 text-sm"></div>
                    <div class="absolute right-3 top-1/2 -translate-y-1/2 flex gap-1"><span class="card-type-icon" id="iconVisa">VISA</span><span class="card-type-icon" id="iconMC">MC</span><span class="card-type-icon" id="iconAmex">AMEX</span></div>
                  </div>
                </div>
                <div class="grid grid-cols-2 gap-4">
                  <div><label class="text-xs font-semibold text-on-surface-variant mb-1.5 block">Expiry</label><div id="stripeCardExpiry" class="w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-3 text-sm"></div></div>
                  <div><label class="text-xs font-semibold text-on-surface-variant mb-1.5 block">CVV</label><div id="stripeCardCvc" class="w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-3 text-sm"></div></div>
                </div>
                <div><label class="text-xs font-semibold text-on-surface-variant mb-1.5 block">Cardholder Name</label><input type="text" id="inputCardName" placeholder="Name on card" class="w-full border border-outline-variant/30 bg-white rounded-xl px-4 py-3 text-sm focus:outline-none focus:ring-2 focus:ring-primary/30"></div>
                <p class="text-xs text-on-surface-variant flex items-center gap-2">Accepted: <strong>Visa</strong> · <strong>Mastercard</strong> · <strong>Amex</strong></p>
              </div>
              {{-- <label class="flex items-center gap-2 mt-5 cursor-pointer"><input type="checkbox" id="saveCard" class="accent-primary"><span class="text-sm text-on-surface-variant">Save this card for future bookings</span></label> --}}
            </div>
            </div>

            @include('partials.checkout-iris-panel', [
              'showIrisTab' => $showIrisTab ?? false,
              'artistSupportsIris' => $artistSupportsIris ?? false,
            ])
            @include('partials.checkout-klarna-panel', [
              'klarnaDefaultCountry' => strtoupper((string) ($userDetail->payout_bank_country ?? 'GR')),
            ])
            <div id="panelPayCardExtras">
            @include('partials.artist-cancellation-policy', ['userDetail' => $userDetail])
            @include('partials.checkout-policy-agree', ['agreeOnChange' => 'checkPayReady()'])
            <p class="text-sm text-error hidden mb-3" id="formError"></p>
            <p class="text-sm text-error hidden mb-3" id="klarnaFormError"></p>
            <button id="btnConfirmPay" disabled onclick="confirmBooking()" class="w-full py-4 rounded-xl font-bold text-white bg-primary disabled:opacity-40 disabled:cursor-not-allowed hover:opacity-90 transition-all text-base shadow-lg shadow-primary/20">Confirm & Pay <span id="btnPayTotalAmount">{{ \App\Support\MoneyCurrency::format(0, $currencyCode ?? $userDetail->currency) }}</span></button>
            <button type="button" id="btnConfirmKlarna" class="hidden w-full py-4 rounded-xl font-bold text-[#17120F] bg-[#FFB3C7] hover:bg-[#FF9CB8] transition-colors text-base shadow-sm disabled:opacity-50 disabled:cursor-not-allowed">Pay with Klarna</button>
            <p id="klarnaRedirectHint" class="hidden text-[10px] text-on-surface-variant text-center mt-2">You'll be redirected to Klarna to complete your payment</p>
            @include('partials.checkout-receipt-note', ['currencyCode' => $currencyCode ?? $userDetail->currency])
            </div>
          </div>
        </div>
      </div>
      <!-- Managed mode -->
      <div id="paymentManagedMode" class="hidden">
        <div class="max-w-xl mx-auto text-center py-12">
          <span class="material-symbols-outlined text-primary text-5xl mb-4">info</span>
          <h2 class="text-2xl font-bold text-on-surface mb-3">No payment required yet</h2>
          <p class="text-on-surface-variant mb-8">You'll be asked to pay a deposit once <strong id="payManagedArtist">Julian Ink</strong> confirms your appointment.</p>
          <div class="bg-white rounded-2xl border border-outline-variant/20 p-5 mb-8 text-left" id="managedReview"></div>
          <button onclick="confirmBooking()" class="w-full py-3.5 bg-primary text-on-primary rounded-xl font-bold text-sm hover:bg-primary-container transition-colors shadow-lg shadow-primary/20">Submit Booking Request</button>
        </div>
      </div>
    </div>

    <!-- ======================= -->
    <!-- STEP 5: CONFIRMATION   -->
    <!-- ======================= -->
    <div class="step-panel" id="stepConfirmation">
      <div class="flex flex-col items-center justify-center py-16" id="processingView"><div class="spinner mb-4"></div><p class="text-sm text-on-surface-variant" id="processingText">Processing your payment…</p></div>
      <!-- Calendar confirmation (matches client-book auto done) -->
      @php
        $cwRawConf = strtolower(trim((string) ($userDetail->cancellation_window ?? '48h')));
        if (str_contains($cwRawConf, 'w')) {
            preg_match('/(\d+)/', $cwRawConf, $mConf);
            $nConf = (int) ($mConf[1] ?? 1);
            $confCancelWindowHuman = $nConf === 1 ? '1 week' : $nConf.' weeks';
        } elseif (str_contains($cwRawConf, 'day')) {
            preg_match('/(\d+)/', $cwRawConf, $mConf);
            $nConf = (int) ($mConf[1] ?? 1);
            $confCancelWindowHuman = $nConf === 1 ? '1 day' : $nConf.' days';
        } else {
            preg_match('/(\d+)/', $cwRawConf, $mConf);
            $nConf = (int) ($mConf[1] ?? 48);
            $confCancelWindowHuman = $nConf === 1 ? '1 hour' : $nConf.' hours';
        }
        $confReschedulePolicy = strtolower((string) ($userDetail->reschedule_times ?? 'never'));
        $confRescheduleBullet = match ($confReschedulePolicy) {
            'once' => 'Need to change the time? You can reschedule once, up to '.$confCancelWindowHuman.' before.',
            'twice' => 'Need to change the time? You can reschedule twice, up to '.$confCancelWindowHuman.' before.',
            'unlimited' => 'Need to change the time? You can reschedule up to '.$confCancelWindowHuman.' before.',
            default => 'Need to change the time? Contact the artist — online rescheduling is not available.',
        };
      @endphp
      <div class="hidden max-w-[430px] mx-auto text-center pt-4" id="confirmationCalendar">
        <div class="w-[52px] h-[52px] rounded-full border-[2.5px] border-[#3BB36A] text-[#3BB36A] flex items-center justify-center mx-auto mb-3">
          <span class="material-symbols-outlined text-[30px]">check</span>
        </div>
        <h2 class="text-[19px] font-bold text-on-surface mb-1">You're booked!</h2>
        <div class="text-xs text-on-surface-variant mb-2">Booking ID: <b class="text-on-surface" id="confRef">#INK-000000</b></div>
        <p class="text-[12.5px] text-[#3F3A45] mb-4">We sent a confirmation and receipt to <b id="confEmail">—</b>.</p>
        <div class="bg-white rounded-2xl border border-outline-variant/20 px-4 py-3 mb-3.5 text-left text-sm space-y-2">
            <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Design</span><span class="book-meta-value font-semibold" id="confDesign">—</span></div>
            <div class="book-meta-row hidden" id="confConsultRow"><span class="book-meta-label text-on-surface-variant">Consultation</span><span class="book-meta-value font-semibold" id="confConsultDateTime">—</span></div>
          <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant" id="confDateTimeLabel">When</span><span class="book-meta-value font-semibold" id="confDateTime">—</span></div>
          <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Where</span><span class="book-meta-value font-semibold text-xs sm:text-sm" id="confWhere">—</span></div>
          <div class="book-meta-row"><span class="book-meta-label text-on-surface-variant">Paid now</span><span class="book-meta-value font-semibold" id="confPaidNow">—</span></div>
          </div>
        <div class="rounded-xl bg-primary/5 px-4 py-3.5 mb-4 text-left">
          <h3 class="text-sm font-bold text-on-surface mb-2">Before your appointment</h3>
          <ul class="space-y-1.5 text-[12.5px] text-[#3F3A45] list-disc pl-4">
            <li>Fill in your consent form. It takes about 3 minutes.</li>
            <li>Bring a valid ID. The artist checks it before the session.</li>
            <li id="confRescheduleBullet">{{ $confRescheduleBullet }}</li>
          </ul>
        </div>
        <a id="confConsentLink" href="{{ route('login') }}" class="block w-full py-3.5 rounded-xl font-bold text-white bg-primary hover:opacity-90 transition-all text-sm text-center">Fill in consent form</a>
        <div class="flex gap-2 mt-2">
          <a id="confAddToCalendar" href="#" target="_blank" rel="noopener" class="flex-1 py-3 rounded-xl font-bold text-primary border-2 border-primary hover:bg-primary/5 transition-all text-sm text-center">Add to calendar</a>
          <a href="{{ route('public.artist', ['username' => $userDetail->user_name]) }}" class="flex-1 py-3 rounded-xl font-bold text-primary border-2 border-primary hover:bg-primary/5 transition-all text-sm text-center">Back to artist page</a>
        </div>
        {{-- Keep for payment success handlers that still set post-booking access --}}
        <a id="viewMyBookingPostLoginLink" href="{{ route('login') }}" class="hidden">View My Booking</a>
      </div>
      <!-- Managed confirmation -->
      <div class="hidden" id="confirmationManaged">
        <div class="flex justify-center mb-6"><svg width="80" height="80" viewBox="0 0 80 80" fill="none"><circle cx="40" cy="40" r="36" stroke="#22c55e" stroke-width="3" fill="none" class="check-circle"/><path d="M24 42 L34 52 L56 30" stroke="#22c55e" stroke-width="3" fill="none" stroke-linecap="round" stroke-linejoin="round" class="check-mark"/></svg></div>
        <h2 class="text-2xl font-extrabold text-center mb-2" id="confManagedTitle">Availability Submitted!</h2>
        <p class="text-sm text-on-surface-variant text-center mb-8" id="confManagedDesc"><span id="confManagedArtist">Julian Ink</span> will review your preferred times and confirm an appointment. You'll receive an email once your booking is confirmed.</p>
        <div class="bg-surface-container-low rounded-2xl p-5 mb-8">
          <h3 class="text-sm font-bold mb-3">What happens next?</h3>
          <ul class="space-y-2 text-sm text-on-surface-variant" id="confManagedWhatsNext">
            <li class="flex items-start gap-2"><span class="text-primary mt-0.5">✦</span> The artist will review your availability</li>
            <li class="flex items-start gap-2"><span class="text-primary mt-0.5">✦</span> You'll receive an email with the confirmed date & time</li>
            <li class="flex items-start gap-2"><span class="text-primary mt-0.5">✦</span> A deposit may be required to secure your spot</li>
            <li class="flex items-start gap-2"><span class="text-primary mt-0.5">✦</span> You can message the artist if anything changes</li>
          </ul>
        </div>
        <div class="flex flex-col sm:flex-row gap-3">
          <a href="artist-page.html" class="flex-1 py-3.5 rounded-xl font-bold text-primary border-2 border-primary hover:bg-primary/5 transition-all text-sm text-center">Back to Artist Page</a>
        </div>
      </div>
    </div>
  </main>

  <!-- jquery-cdn -->
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js"></script>
  <script src="{{ asset('js/heic-support.js') }}?v=4"></script>
  <script src="{{ asset('js/inkjin-toast.js') }}?v=1"></script>
  @include('public.partials.question-image-upload')
  <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
  @include('partials.phone-country-scripts')
  <script src="https://js.stripe.com/v3/"></script>
  @include('partials.bookpay-public-api')
  <script>
    var currentStep = 1;
    var currentQuestionIndex = 0;
    var currentRegIndex = 0;
    var questionAnswers = {};
    var bookingOtpVerified = false;
    var bookingConnectedEmail = '';
    var bookingConnectedName = '';
    var bookingOtpResendRemaining = 0;
    var bookingOtpResendEmail = '';
    var bookingOtpResendTimer = null;
    var csrfToken = @json(csrf_token());
    window.vivaRestoreToPaymentStep = @json(! empty($vivaRestore));
    window.vivaOrderUrl = @json(route('public.booking.payment.viva.order'));
    window.vivaStatusUrl = @json(route('public.booking.payment.viva.status'));
    window.vivaCsrfToken = csrfToken;
    window.vivaOrderBody = function () {
      return {
        artist_username: bookingArtistUsername,
        tattoo_slug: bookingTattooSlug,
        booking_payload: buildBookingPayload()
      };
    };
    window.vivaStatusExtraQuery = function () {
      return 'email=' + encodeURIComponent(String(bookingConnectedEmail || $('#bdEmail').val() || '').trim());
    };
    window.vivaOnPaymentPaid = async function (data) {
      if (typeof window.clearBookingDraftSession === 'function') {
        window.clearBookingDraftSession();
      }
      goToStep(5);
      $('#processingView').removeClass('hidden');
      $('#confirmationCalendar, #confirmationManaged').addClass('hidden');
      $('#processingText').text('Confirming your payment...');
      applyCalendarConfirmationSuccess(data, data.booking_reference || '#INK-000000');
      $('#processingView').addClass('hidden');
      $('#confirmationCalendar').removeClass('hidden');
    };
    var stripePublishableKey = @json($stripePublishableKey ?? '');
    var minimumDepositType = @json($minimumDepositType ?? 'percentage');
    var minimumDepositAmount = parseFloat(@json($minimumDepositAmount ?? 30)) || 0;
    var bookingFeeClient = parseFloat(@json($bookingFeeClient ?? 10)) || 0;
    var bookingCurrencyCode = @json(\App\Support\MoneyCurrency::code($currencyCode ?? $userDetail->currency ?? null));
    var bookingCurrencySymbol = @json($currencySymbol ?? \App\Support\MoneyCurrency::symbol($currencyCode ?? $userDetail->currency ?? null));
    var bookingCurrencyDigits = @json(\App\Support\MoneyCurrency::decimalPlaces($currencyCode ?? $userDetail->currency));
    var bookingCurrencyScale = Math.pow(10, bookingCurrencyDigits);
    var bookingArtistUsername = @json($userDetail->user_name ?? '');
    var bookingTattooSlug = @json($tattoo->slug ?? '');
    var designDetailUrl = @json(route('public.tattoo', ['user_name' => $userDetail->user_name, 'tattoo_slug' => $tattoo->slug]));
    var stripe = null;
    var stripeElements = null;
    var stripeCardNumber = null;
    var stripeCardExpiry = null;
    var stripeCardCvc = null;
    var isStripeMounted = false;
    var stripeCardComplete = { number: false, expiry: false, cvc: false };
    var serverQuestions = @json($requiredBookingQuestions ?? $questions ?? []);
    var hiddenStyleOptions = @json($hiddenStyleOptions ?? []);
    var hiddenPlacementOptions = @json($hiddenPlacementOptions ?? []);
    var styleOtherModalContext = null;
    var questionDefinitions = (Array.isArray(serverQuestions) ? serverQuestions : []).map(function(q) {
      var typeMap = { text: 'input', free: 'input', images: 'image', checkbox: 'toggle' };
      var normalizedType = typeMap[q.type] || q.type || 'input';
      var opts = Array.isArray(q.options) ? q.options : [];
      var studioOpts = Array.isArray(q.studio_options) ? q.studio_options : [];
      if (normalizedType === 'toggle' && !opts.length) opts = ['Yes', 'No'];
      return {
        id: q.id,
        title: q.question || 'Question',
        subtitle: q.description || 'Please answer this question.',
        type: normalizedType,
        options: opts,
        studio_options: studioOpts,
        placeholder: q.placeholder || '',
        required: !!q.is_required
      };
    });
    var studioChoices = @json($studioChoices ?? []);
    var guestSpotId = @json($guestSpotId ?? null);
    var guestBookableWindow = @json($guestBookableWindow ?? null);
    var defaultStudio = (Array.isArray(studioChoices) && studioChoices.length === 1)
      ? studioChoices[0]
      : {
          id: null,
          name: @json($studioNamePlain ?? 'Studio'),
          address: @json($studioAddressLine ?? ''),
          maps_link: @json($studioMapsLink ?? '')
        };

    function resolveSelectedStudio() {
      var selectedName = String(questionAnswers.__studio__ || questionAnswers['__studio__'] || '').trim();
      var selectedId = parseInt(questionAnswers.__studio_id__ || questionAnswers['__studio_id__'] || 0, 10) || 0;
      if (!selectedName && !selectedId && Array.isArray(studioChoices) && studioChoices.length === 1) {
        return studioChoices[0];
      }
      if (Array.isArray(studioChoices)) {
        if (selectedId > 0) {
          for (var i = 0; i < studioChoices.length; i++) {
            if (Number(studioChoices[i].id) === selectedId) return studioChoices[i];
          }
        }
        if (selectedName) {
          for (var j = 0; j < studioChoices.length; j++) {
            var label = String(studioChoices[j].label || studioChoices[j].name || '');
            var name = String(studioChoices[j].name || '');
            if (label === selectedName || name === selectedName) return studioChoices[j];
          }
          return { id: null, name: selectedName, label: selectedName, address: '', maps_link: '' };
        }
      }
      if (Array.isArray(studioChoices) && studioChoices.length === 1) return studioChoices[0];
      return defaultStudio;
    }

    function selectedStudioId() {
      var studio = resolveSelectedStudio();
      var id = studio && studio.id != null ? Number(studio.id) : 0;
      return id > 0 ? id : null;
    }

    function rangesForSelectedStudio(dayRanges) {
      if (!Array.isArray(dayRanges) || !dayRanges.length) return [];
      var sid = selectedStudioId();
      if (!sid) return dayRanges;
      return dayRanges.filter(function(r) {
        var ids = Array.isArray(r.studio_ids) ? r.studio_ids.map(Number) : [];
        // Empty studio_ids = legacy / all studios
        if (!ids.length) return true;
        return ids.indexOf(sid) !== -1;
      });
    }

    function mapsHrefForStudio(studio) {
      var link = String((studio && studio.maps_link) || '').trim();
      if (link) return link;
      var addr = String((studio && studio.address) || '').trim();
      var name = String((studio && studio.name) || '').trim();
      var q = addr || name;
      if (!q) return '';
      return 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(q);
    }

    function updateStudioLocationUi() {
      var studio = resolveSelectedStudio() || defaultStudio;
      var name = String(studio.name || defaultStudio.name || 'Studio');
      var addr = String(studio.address || '').trim();
      var href = mapsHrefForStudio(studio);
      document.querySelectorAll('.mc-studioName, .cc-studioName').forEach(function(el) { el.textContent = name; });
      document.querySelectorAll('.mc-studioAddress, .cc-studioAddress').forEach(function(el) {
        el.textContent = addr;
        el.style.display = addr ? '' : 'none';
      });
      document.querySelectorAll('.bk-studioDirections').forEach(function(el) {
        if (href) {
          el.href = href;
          el.style.display = '';
        } else {
          el.removeAttribute('href');
          el.style.display = 'none';
        }
      });
    }

    function escapeHtml(str) {
      return String(str || '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function getQuestionType(qId) {
      var def = questionDefinitions.find(function(q) { return String(q.id) === String(qId); });
      return def ? String(def.type || '') : '';
    }

    function isStyleQuestion(qId) {
      return getQuestionType(qId) === 'style';
    }

    function isPlacementQuestion(qId) {
      return getQuestionType(qId) === 'placement';
    }

    function isCatalogChoiceQuestion(qId) {
      var type = getQuestionType(qId);
      return type === 'style' || type === 'placement';
    }

    function getHiddenCatalogOptions(qId) {
      if (isPlacementQuestion(qId)) return Array.isArray(hiddenPlacementOptions) ? hiddenPlacementOptions : [];
      return Array.isArray(hiddenStyleOptions) ? hiddenStyleOptions : [];
    }

    function getStyleOtherModal() {
      return $('#styleOtherModal');
    }

    function renderStyleOtherResults() {
      var qId = styleOtherModalContext ? styleOtherModalContext.qId : null;
      var filtered = getHiddenCatalogOptions(qId);
      var $modal = getStyleOtherModal();
      var $results = $modal.find('.js-style-other-results');
      var emptyLabel = isPlacementQuestion(qId) ? 'No placements available.' : 'No styles available.';
      $modal.find('.style-other-modal-title').text(isPlacementQuestion(qId) ? 'Choose a placement' : 'Choose a style');
      if (!filtered.length) {
        $results.html('<p class="style-other-empty text-sm text-on-surface-variant py-3 px-2 text-center">' + emptyLabel + '</p>');
        return;
      }
      var currentAnswer = qId != null ? String(questionAnswers[qId] || '').trim() : '';
      $results.html(filtered.map(function(name) {
        var selectedClass = name === currentAnswer ? ' selected' : '';
        return '<button type="button" class="js-style-other-result-item style-other-result-item' + selectedClass + '" data-value="' + escapeHtml(name) + '">' + escapeHtml(name) + '</button>';
      }).join(''));
    }

    function closeStyleOtherModal(resetOtherSelection) {
      var ctx = styleOtherModalContext;
      styleOtherModalContext = null;
      getStyleOtherModal().addClass('hidden').attr('aria-hidden', 'true');
      document.body.style.overflow = '';

      if (!resetOtherSelection || !ctx || !ctx.$questionDiv || !ctx.$questionDiv.length) return;

      var qId = ctx.qId;
      var answer = qId != null ? String(questionAnswers[qId] || '').trim() : '';
      var hiddenOptions = getHiddenCatalogOptions(qId);
      var isHiddenCatalog = answer !== '' && hiddenOptions.indexOf(answer) !== -1;
      if (isHiddenCatalog) return;

      ctx.$questionDiv.find('.single-choice-radio-button').removeClass('selected');
      if (qId != null) delete questionAnswers[qId];
    }

    function openStyleOtherModal($questionDiv) {
      if (!$questionDiv.length) return;
      var qId = $questionDiv.data('question-id');
      var questionIndex = parseInt($questionDiv.data('q'), 10);
      styleOtherModalContext = { qId: qId, questionIndex: questionIndex, $questionDiv: $questionDiv };

      getStyleOtherModal().removeClass('hidden').attr('aria-hidden', 'false');
      document.body.style.overflow = 'hidden';
      renderStyleOtherResults();
    }

    function restoreStyleQuestionUi($div) {
      if (!$div.length || !isCatalogChoiceQuestion($div.data('question-id'))) return;
      closeStyleOtherModal(false);
      var qId = $div.data('question-id');
      var answer = String(questionAnswers[qId] || '').trim();
      var $buttons = $div.find('.single-choice-radio-button');
      if (!answer) {
        $buttons.removeClass('selected');
        return;
      }
      var isHiddenCatalog = getHiddenCatalogOptions(qId).indexOf(answer) !== -1;
      if (isHiddenCatalog) {
        $buttons.removeClass('selected');
        $buttons.filter(function() {
          return String($(this).data('value') || '').trim().toLowerCase() === 'other';
        }).addClass('selected');
      } else {
        $buttons.removeClass('selected');
        $buttons.filter(function() {
          return String($(this).data('value') || '') === answer;
        }).addClass('selected');
      }
    }

    function getBookingDeposit() {
      var minPrice = parseFloat(@json($tattoo->min_price ?? 0)) || 0;
      if (minimumDepositType === 'amount') {
        return roundCurrency(Math.min(minPrice, Math.max(0, minimumDepositAmount)));
      }
      var percentage = Math.max(0, minimumDepositAmount);
      return roundCurrency(minPrice * (percentage / 100));
    }

    function getDepositLabel() {
      return 'Artist Deposit';
    }

    function getBookingFee() {
      // A Bookpay studio's plan can set the fee: use the picked studio's fee when it has one.
      var studio = (typeof resolveSelectedStudio === 'function') ? resolveSelectedStudio() : null;
      if (studio && studio.client_fee !== undefined && studio.client_fee !== null && !isNaN(parseFloat(studio.client_fee))) {
        return roundCurrency(parseFloat(studio.client_fee));
      }
      return roundCurrency(bookingFeeClient);
    }

    // EU VAT on booking fee only — mirrors App\Support\EuVat (flat 24% for all EU countries)
    var euVatRate = 24;
    var euVatCountries = {
      AT: 'Austria', BE: 'Belgium', BG: 'Bulgaria', HR: 'Croatia', CY: 'Cyprus', CZ: 'Czechia',
      DK: 'Denmark', EE: 'Estonia', FI: 'Finland', FR: 'France', DE: 'Germany', GR: 'Greece',
      HU: 'Hungary', IE: 'Ireland', IT: 'Italy', LV: 'Latvia', LT: 'Lithuania', LU: 'Luxembourg',
      MT: 'Malta', NL: 'Netherlands', PL: 'Poland', PT: 'Portugal', RO: 'Romania', SK: 'Slovakia',
      SI: 'Slovenia', ES: 'Spain', SE: 'Sweden'
    };
    var euDialCodes = {
      '359': 'BG', '358': 'FI', '357': 'CY', '356': 'MT', '353': 'IE', '352': 'LU',
      '370': 'LT', '371': 'LV', '372': 'EE', '385': 'HR', '386': 'SI', '420': 'CZ', '421': 'SK',
      '30': 'GR', '31': 'NL', '32': 'BE', '33': 'FR', '34': 'ES', '36': 'HU', '39': 'IT',
      '40': 'RO', '43': 'AT', '45': 'DK', '46': 'SE', '48': 'PL', '49': 'DE', '351': 'PT'
    };

    function bookingPhone() {
      return (window.InkjinPhoneCountry && window.InkjinPhoneCountry.getFullPhone('bd')) || '';
    }

    function bookingPhoneIso() {
      return (window.InkjinPhoneCountry && window.InkjinPhoneCountry.getSelectedIso('bd')) || '';
    }

    function setBookingPhone(e164) {
      if (window.InkjinPhoneCountry) {
        window.InkjinPhoneCountry.setFullPhone('bd', e164 || '');
      }
    }

    function normalizeCheckoutPhone(phone) {
      var normalized = String(phone || '').trim().replace(/[\s\-().]/g, '').replace(/^00/, '+');
      return normalized;
    }

    function euCountryFromPhone(phone) {
      var normalized = normalizeCheckoutPhone(phone);
      if (!normalized || normalized.charAt(0) !== '+') return null;
      var digits = normalized.slice(1);
      if (!/^\d+$/.test(digits)) return null;
      var prefix3 = digits.slice(0, 3);
      var prefix2 = digits.slice(0, 2);
      if (euDialCodes[prefix3]) return euDialCodes[prefix3];
      if (euDialCodes[prefix2]) return euDialCodes[prefix2];
      return null;
    }

    function getBookingFeeVat() {
      var fee = getBookingFee();
      var country = euCountryFromPhone(bookingPhone());
      if (!country || !euVatCountries[country] || fee <= 0) {
        return { amount: 0, label: null, rate: 0, country: null, isEu: false };
      }
      var rate = euVatRate;
      var amount = roundCurrency(fee * (rate / 100));
      return {
        amount: amount,
        label: 'VAT on booking fee (' + rate + '%)',
        rate: rate,
        country: country,
        isEu: true
      };
    }

    function bookingFeeTooltipText(vatApplies) {
      var base = "Inkjin's fee for booking, payment processing, and platform support — separate from the artist's price for the tattoo.";
      if (vatApplies) {
        return base + ' VAT (' + euVatRate + '%) applies to this fee.';
      }
      return base;
    }

    function bookingFeeVatNoteText(vatApplies) {
      var base = "Your deposit is paid to the artist for the tattoo. No Inkjin fee comes out of it. Inkjin's booking fee, shown below, is a separate charge";
      if (vatApplies) {
        return base + ' and includes VAT (' + euVatRate + '%).';
      }
      return base + '.';
    }

    function formatConfWhenLabel(dateObj, timeLabel) {
      if (!(dateObj instanceof Date) || !timeLabel) return '—';
      return dateObj.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }) + ', ' + timeLabel;
    }

    function pad2(n) {
      return String(n).padStart(2, '0');
    }

    function gcalLocalStamp(d) {
      return d.getFullYear() + pad2(d.getMonth() + 1) + pad2(d.getDate()) + 'T' + pad2(d.getHours()) + pad2(d.getMinutes()) + '00';
    }

    function updateConfAddToCalendarLink() {
      var dateObj = null;
      var timeStr = '';
      var durationMins = getMainRequiredMinutes();
      if (consultationRequired) {
        if (consultationTiming === 'combined') {
          dateObj = ccConsultDate;
          timeStr = ccConsultTime;
          durationMins = tattooDurationMinutes + consultDurationMinutes;
        } else {
          dateObj = ccTattooDate;
          timeStr = ccTattooTime;
          durationMins = tattooDurationMinutes;
        }
      } else {
        dateObj = selectedDate;
        timeStr = selectedTime;
      }
      var $btn = $('#confAddToCalendar');
      if (!(dateObj instanceof Date) || !timeStr) {
        $btn.attr('href', '#').addClass('opacity-50 pointer-events-none');
        return;
      }
      var parts = String(timeStr).split(':');
      var h = parseInt(parts[0], 10) || 0;
      var m = parseInt(parts[1], 10) || 0;
      var start = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate(), h, m, 0);
      var end = new Date(start.getTime() + Math.max(15, durationMins || 60) * 60000);
      var studio = (typeof resolveSelectedStudio === 'function') ? resolveSelectedStudio() : null;
      var loc = [studio && studio.name, studio && studio.address].filter(Boolean).join(', ');
      var title = @json(($tattoo->title ?? 'Tattoo') . ' with ' . ($userDetail->publicDisplayName() ?? 'artist'));
      var url = 'https://calendar.google.com/calendar/render?action=TEMPLATE'
        + '&text=' + encodeURIComponent(title)
        + '&dates=' + gcalLocalStamp(start) + '/' + gcalLocalStamp(end)
        + '&details=' + encodeURIComponent('Booked via Inkjin. Booking ID: ' + ($('#confRef').text() || ''))
        + '&location=' + encodeURIComponent(loc || '');
      $btn.attr('href', url).removeClass('opacity-50 pointer-events-none');
    }

    function applyCalendarConfirmationSuccess(savedBooking, fallbackRef) {
      var ref = (savedBooking && savedBooking.booking_reference)
        || fallbackRef
        || '#INK-000000';
      $('#confRef').text(ref);
      var email = String(bookingConnectedEmail || $('#bdEmail').val() || '').trim();
      $('#confEmail').text(email || 'your email');
      var consentUrl = savedBooking && savedBooking.consent_url
        ? String(savedBooking.consent_url)
        : '';
      var bookingLink = (savedBooking && savedBooking.post_booking_login_url)
        ? savedBooking.post_booking_login_url
        : @json(route('login'));
      $('#viewMyBookingPostLoginLink').attr('href', bookingLink);
      if (consentUrl) {
        $('#confConsentLink').attr('href', consentUrl).removeClass('hidden opacity-50 pointer-events-none');
      } else {
        $('#confConsentLink').attr('href', bookingLink);
      }
      updateConfAddToCalendarLink();
    }

    function updateCheckoutReceiptNote(deposit, fee, tax) {
      var $note = $('#checkoutReceiptNote');
      if (!$note.length) return;
      var depositText = formatCurrency(deposit || 0);
      var feeAmt = Number(fee || 0);
      var taxAmt = Number(tax || 0);
      var html = "You'll receive a receipt from Inkjin on behalf of the artist for your <strong>" + depositText + '</strong> deposit';
      if (feeAmt > 0) {
        html += ', and a separate Inkjin invoice for the <strong>' + formatCurrency(feeAmt) + '</strong>';
        if (taxAmt > 0) {
          html += ' + <strong>' + formatCurrency(taxAmt) + '</strong> VAT';
        }
        html += ' booking fee';
      }
      html += '.';
      $note.html(html).removeClass('hidden');
    }

    function getSubtotalDueNow() {
      return roundCurrency(getBookingDeposit() + getBookingFee());
    }

    function getDueNow() {
      var vat = getBookingFeeVat();
      return roundCurrency(getSubtotalDueNow() + (vat.amount || 0));
    }

    function roundCurrency(amount) {
      return Math.round((Number(amount) || 0) * bookingCurrencyScale) / bookingCurrencyScale;
    }

    function toStripeAmount(amount) {
      return Math.round((Number(amount) || 0) * bookingCurrencyScale);
    }

    function formatCurrency(amount) {
      try {
        return new Intl.NumberFormat(undefined, {
          style: 'currency',
          currency: bookingCurrencyCode
        }).format(roundCurrency(amount));
      } catch (e) {
        return bookingCurrencySymbol + roundCurrency(amount).toFixed(bookingCurrencyDigits);
      }
    }

    function formatDateTimeLabel(dateObj, timeLabel) {
      if (!(dateObj instanceof Date) || !timeLabel) return '—';
      return dateObj.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ', ' + timeLabel;
    }

    function formatDurationLabel(minutes) {
      var mins = Math.max(0, parseInt(minutes || 0, 10) || 0);
      var hrs = Math.floor(mins / 60);
      var rem = mins % 60;
      if (hrs > 0 && rem > 0) return hrs + 'h ' + rem + 'm';
      if (hrs > 0) return hrs + 'h';
      return rem + 'm';
    }

    function getAnswerByKeywords(keywords) {
      var defs = Array.isArray(questionDefinitions) ? questionDefinitions : [];
      for (var i = 0; i < defs.length; i++) {
        var q = defs[i] || {};
        var title = String(q.title || '').toLowerCase();
        var subtitle = String(q.subtitle || '').toLowerCase();
        var matched = keywords.some(function(k) {
          return title.indexOf(k) !== -1 || subtitle.indexOf(k) !== -1;
        });
        if (matched) {
          var val = questionAnswers[q.id];
          var imageUrls = window.QuestionAnswerDisplay
            ? window.QuestionAnswerDisplay.imageUrlsFromAnswer(val, q.type)
            : [];
          // Skip uploads so placement/size never dump raw image URLs.
          if (String(q.type || '') === 'image' || imageUrls.length) {
            continue;
          }
          if (Array.isArray(val) && val.length) return val.join(', ');
          if (typeof val === 'string' && val.trim()) return val.trim();
          if (typeof val === 'number' || typeof val === 'boolean') return String(val);
        }
      }
      return '';
    }

    function isGreekClientPhone(phone) {
      var normalized = String(phone || '').trim().replace(/[\s\-().]/g, '').replace(/^00/, '+');
      if (/^\+30/.test(normalized)) return true;
      return /^30\d{10}$/.test(normalized);
    }

    function updateIrisTabVisibility() {
      if (!@json($artistSupportsIris ?? false)) {
        return;
      }
      var tabIris = document.getElementById('tabPayIris');
      if (!tabIris) {
        return;
      }
      var showIris = isGreekClientPhone(bookingPhone());
      tabIris.classList.toggle('hidden', !showIris);
      if (!showIris && tabIris.getAttribute('aria-selected') === 'true' && window.checkoutSetActivePayTab) {
        window.checkoutSetActivePayTab('card');
      }
    }
    window.updateIrisTabVisibility = updateIrisTabVisibility;

    function updatePaymentSummary() {
      var minPrice = parseFloat(@json($tattoo->min_price ?? 0)) || 0;
      var maxPrice = parseFloat(@json($tattoo->max_price ?? 0)) || 0;
      var deposit = getBookingDeposit();
      var fee = getBookingFee();
      var subtotal = getSubtotalDueNow();
      var vat = getBookingFeeVat();
      var total = getDueNow();
      var minBalance = Math.max(0, minPrice - deposit);
      var maxBalance = Math.max(0, maxPrice - deposit);
      var balanceLabel = formatCurrency(minBalance) + ' - ' + formatCurrency(maxBalance);
      var artistName = @json($userDetail->publicDisplayName());
      var selectedStudio = (typeof resolveSelectedStudio === 'function') ? resolveSelectedStudio() : null;
      var studioName = String((selectedStudio && selectedStudio.name) || @json($studioNamePlain) || 'Studio');
      var studioAddress = String((selectedStudio && selectedStudio.address) || '');

      var mainDateTime = '—';
      var confWhen = '—';
      var consultDateTime = '—';
      var durationLabel = formatDurationLabel(tattooDurationMinutes);

      if (consultationRequired) {
        if (ccConsultDate && ccConsultTime) {
          consultDateTime = formatDateTimeLabel(ccConsultDate, ccConsultTime);
        }

        if (consultationTiming === 'combined') {
          mainDateTime = consultDateTime;
          confWhen = (ccConsultDate && ccConsultTime) ? formatConfWhenLabel(ccConsultDate, ccConsultTime) : '—';
          durationLabel = formatDurationLabel(tattooDurationMinutes + consultDurationMinutes);
          $('#payDateTimeLabel').text('Date & Time');
          $('#payConsultRow').addClass('hidden');
        } else {
          mainDateTime = (ccTattooDate && ccTattooTime) ? formatDateTimeLabel(ccTattooDate, ccTattooTime) : '—';
          confWhen = (ccTattooDate && ccTattooTime) ? formatConfWhenLabel(ccTattooDate, ccTattooTime) : '—';
          durationLabel = formatDurationLabel(tattooDurationMinutes + consultDurationMinutes) + ' total';
          $('#payDateTimeLabel').text('Tattoo Date & Time');
          $('#payConsultDateTime').text(consultDateTime);
          $('#payConsultRow').removeClass('hidden');
        }
      } else {
        mainDateTime = (selectedDate && selectedTime) ? formatDateTimeLabel(selectedDate, selectedTime) : '—';
        confWhen = (selectedDate && selectedTime) ? formatConfWhenLabel(selectedDate, selectedTime) : '—';
        $('#payDateTimeLabel').text('Date & Time');
        $('#payConsultRow').addClass('hidden');
      }

      var placement = getAnswerByKeywords(['placement', 'body part', 'where']);
      var requestedSize = getAnswerByKeywords(['size', 'cm', 'inch']);
      var sizeLabel = requestedSize || @json($tattoo->sizeLabel());
      var locationLabel = studioAddress ? (studioName + ', ' + studioAddress) : studioName;

      $('#payDesign').text(@json($tattoo->title ?? '—'));
      $('#payArtist').text(artistName);
      $('#payDateTime').text(mainDateTime);
      $('#payDuration').text(durationLabel);
      $('#payPlacement').text(placement || 'To be confirmed');
      $('#paySize').text(sizeLabel);
      $('#payLocation').text(locationLabel || '—');
      $('#payPriceEstimate').text(formatCurrency(minPrice) + ' - ' + formatCurrency(maxPrice));
      $('#payDepositLabel').text(getDepositLabel());
      $('#payDeposit').text(formatCurrency(deposit));
      $('#payBookingFee').text(formatCurrency(fee));
      $('#paySubtotal').text(formatCurrency(subtotal));
      $('#paySubtotalRow').addClass('hidden');
      var vatApplies = vat.amount > 0;
      $('#payFeeVatNote').text(bookingFeeVatNoteText(vatApplies));
      $('#payBookingFeeTooltip').text(bookingFeeTooltipText(vatApplies));
      if (vatApplies && vat.label) {
        $('#payTaxLabel').text(vat.label);
        $('#payTax').text(formatCurrency(vat.amount));
        $('#payTaxRow').removeClass('hidden');
      } else {
        $('#payTaxRow').addClass('hidden');
      }
      $('#payTotal').text(formatCurrency(total));
      $('#payBalance').text(balanceLabel);
      $('#btnPayTotalAmount').text(formatCurrency(total));
      updateCheckoutReceiptNote(deposit, fee, vat.amount || 0);
      if (typeof window.checkoutUpdateWalletAmounts === 'function') {
        window.checkoutUpdateWalletAmounts();
      }
      if (typeof window.checkoutUpdateKlarnaAmount === 'function') {
        window.checkoutUpdateKlarnaAmount();
      }
      $('#confDesign').text(@json($tattoo->title ?? '—'));
      $('#confDateTime').text(confWhen);
      $('#confWhere').text(locationLabel || '—');
      $('#confPaidNow').text(formatCurrency(total));
      var confEmail = String(bookingConnectedEmail || $('#bdEmail').val() || '').trim();
      if (confEmail) $('#confEmail').text(confEmail);
      $('#payManagedArtist, #confManagedArtist').text(artistName);
      updateConfAddToCalendarLink();

      if (consultationRequired) {
        if (consultationTiming === 'separate') {
          $('#confDateTimeLabel').text('When');
          $('#confConsultDateTime').text(
            (ccConsultDate && ccConsultTime) ? formatConfWhenLabel(ccConsultDate, ccConsultTime) : consultDateTime
          );
          $('#confConsultRow').removeClass('hidden');
        } else {
          $('#confDateTimeLabel').text('When');
          $('#confConsultRow').addClass('hidden');
        }
      } else {
        $('#confDateTimeLabel').text('When');
        $('#confConsultRow').addClass('hidden');
      }
    }

    function mountStripeElements() {
      if (!stripePublishableKey || isStripeMounted || typeof Stripe === 'undefined') return;

      stripe = Stripe(stripePublishableKey);
      stripeElements = stripe.elements();
      var baseStyle = {
        base: {
          color: '#1c1b21',
          fontFamily: 'Plus Jakarta Sans, system-ui, sans-serif',
          fontSize: '14px',
          '::placeholder': { color: '#7a7583' }
        },
        invalid: { color: '#ba1a1a' }
      };

      stripeCardNumber = stripeElements.create('cardNumber', { style: baseStyle });
      stripeCardExpiry = stripeElements.create('cardExpiry', { style: baseStyle });
      stripeCardCvc = stripeElements.create('cardCvc', { style: baseStyle });

      stripeCardNumber.mount('#stripeCardNumber');
      stripeCardExpiry.mount('#stripeCardExpiry');
      stripeCardCvc.mount('#stripeCardCvc');
      isStripeMounted = true;

      stripeCardNumber.on('change', function(event) {
        stripeCardComplete.number = !!event.complete;
        highlightCardBrand(event.brand || '');
        if (event.error) $('#formError').removeClass('hidden').text(event.error.message);
        else $('#formError').addClass('hidden').text('');
        checkPayReady();
      });
      stripeCardExpiry.on('change', function(event) {
        stripeCardComplete.expiry = !!event.complete;
        if (event.error) $('#formError').removeClass('hidden').text(event.error.message);
        else $('#formError').addClass('hidden').text('');
        checkPayReady();
      });
      stripeCardCvc.on('change', function(event) {
        stripeCardComplete.cvc = !!event.complete;
        if (event.error) $('#formError').removeClass('hidden').text(event.error.message);
        else $('#formError').addClass('hidden').text('');
        checkPayReady();
      });
    }

    function highlightCardBrand(brand) {
      $('#iconVisa, #iconMC, #iconAmex').removeClass('active');
      if (brand === 'visa') $('#iconVisa').addClass('active');
      if (brand === 'mastercard') $('#iconMC').addClass('active');
      if (brand === 'amex') $('#iconAmex').addClass('active');
    }

    function isPaymentCardReady() {
      return !!(stripeCardComplete.number && stripeCardComplete.expiry && stripeCardComplete.cvc);
    }

    function checkPayReady() {
      var agreed = $('#agreePolicy').is(':checked');
      var hasCardName = String($('#inputCardName').val() || '').trim().length > 1;
      var ready = agreed && hasCardName && isPaymentCardReady();
      $('#btnConfirmPay').prop('disabled', !ready);
    }
    window.checkPayReady = checkPayReady;

    function toggleCancellationPolicy() {
      var $content = $('#cancellationPolicyContent');
      var $arrow = $('#cancPolicyArrow');
      var isOpen = !$content.hasClass('hidden');
      if (isOpen) {
        $content.addClass('hidden');
        $arrow.css('transform', 'rotate(0deg)');
      } else {
        $content.removeClass('hidden');
        $arrow.css('transform', 'rotate(180deg)');
      }
    }
    window.toggleCancellationPolicy = toggleCancellationPolicy;

    function expandCancellationPolicy() {
      if ($('#cancellationPolicyContent').hasClass('hidden')) {
        toggleCancellationPolicy();
      }
      var el = document.getElementById('cancellationPolicySection');
      if (el) el.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
    window.expandCancellationPolicy = expandCancellationPolicy;

    async function createBookingPaymentIntent() {
      var response = await fetch(bookpayUrl('/api/public/create-booking-payment-intent'), {
        method: 'POST',
        credentials: 'include',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({
          artist_username: bookingArtistUsername,
          tattoo_slug: bookingTattooSlug,
          // the studio picked: a Bookpay studio's plan can set the booking fee
          studio_id: (typeof selectedStudioId === 'function') ? selectedStudioId() : null,
          guest_spot_id: guestSpotId || null,
          cardholder_name: String($('#inputCardName').val() || '').trim(),
          phone: bookingPhone()
        })
      });
      var data = await response.json();
      if (!response.ok || !data || !data.client_secret) {
        throw new Error((data && data.message) || 'Unable to initialize payment.');
      }
      return data.client_secret;
    }

    function formatDateToIso(dateObj) {
      if (!(dateObj instanceof Date)) return '';
      return formatYmdFromParts(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
    }

    function buildStructuredQuestionAnswers() {
      var defs = Array.isArray(questionDefinitions) ? questionDefinitions : [];
      var output = {};
      defs.forEach(function(q) {
        if (!q || typeof q.id === 'undefined' || q.id === null) return;
        var qId = String(q.id);
        var rawAnswer = questionAnswers[q.id];
        var answer = rawAnswer;
        if (typeof answer === 'string') answer = answer.trim();
        if (answer === undefined || answer === null || answer === '') return;
        if (Array.isArray(answer) && answer.length === 0) return;
        var entry = {
          id: q.id,
          question: String(q.title || ''),
          type: String(q.type || 'input'),
          answer: answer,
        };
        if (String(q.type || '') === 'studio' || String(q.id) === '__studio__') {
          var sid = parseInt(questionAnswers.__studio_id__ || 0, 10) || 0;
          if (sid > 0) entry.studio_id = sid;
        }
        output[qId] = entry;
      });
      return output;
    }

    function buildBookingPayload() {
      var isConsultRequired = !!consultationRequired;
      var timing = consultationTiming === 'separate' ? 'separate' : 'combined';
      var payload = {
        email: String(bookingConnectedEmail || $('#bdEmail').val() || '').trim(),
        phone: bookingPhone(),
        name: String($('#bdName').val() || '').trim(),
        studio_id: (typeof selectedStudioId === 'function') ? selectedStudioId() : null,
        guest_spot_id: guestSpotId || null,
        consultation_required: isConsultRequired,
        consultation_timing: timing,
        consult_duration_minutes: parseInt(consultDurationMinutes || 30, 10) || 30,
        tattoo_duration_minutes: parseInt(tattooDurationMinutes || 120, 10) || 120,
        questions_answers: buildStructuredQuestionAnswers(),
        referral_source: String($('#bd_referral_source').val() || '').trim(),
        notes: [
          getAnswerByKeywords(['placement', 'body part', 'where']),
          getAnswerByKeywords(['size', 'cm', 'inch'])
        ].filter(Boolean).join(' | ')
      };

      if (isConsultRequired) {
        payload.consultation_type = ccConsultType ? String(ccConsultType) : null;
        if (timing === 'separate') {
          payload.consultation_date = formatDateToIso(ccConsultDate);
          payload.consultation_time = String(ccConsultTime || '');
          payload.tattoo_date = formatDateToIso(ccTattooDate);
          payload.tattoo_time = String(ccTattooTime || '');
        } else {
          payload.date = formatDateToIso(ccConsultDate);
          payload.time = String(ccConsultTime || '');
        }
      } else {
        payload.date = formatDateToIso(selectedDate);
        payload.time = String(selectedTime || '');
      }

      return payload;
    }

    async function persistBookingRecord(paymentIntentId, bookingPayloadOverride) {
      var response = await fetch(bookpayUrl('/api/public/confirm-booking-payment'), {
        method: 'POST',
        credentials: 'include',
        headers: {
          'Accept': 'application/json',
          'Content-Type': 'application/json',
          'X-CSRF-TOKEN': csrfToken
        },
        body: JSON.stringify({
          artist_username: bookingArtistUsername,
          tattoo_slug: bookingTattooSlug,
          payment_intent_id: paymentIntentId,
          booking_payload: bookingPayloadOverride || buildBookingPayload()
        })
      });
      var data = await response.json();
      if (!response.ok || !data || !data.saved) {
        throw new Error((data && data.message) || 'Payment succeeded but booking could not be saved.');
      }
      return data;
    }

    async function uploadQuestionImage(file, questionId, progressCb) {
      var formData = new FormData();
      if (window.QuestionImageField && typeof window.QuestionImageField.appendImageToFormData === 'function') {
        window.QuestionImageField.appendImageToFormData(formData, file);
      } else {
        formData.append('image', file, (file && file.name) || 'upload.jpg');
      }
      formData.append('question_id', String(questionId || ''));
      formData.append('artist_username', bookingArtistUsername);
      formData.append('tattoo_slug', bookingTattooSlug);

      return await new Promise(function(resolve, reject) {
        var xhr = new XMLHttpRequest();
        xhr.open('POST', bookpayUrl('/api/public/upload-booking-question-image'));
        xhr.withCredentials = true;
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.setRequestHeader('X-CSRF-TOKEN', csrfToken);
        if (xhr.upload && typeof progressCb === 'function') {
          xhr.upload.addEventListener('progress', function(e) {
            if (e.lengthComputable) progressCb(Math.round((e.loaded / e.total) * 100));
          });
        }
        xhr.onload = function() {
          try {
            var data = xhr.responseText ? JSON.parse(xhr.responseText) : null;
            if (xhr.status >= 200 && xhr.status < 300 && data && data.success && data.file_url) {
              resolve(data.file_url);
            } else {
              var msg = (window.QuestionImageField && window.QuestionImageField.parseUploadXhrError)
                ? window.QuestionImageField.parseUploadXhrError(xhr)
                : ((data && data.message) || 'Unable to upload image.');
              reject(new Error(msg));
            }
          } catch(e) {
            var fallback = (window.QuestionImageField && window.QuestionImageField.parseUploadXhrError)
              ? window.QuestionImageField.parseUploadXhrError(xhr)
              : 'Unable to upload image.';
            reject(new Error(fallback));
          }
        };
        xhr.onerror = function() { reject(new Error('Network error during upload.')); };
        xhr.send(formData);
      });
    }

    if (window.QuestionImageField) {
      window.QuestionImageField.setUploadHandler(uploadQuestionImage);
    }

    $(document).on('qimages:updated', '.q-image-upload', function(_event, questionId, urls) {
      if (!questionId) return;
      questionAnswers[questionId] = Array.isArray(urls) ? urls.slice() : [];
    });

    async function confirmBooking() {
      $('#formError').addClass('hidden').text('');
      if (!$('#paymentManagedMode').hasClass('hidden')) {
        goToStep(5);
        $('#processingView').addClass('hidden');
        $('#confirmationCalendar').addClass('hidden');
        $('#confirmationManaged').removeClass('hidden');
        return;
      }
      if (!$('#agreePolicy').is(':checked')) {
        $('#formError').removeClass('hidden').text('Please accept the cancellation policy and terms.');
        return;
      }
      var cardholderName = String($('#inputCardName').val() || '').trim();
      if (!cardholderName) {
        $('#formError').removeClass('hidden').text('Please enter cardholder name.');
        return;
      }
      if (!isPaymentCardReady()) {
        $('#formError').removeClass('hidden').text('Please complete card details.');
        return;
      }

      $('#btnConfirmPay').prop('disabled', true).text('Processing...');
      goToStep(5);
      $('#processingView').removeClass('hidden');
      $('#confirmationCalendar, #confirmationManaged').addClass('hidden');
      $('#processingText').text('Processing your payment...');

      try {
        var clientSecret = await createBookingPaymentIntent();
        var confirmResult = await stripe.confirmCardPayment(clientSecret, {
          payment_method: {
            card: stripeCardNumber,
            billing_details: { name: cardholderName }
          }
        });
        if (confirmResult.error) {
          throw new Error(confirmResult.error.message || 'Payment failed.');
        }
        if (!confirmResult.paymentIntent || confirmResult.paymentIntent.status !== 'succeeded') {
          throw new Error('Payment was not completed. Please try again.');
        }

        var savedBooking = await persistBookingRecord(confirmResult.paymentIntent.id);
        applyCalendarConfirmationSuccess(
          savedBooking,
          '#INK-' + String(confirmResult.paymentIntent.id || '').replace('pi_', '').slice(-6).toUpperCase()
        );
        $('#processingView').addClass('hidden');
        $('#confirmationCalendar').removeClass('hidden');
      } catch (error) {
        goToStep(4);
        $('#formError').removeClass('hidden').text(error.message || 'Payment failed. Please try again.');
      } finally {
        $('#btnConfirmPay').prop('disabled', false).html('Confirm & Pay <span id="btnPayTotalAmount">' + formatCurrency(getDueNow()) + '</span>');
        checkPayReady();
      }
    }
    window.confirmBooking = confirmBooking;

    function renderQuestions() {
      var html = '';

      questionDefinitions.forEach(function(q, idx) {
        var isFirst = idx === 0;
        var isLast = idx === questionDefinitions.length - 1;
        var body = '';

        if (q.type === 'studio') {
          var studioList = (q.studio_options && q.studio_options.length)
            ? q.studio_options
            : (q.options || []).map(function(name) { return { name: name, address: '' }; });
          body = '<div class="stpick" role="radiogroup" aria-label="Studio">' + studioList.map(function(o) {
            var name = typeof o === 'string' ? o : String(o.name || '');
            var label = typeof o === 'string' ? o : String(o.label || o.name || '');
            var addr = typeof o === 'string' ? '' : String(o.address || '');
            var sid = (typeof o === 'object' && o && o.id != null) ? String(o.id) : '';
            return '<button type="button" class="stc single-choice-radio-button" data-value="' + escapeHtml(label) + '"' + (sid ? ' data-studio-id="' + escapeHtml(sid) + '"' : '') + ' aria-pressed="false">' +
              '<span class="material-symbols-outlined stc-ico">location_on</span>' +
              '<span class="stc-txt"><b>' + escapeHtml(name) + '</b>' + (addr ? '<small>' + escapeHtml(addr) + '</small>' : '') + '</span>' +
              '<span class="material-symbols-outlined stc-ck">check_circle</span></button>';
          }).join('') + '</div>';
        } else if (q.type === 'radio' || q.type === 'style' || q.type === 'placement' || q.type === 'sizes') {
          var radioButtons = q.options.map(function(opt) {
            var isOther = String(opt || '').trim().toLowerCase() === 'other';
            var optionClass = (isCatalogChoiceQuestion(q.id) && isOther) ? ' option-other' : '';
            return '<button type="button" class="single-choice-radio-button' + optionClass + '" data-value="' + escapeHtml(opt) + '">' + escapeHtml(opt) + '</button>';
          }).join('');
          body = '<div class="flex flex-wrap gap-2 single-choice-group">' + radioButtons + '</div>';
        } else if (q.type === 'select') {
          var selectOptions = '<option value="">Choose an option</option>' + q.options.map(function(opt) {
            return '<option value="' + escapeHtml(opt) + '">' + escapeHtml(opt) + '</option>';
          }).join('');
          body = '<select class="w-full js-select2-question" data-question-id="' + q.id + '">' + selectOptions + '</select>';
        } else if (q.type === 'input') {
          body = '<input type="text" placeholder="' + escapeHtml(q.placeholder) + '" data-question-id="' + q.id + '" class="js-question-input w-full border border-outline-variant/30 bg-white rounded-2xl px-6 py-4 text-lg text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30">';
        } else if (q.type === 'textarea') {
          body = '<textarea rows="4" placeholder="' + escapeHtml(q.placeholder) + '" data-question-id="' + q.id + '" class="js-question-input w-full border border-outline-variant/30 bg-white rounded-2xl px-6 py-4 text-lg text-on-surface focus:outline-none focus:ring-2 focus:ring-primary/30 resize-none"></textarea>';
        } else if (q.type === 'image') {
          body = window.QuestionImageField.buildHtml(q.id);
        } else if (q.type === 'toggle') {
          body = '<label class="q-toggle-row"><span class="q-toggle-control"><input type="checkbox" data-question-id="' + q.id + '" class="q-toggle-input js-question-toggle"><span class="q-toggle-ui"></span></span><span class="q-toggle-label">' + escapeHtml(q.subtitle) + '</span></label>';
        }

        var navButton = isLast
          ? '<button class="js-continue-scheduling inline-flex items-center gap-2 px-6 py-3 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors">Continue to schedule <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button>'
          : '<button class="js-next-question inline-flex items-center gap-2 px-6 py-3 bg-primary text-on-primary rounded-full font-bold text-sm hover:bg-primary-container transition-colors">Next <span class="material-symbols-outlined text-[18px]">arrow_forward</span></button>';
        var backHtml = isFirst
          ? '<a class="q-back" href="' + escapeHtml(designDetailUrl) + '"><span class="material-symbols-outlined ms">arrow_back</span>Back to design</a>'
          : '<button type="button" class="q-back js-prev-question"><span class="material-symbols-outlined ms">arrow_back</span>Back</button>';

        html +=
          '<div class="question-div' + (isFirst ? ' active' : '') + '" data-q="' + idx + '" data-question-id="' + q.id + '" data-question-type="' + q.type + '" data-required="' + (q.required ? '1' : '0') + '">' +
            '<div class="w-full max-w-xl mx-auto">' +
              backHtml +
              '<div><span class="chip0 question-kicker">Question ' + (idx + 1) + ' of ' + questionDefinitions.length + '</span></div>' +
              '<h2 class="text-2xl sm:text-3xl font-bold text-on-surface mb-2">' + escapeHtml(q.title) + '</h2>' +
              '<p class="text-on-surface-variant mb-6">' + escapeHtml(q.subtitle) + (q.required ? ' <span class="text-error">*</span>' : ' <span style="color:#9C92A3">(optional)</span>') + '</p>' +
              body +
              '<div class="err-t hidden js-question-error"><span class="material-symbols-outlined ms">error</span><span class="js-question-error-text"></span></div>' +
              '<div class="flex items-center justify-end mt-6">' + navButton + '</div>' +
            '</div>' +
          '</div>';
      });

      $('#questionsMount').html(html);
      if (window.QuestionImageField) {
        window.QuestionImageField.initIn($('#questionsMount'));
      }
    }

    function getCurrentQuestionDiv() {
      return $('div.question-div.active[data-q]');
    }

    function questionErrorMessage(qType) {
      if (qType === 'image') return 'Add at least one photo.';
      if (qType === 'input' || qType === 'textarea') return 'Please answer this question.';
      return 'Pick an answer to continue.';
    }

    function clearQuestionError($question) {
      if (!$question || !$question.length) return;
      $question.find('.js-question-error').addClass('hidden');
      $question.find('.js-question-input,.js-select2-question').removeClass('err');
    }

    function validateActiveQuestion() {
      var $active = getCurrentQuestionDiv();
      if (!$active.length) return true;

      var isRequired = String($active.data('required')) === '1';
      if (!isRequired) {
        clearQuestionError($active);
        return true;
      }

      var qType = String($active.data('question-type') || '');
      var qId = $active.data('question-id');
      var hasValue = false;

      if (qType === 'radio' || qType === 'style' || qType === 'placement' || qType === 'sizes' || qType === 'studio') {
        var $selected = $active.find('.single-choice-radio-button.selected');
        hasValue = $selected.length > 0;
        if (hasValue && isCatalogChoiceQuestion(qId)) {
          var selectedVal = String($selected.data('value') || '').trim().toLowerCase();
          if (selectedVal === 'other') {
            var pickedCatalog = String(questionAnswers[qId] || '').trim();
            hasValue = pickedCatalog !== '' && pickedCatalog.toLowerCase() !== 'other';
          }
        }
      } else if (qType === 'select') {
        hasValue = !!String($active.find('.js-select2-question').val() || '').trim();
      } else if (qType === 'input' || qType === 'textarea') {
        hasValue = !!String($active.find('.js-question-input').val() || '').trim();
      } else if (qType === 'image') {
        var imageAnswer = questionAnswers[qId];
        hasValue = Array.isArray(imageAnswer) ? imageAnswer.length > 0 : !!String(imageAnswer || '').trim();
      } else if (qType === 'toggle') {
        hasValue = $active.find('.js-question-toggle').is(':checked');
      } else {
        hasValue = !!questionAnswers[qId];
      }

      var $err = $active.find('.js-question-error');
      $active.find('.js-question-input,.js-select2-question').toggleClass('err', !hasValue && (qType === 'input' || qType === 'textarea' || qType === 'select'));
      if (hasValue) {
        $err.addClass('hidden');
      } else {
        $err.find('.js-question-error-text').text(questionErrorMessage(qType));
        $err.removeClass('hidden');
      }
      return hasValue;
    }

    function goToStep(step) {
      if (step === 3 && currentStep === 2 && consultationRequired && !ccConsultType) {
        $('#ccConsultTypeError').removeClass('hidden');
        var typeSection = document.getElementById('ccTypeSection');
        if (typeSection) typeSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
        return;
      }

      currentStep = step;
      $('.step-panel').removeClass('active');

      if (step === 1) {
        $('#stepQuestions').addClass('active');
        if (typeof restoreQuestionAnswersToDom === 'function') {
          restoreQuestionAnswersToDom();
        }
        if (typeof showQuestion === 'function' && $('div.question-div[data-q]').length) {
          showQuestion(0);
        }
      }
      if (step === 2) {
        updateStudioLocationUi();
        // Drop date/time if no longer valid for the selected studio.
        if (selectedDate) {
          var keepSlots = getSlotsForDate(selectedDate, getMainRequiredMinutes());
          if (!keepSlots.length) {
            selectedDate = null;
            selectedTime = null;
          } else if (selectedTime && !keepSlots.some(function(s) { return s.time === selectedTime; })) {
            selectedTime = null;
          }
        }
        if (ccConsultDate) {
          var keepConsult = getSlotsForDate(ccConsultDate, getConsultSelectionRequiredMinutes());
          if (!keepConsult.length) {
            ccConsultDate = null;
            ccConsultTime = null;
          } else if (ccConsultTime && !keepConsult.some(function(s) { return s.time === ccConsultTime; })) {
            ccConsultTime = null;
          }
        }
        focusSchedulingCalendarOnFirstAvailableMonth();
        if (consultationRequired) {
          $('#step2CalendarConsult').addClass('active');
          if (consultationTiming === 'combined') {
            $('#ccTattooSection, #ccTattooChip, #ccBottomSummary').addClass('hidden');
          }
          renderCcConsultCal();
      } else {
          $('#step2Calendar').addClass('active');
          renderMainCal();
          if (selectedDate) showMainTimeSlots();
          else $('#confirmBar').addClass('hidden');
        }
      }
      if (step === 3) $('#stepRegister').addClass('active');
      if (step === 4) {
        $('#stepPayment').addClass('active');
        clearBookingDraftSession();
        updatePaymentSummary();
        updateIrisTabVisibility();
        if (typeof window.checkoutBootstrapStripeWallets === 'function') {
          window.checkoutBootstrapStripeWallets();
        }
      }
      if (step === 5) {
        $('#stepConfirmation').addClass('active');
        clearBookingDraftSession();
      }
      updateProgressDots();
      if (step < 4) {
        saveBookingDraftToSession();
      }
    }
    window.goToStep = goToStep;

    function updateProgressDots() {
      document.querySelectorAll('.progress-step').forEach(function(el) {
        var stepNum = parseInt(el.getAttribute('data-step') || '0', 10);
        el.classList.remove('active', 'completed');
        if (stepNum === currentStep) {
          el.classList.add('active');
        } else if (stepNum < currentStep) {
          el.classList.add('completed');
        }
      });
      document.querySelectorAll('.progress-line').forEach(function(el) {
        var lineNum = parseInt(el.getAttribute('data-line') || '0', 10);
        el.classList.toggle('completed', lineNum < currentStep);
      });
    }

    var monthNames = ['January','February','March','April','May','June','July','August','September','October','November','December'];
    var today = new Date();
    var todayStart = new Date(today.getFullYear(), today.getMonth(), today.getDate(), 0, 0, 0, 0);
    var calYear = today.getFullYear();
    var calMonth = today.getMonth();
    var selectedDate = null;
    var selectedTime = null;

    var artistAvailabilitySchedule = @json($artistAvailabilitySchedule ?? []);
    var artistLocationOverrides = @json($artistLocationOverrides ?? []);
    var artistTimezone = @json($artistTimezone ?? 'UTC');
    var artistBlockedPeriods = @json($artistBlockedPeriods ?? []);
    var artistBusyIntervalsByDate = @json($artistBusyIntervalsByDate ?? []);
    var tattooDurationMinutes = parseInt(@json($tattooDurationMinutes ?? 120), 10) || 120;
    var artistConsultationSettings = @json($artistConsultationSettings ?? null) || {};
    var consultationRequired = !!artistConsultationSettings.required;
    var consultationTiming = String(artistConsultationSettings.timing || 'combined').trim().toLowerCase();
    if (consultationTiming !== 'separate' && consultationTiming !== 'combined') {
      consultationTiming = 'combined';
    }
    var consultationSessionType = String(artistConsultationSettings.session_type || 'both').trim().toLowerCase();
    if (consultationSessionType !== 'online' && consultationSessionType !== 'physical' && consultationSessionType !== 'both') {
      consultationSessionType = 'both';
    }
    var requireConsultGap = !!artistConsultationSettings.require_gap;
    // Gap is handled as day-based for separate consultation flow.
    var consultGapValue = parseInt(artistConsultationSettings.gap_value || 0, 10) || 0;
    var consultGapUnit = 'days';
    var consultDurationMinutes = parseInt(artistConsultationSettings.session_duration_minutes || 30, 10) || 30;
    var weekdayKeys = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'];
    var ccConsultDate = null;
    var ccConsultTime = null;
    var ccTattooDate = null;
    var ccTattooTime = null;
    var ccConsultType = null;
    var ccCalYear = today.getFullYear();
    var ccCalMonth = today.getMonth();
    var ccTatCalYear = today.getFullYear();
    var ccTatCalMonth = today.getMonth();

    function parseIsoDateToLocal(ymd) {
      if (!ymd || typeof ymd !== 'string') return null;
      var parts = ymd.split('-');
      if (parts.length !== 3) return null;
      var y = parseInt(parts[0], 10);
      var m = parseInt(parts[1], 10) - 1;
      var d = parseInt(parts[2], 10);
      if (isNaN(y) || isNaN(m) || isNaN(d)) return null;
      return new Date(y, m, d, 0, 0, 0, 0);
    }

    var vivaRestorePayload = @json($vivaRestore ?? null);

    function applyBookingPayloadFromRestore(payload) {
      if (!payload || typeof payload !== 'object') return;

      var structuredAnswers = payload.questions_answers || {};
      Object.keys(structuredAnswers).forEach(function(key) {
        var entry = structuredAnswers[key];
        if (!entry || entry.id == null || entry.answer == null) return;
        questionAnswers[entry.id] = entry.answer;
      });

      var email = String(payload.email || '').trim();
      var phone = String(payload.phone || '').trim();
      var name = String(payload.name || '').trim();
      bookingConnectedEmail = email;
      bookingConnectedName = name;
      bookingOtpVerified = true;
      $('#bdEmail').val(email);
      setBookingPhone(phone);
      $('#bdName').val(name);
      $('#bdOtpEmail').val(email);

      if (payload.consultation_required) {
        consultationTiming = payload.consultation_timing === 'separate' ? 'separate' : 'combined';
        ccConsultType = payload.consultation_type ? String(payload.consultation_type) : (ccConsultType || 'video');
        if (consultationTiming === 'separate') {
          ccConsultDate = parseIsoDateToLocal(payload.consultation_date);
          ccConsultTime = payload.consultation_time ? String(payload.consultation_time) : null;
          ccTattooDate = parseIsoDateToLocal(payload.tattoo_date);
          ccTattooTime = payload.tattoo_time ? String(payload.tattoo_time) : null;
          if (ccConsultDate) {
            ccCalYear = ccConsultDate.getFullYear();
            ccCalMonth = ccConsultDate.getMonth();
          }
          if (ccTattooDate) {
            ccTatCalYear = ccTattooDate.getFullYear();
            ccTatCalMonth = ccTattooDate.getMonth();
          }
        } else {
          ccConsultDate = parseIsoDateToLocal(payload.date);
          ccConsultTime = payload.time ? String(payload.time) : null;
          if (ccConsultDate) {
            ccCalYear = ccConsultDate.getFullYear();
            ccCalMonth = ccConsultDate.getMonth();
          }
        }
      } else {
        selectedDate = parseIsoDateToLocal(payload.date);
        selectedTime = payload.time ? String(payload.time) : null;
        if (selectedDate) {
          calYear = selectedDate.getFullYear();
          calMonth = selectedDate.getMonth();
        }
      }
    }

    var BOOKING_DRAFT_VERSION = 1;
    var bookingDraftSaveTimer = null;

    function bookingDraftStorageKey() {
      return 'inkjin_book_draft:' + bookingArtistUsername + ':' + bookingTattooSlug;
    }

    function serializeDraftDate(dateObj) {
      return dateObj instanceof Date ? formatDateToIso(dateObj) : null;
    }

    function clearBookingDraftSession() {
      try {
        sessionStorage.removeItem(bookingDraftStorageKey());
      } catch (e) {
        // Ignore storage errors.
      }
    }
    window.clearBookingDraftSession = clearBookingDraftSession;

    function collectBookingDraftState() {
      if (currentStep >= 4 || vivaRestorePayload) return null;

      return {
        v: BOOKING_DRAFT_VERSION,
        artist: bookingArtistUsername,
        slug: bookingTattooSlug,
        savedAt: Date.now(),
        currentStep: currentStep,
        currentQuestionIndex: currentQuestionIndex,
        currentRegIndex: currentRegIndex,
        questionAnswers: questionAnswers,
        bookingOtpVerified: bookingOtpVerified,
        bookingConnectedEmail: bookingConnectedEmail,
        bookingConnectedName: bookingConnectedName,
        bdName: String($('#bdName').val() || '').trim(),
        bdEmail: String($('#bdEmail').val() || '').trim(),
        bdPhone: bookingPhone(),
        bdPhoneCountry: bookingPhoneIso(),
        bdOtpEmail: String($('#bdOtpEmail').val() || '').trim(),
        selectedDate: serializeDraftDate(selectedDate),
        selectedTime: selectedTime ? String(selectedTime) : null,
        calYear: calYear,
        calMonth: calMonth,
        ccConsultDate: serializeDraftDate(ccConsultDate),
        ccConsultTime: ccConsultTime ? String(ccConsultTime) : null,
        ccTattooDate: serializeDraftDate(ccTattooDate),
        ccTattooTime: ccTattooTime ? String(ccTattooTime) : null,
        ccConsultType: ccConsultType ? String(ccConsultType) : null,
        ccCalYear: ccCalYear,
        ccCalMonth: ccCalMonth,
        ccTatCalYear: ccTatCalYear,
        ccTatCalMonth: ccTatCalMonth,
      };
    }

    function saveBookingDraftToSession() {
      if (currentStep >= 4 || vivaRestorePayload) return;

      var state = collectBookingDraftState();
      if (!state) return;

      try {
        sessionStorage.setItem(bookingDraftStorageKey(), JSON.stringify(state));
      } catch (e) {
        // Ignore quota / private mode errors.
      }
    }

    function scheduleBookingDraftSave() {
      if (currentStep >= 4 || vivaRestorePayload) return;
      if (bookingDraftSaveTimer) clearTimeout(bookingDraftSaveTimer);
      bookingDraftSaveTimer = setTimeout(saveBookingDraftToSession, 250);
    }

    function restoreQuestionAnswersToDom() {
      questionDefinitions.forEach(function(q) {
        if (!q || q.id == null) return;
        var answer = questionAnswers[q.id];
        if (answer === undefined || answer === null || answer === '') return;

        var $panel = $('div.question-div[data-question-id="' + q.id + '"]');
        if (!$panel.length) return;

        if (q.type === 'radio' || q.type === 'style' || q.type === 'placement' || q.type === 'sizes' || q.type === 'studio') {
          $panel.find('.single-choice-radio-button').each(function() {
            var on = String($(this).data('value')) === String(answer);
            $(this).toggleClass('selected', on).attr('aria-pressed', on ? 'true' : 'false');
          });
          restoreStyleQuestionUi($panel);
        } else if (q.type === 'select') {
          $panel.find('.js-select2-question').val(String(answer)).trigger('change');
        } else if (q.type === 'input' || q.type === 'textarea') {
          $panel.find('.js-question-input').val(String(answer));
        } else if (q.type === 'toggle') {
          $panel.find('.js-question-toggle').prop('checked', !!answer);
        } else if (q.type === 'image' && window.QuestionImageField) {
          var $zone = $panel.find('.q-image-upload');
          if ($zone.length) {
            window.QuestionImageField.setUrls($zone, Array.isArray(answer) ? answer : []);
          }
        }
      });
    }

    function restoreSchedulingUiAfterDraft() {
      if (currentStep !== 2) return;

      if (!consultationRequired) {
        renderMainCal();
        if (selectedDate) {
          showMainTimeSlots();
          if (selectedTime) {
            var $slot = $('#timeSlots .time-slot-card[data-time="' + selectedTime + '"]');
            $slot.addClass('selected');
            $slot.closest('.time-slot-wrap').addClass('selected');
            $('#confirmBarText').text(selectedDate.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }) + ' at ' + selectedTime);
            $('#confirmBar').removeClass('hidden');
          }
        }
        return;
      }

      if (ccConsultType) {
        var $card = $('#ccConsultTypeCards .consult-type-card[data-type="' + ccConsultType + '"]');
        $('#ccConsultTypeCards .consult-type-card').removeClass('selected');
        $card.addClass('selected');
        $('#ccConsultSection').removeClass('hidden');
        if (consultationTiming === 'separate') {
          $('#ccTattooSection').toggleClass('hidden', !(ccConsultDate && ccConsultTime));
        }
      }

      renderCcConsultCal();
      if (ccConsultDate && ccConsultTime) {
        showCcConsultSlots();
        $('.js-cc-consult-slot[data-time="' + ccConsultTime + '"]').addClass('selected');
        $('#ccConsultChip').removeClass('hidden');
        $('#ccConsultChipText').text('📹 Consultation: ' + ccConsultDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccConsultTime);

        if (consultationTiming === 'separate') {
          $('#ccTattooSection').removeClass('hidden');
          renderCcTattooCal();
          if (ccTattooDate && ccTattooTime) {
            showCcTattooSlots();
            $('.js-cc-tattoo-slot[data-time="' + ccTattooTime + '"]').addClass('selected');
            $('#ccTattooChip').removeClass('hidden');
            $('#ccTattooChipText').text('🎨 Tattoo Session: ' + ccTattooDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccTattooTime);
            $('#ccBottomSummary').removeClass('hidden');
          }
        } else if (ccTattooDate && ccTattooTime) {
          $('#ccSumConsult').text('📹 Consultation: ' + ccConsultDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccConsultTime + ' (' + consultDurationMinutes + ' min)');
          $('#ccSumTattoo').text('🎨 Tattoo Session: ' + ccTattooDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccTattooTime);
          $('#ccBottomSummary').removeClass('hidden');
        }
      }
    }

    function applyBookingDraftFromSession(state) {
      if (!state || typeof state !== 'object') return false;
      if (state.artist !== bookingArtistUsername || state.slug !== bookingTattooSlug) return false;
      if (parseInt(state.currentStep, 10) >= 4) return false;

      questionAnswers = state.questionAnswers && typeof state.questionAnswers === 'object'
        ? state.questionAnswers
        : {};
      currentQuestionIndex = parseInt(state.currentQuestionIndex, 10) || 0;
      currentRegIndex = parseInt(state.currentRegIndex, 10) || 0;
      currentStep = parseInt(state.currentStep, 10) || 1;

      bookingOtpVerified = !!state.bookingOtpVerified;
      bookingConnectedEmail = String(state.bookingConnectedEmail || '');
      bookingConnectedName = String(state.bookingConnectedName || '');

      $('#bdName').val(String(state.bdName || ''));
      $('#bdEmail').val(String(state.bdEmail || ''));
      setBookingPhone(String(state.bdPhone || ''));
      if (state.bdPhoneCountry) {
        $('#bdPhoneCountry').val(String(state.bdPhoneCountry)).trigger('change');
      }
      $('#bdOtpEmail').val(String(state.bdOtpEmail || state.bdEmail || ''));

      selectedDate = parseIsoDateToLocal(state.selectedDate);
      selectedTime = state.selectedTime ? String(state.selectedTime) : null;
      calYear = parseInt(state.calYear, 10);
      calMonth = parseInt(state.calMonth, 10);
      if (isNaN(calYear)) calYear = today.getFullYear();
      if (isNaN(calMonth)) calMonth = today.getMonth();

      ccConsultDate = parseIsoDateToLocal(state.ccConsultDate);
      ccConsultTime = state.ccConsultTime ? String(state.ccConsultTime) : null;
      ccTattooDate = parseIsoDateToLocal(state.ccTattooDate);
      ccTattooTime = state.ccTattooTime ? String(state.ccTattooTime) : null;
      ccConsultType = state.ccConsultType ? String(state.ccConsultType) : null;
      ccCalYear = parseInt(state.ccCalYear, 10);
      ccCalMonth = parseInt(state.ccCalMonth, 10);
      ccTatCalYear = parseInt(state.ccTatCalYear, 10);
      ccTatCalMonth = parseInt(state.ccTatCalMonth, 10);
      if (isNaN(ccCalYear)) ccCalYear = today.getFullYear();
      if (isNaN(ccCalMonth)) ccCalMonth = today.getMonth();
      if (isNaN(ccTatCalYear)) ccTatCalYear = today.getFullYear();
      if (isNaN(ccTatCalMonth)) ccTatCalMonth = today.getMonth();

      restoreQuestionAnswersToDom();
      syncBookingOtpEmailDisplay();
      updateConnectedUi();

      $('.step-panel').removeClass('active');
      if (currentStep === 1) {
        $('#stepQuestions').addClass('active');
        showQuestion(currentQuestionIndex);
      } else if (currentStep === 2) {
        updateStudioLocationUi();
        if (consultationRequired) {
          $('#step2CalendarConsult').addClass('active');
        } else {
          $('#step2Calendar').addClass('active');
        }
        restoreSchedulingUiAfterDraft();
      } else if (currentStep === 3) {
        $('#stepRegister').addClass('active');
        showReg(currentRegIndex);
      }

      updateProgressDots();
      return true;
    }

    function tryRestoreBookingDraftFromSession() {
      if (vivaRestorePayload) return false;

      var raw;
      try {
        raw = sessionStorage.getItem(bookingDraftStorageKey());
      } catch (e) {
        return false;
      }
      if (!raw) return false;

      try {
        return applyBookingDraftFromSession(JSON.parse(raw));
      } catch (e) {
        clearBookingDraftSession();
        return false;
      }
    }

    function formatTo12Hour(hour, minute) {
      var suffix = hour >= 12 ? 'PM' : 'AM';
      var h = hour % 12;
      if (h === 0) h = 12;
      var mm = String(minute).padStart(2, '0');
      return h + ':' + mm + ' ' + suffix;
    }

    function formatYmdArtistLocal(dateObj) {
      if (!(dateObj instanceof Date)) return '';
      try {
        return new Intl.DateTimeFormat('en-CA', { timeZone: artistTimezone, year: 'numeric', month: '2-digit', day: '2-digit' }).format(dateObj);
      } catch (e) {
        var y = dateObj.getFullYear();
        var m = String(dateObj.getMonth() + 1).padStart(2, '0');
        var d = String(dateObj.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + d;
      }
    }

    function formatYmdFromParts(year, monthIndex, day) {
      return year + '-' + String(monthIndex + 1).padStart(2, '0') + '-' + String(day).padStart(2, '0');
    }

    function weekdayKeyFromYmd(ymd) {
      var parts = String(ymd || '').split('-');
      if (parts.length !== 3) return weekdayKeys[0];
      var date = new Date(Date.UTC(parseInt(parts[0], 10), parseInt(parts[1], 10) - 1, parseInt(parts[2], 10), 12, 0, 0));
      return weekdayKeys[date.getUTCDay()];
    }

    function artistNowMinutes() {
      try {
        var parts = new Intl.DateTimeFormat('en-GB', {
          timeZone: artistTimezone,
          hour: '2-digit',
          minute: '2-digit',
          hour12: false
        }).formatToParts(new Date());
        var hour = 0;
        var minute = 0;
        parts.forEach(function(part) {
          if (part.type === 'hour') hour = parseInt(part.value, 10);
          if (part.type === 'minute') minute = parseInt(part.value, 10);
        });
        return (hour * 60) + minute;
      } catch (e) {
        var now = new Date();
        return (now.getHours() * 60) + now.getMinutes();
      }
    }

    function isArtistDateBlocked(ymd) {
      if (!ymd) return false;
      if (guestBookableWindow && guestBookableWindow.start && guestBookableWindow.end) {
        if (ymd < String(guestBookableWindow.start) || ymd > String(guestBookableWindow.end)) {
          return true;
        }
      }
      if (Array.isArray(artistBlockedPeriods) && artistBlockedPeriods.length) {
      for (var i = 0; i < artistBlockedPeriods.length; i++) {
        var p = artistBlockedPeriods[i];
        if (!p) continue;
        var s = String(p.start_date || '');
        var e = String(p.end_date || '');
        if (ymd >= s && ymd <= e) return true;
        }
      }
      // Guest-spot bookings are locked to the guest studio — skip home-studio location overrides.
      if (guestSpotId) return false;
      // Location override for these dates: only listed studios are bookable.
      var sid = selectedStudioId();
      if (sid && Array.isArray(artistLocationOverrides) && artistLocationOverrides.length) {
        var covering = [];
        for (var j = 0; j < artistLocationOverrides.length; j++) {
          var loc = artistLocationOverrides[j];
          if (!loc) continue;
          var ls = String(loc.start_date || '');
          var le = String(loc.end_date || '');
          if (ymd >= ls && ymd <= le) covering.push(loc);
        }
        if (covering.length) {
          var allowed = covering.some(function(loc) {
            var ids = Array.isArray(loc.studio_ids) ? loc.studio_ids.map(Number) : [];
            return ids.indexOf(sid) !== -1;
          });
          if (!allowed) return true;
        }
      }
      return false;
    }

    function slotOverlapsExistingBooking(ymd, slotStartMin, requiredMinutes) {
      var slotEndMin = slotStartMin + requiredMinutes;
      var list = artistBusyIntervalsByDate[ymd];
      if (!Array.isArray(list) || !list.length) return false;
      for (var i = 0; i < list.length; i++) {
        var b = list[i];
        var bs = parseInt(b.start, 10);
        var be = parseInt(b.end, 10);
        if (isNaN(bs) || isNaN(be)) continue;
        if (slotStartMin < be && slotEndMin > bs) return true;
      }
      return false;
    }

    function canNavigateToMonth(year, month) {
      var firstOfTarget = new Date(year, month, 1, 0, 0, 0, 0);
      var firstOfCurrent = new Date(todayStart.getFullYear(), todayStart.getMonth(), 1, 0, 0, 0, 0);
      return firstOfTarget >= firstOfCurrent;
    }

    function buildSlotsFromRanges(ranges, requiredMinutes) {
      var slots = [];
      if (!Array.isArray(ranges)) return slots;
      var minRequired = Math.max(0, parseInt(requiredMinutes || 0, 10) || 0);

      ranges.forEach(function(range) {
        if (!range || !range.start || !range.end) return;
        var startParts = String(range.start).split(':');
        var endParts = String(range.end).split(':');
        var startMinutes = (parseInt(startParts[0] || '0', 10) * 60) + parseInt(startParts[1] || '0', 10);
        var endMinutes = (parseInt(endParts[0] || '0', 10) * 60) + parseInt(endParts[1] || '0', 10);
        if (isNaN(startMinutes) || isNaN(endMinutes) || endMinutes <= startMinutes) return;

        for (var m = startMinutes; m < endMinutes; m += 30) {
          if (m + minRequired > endMinutes) break;
          var hour = Math.floor(m / 60);
          var minute = m % 60;
          slots.push({
            time: formatTo12Hour(hour, minute),
            booked: false
          });
        }
      });

      return slots;
    }

    function getSlotsForDate(dateObj, requiredMinutes, ymdArtist) {
      if (!(dateObj instanceof Date)) return [];
      var dayStart = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate(), 0, 0, 0, 0);
      if (dayStart < todayStart) return [];

      if (!ymdArtist) {
        ymdArtist = formatYmdFromParts(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
      }
      if (ymdArtist && isArtistDateBlocked(ymdArtist)) {
        return [];
      }

      var weekdayKey = weekdayKeyFromYmd(ymdArtist);
      var dayRanges = rangesForSelectedStudio(artistAvailabilitySchedule[weekdayKey]);
      if (!Array.isArray(dayRanges) || !dayRanges.length) return [];
      var slots = buildSlotsFromRanges(dayRanges, requiredMinutes);

      var todayYmdArtist = formatYmdArtistLocal(new Date());
      if (ymdArtist === todayYmdArtist) {
        var nowMinutes = artistNowMinutes();
        slots = slots.filter(function(slot) {
          return parseTime12hToMinutes(slot.time) > nowMinutes;
        });
      }

      var minRequired = Math.max(0, parseInt(requiredMinutes || 0, 10) || 0);
      if (ymdArtist && minRequired > 0) {
        slots = slots.filter(function(slot) {
          var sm = parseTime12hToMinutes(slot.time);
          return !slotOverlapsExistingBooking(ymdArtist, sm, minRequired);
        });
      }

      return slots;
    }

    /** Slots that could exist from weekly hours only (ignores existing bookings). Same "today" filter as getSlotsForDate. */
    function getHypotheticalSlotsForDate(dateObj, requiredMinutes, ymdArtist) {
      if (!(dateObj instanceof Date)) return [];
      var dayStart = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate(), 0, 0, 0, 0);
      if (dayStart < todayStart) return [];

      if (!ymdArtist) {
        ymdArtist = formatYmdFromParts(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
      }
      if (ymdArtist && isArtistDateBlocked(ymdArtist)) {
        return [];
      }

      var weekdayKey = weekdayKeyFromYmd(ymdArtist);
      var dayRanges = rangesForSelectedStudio(artistAvailabilitySchedule[weekdayKey]);
      if (!Array.isArray(dayRanges) || !dayRanges.length) return [];
      var slots = buildSlotsFromRanges(dayRanges, requiredMinutes);

      var todayYmdArtist = formatYmdArtistLocal(new Date());
      if (ymdArtist === todayYmdArtist) {
        var nowMinutes = artistNowMinutes();
        slots = slots.filter(function(slot) {
          return parseTime12hToMinutes(slot.time) > nowMinutes;
        });
      }

      return slots;
    }

    /** Weekly hours allow at least one slot, but none remain after bookings + buffer. */
    function isDateFullyBookedOut(dateObj, requiredMinutes, ymdArtist) {
      if (!(dateObj instanceof Date)) return false;
      var dayStart = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate(), 0, 0, 0, 0);
      if (dayStart < todayStart) return false;
      var ymd = ymdArtist || formatYmdFromParts(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate());
      if (ymd && isArtistDateBlocked(ymd)) return false;
      var hypo = getHypotheticalSlotsForDate(dateObj, requiredMinutes, ymd);
      if (!hypo.length) return false;
      return getSlotsForDate(dateObj, requiredMinutes, ymd).length === 0;
    }

    function getMainRequiredMinutes() {
      if (!consultationRequired) return tattooDurationMinutes;
      if (consultationTiming === 'combined') return tattooDurationMinutes + consultDurationMinutes;
      return tattooDurationMinutes;
    }

    function getConsultSelectionRequiredMinutes() {
      if (consultationTiming === 'combined') return tattooDurationMinutes + consultDurationMinutes;
      return consultDurationMinutes;
    }

    function findFirstMonthWithAvailableSlots(requiredMinutes, minDateObj) {
      var cursor = minDateObj instanceof Date
        ? new Date(minDateObj.getFullYear(), minDateObj.getMonth(), minDateObj.getDate(), 0, 0, 0, 0)
        : new Date(todayStart.getTime());
      var maxDays = 366;

      for (var i = 0; i < maxDays; i++) {
        var ymd = formatYmdFromParts(cursor.getFullYear(), cursor.getMonth(), cursor.getDate());
        if (getSlotsForDate(cursor, requiredMinutes, ymd).length > 0) {
          return { year: cursor.getFullYear(), month: cursor.getMonth() };
        }
        cursor.setDate(cursor.getDate() + 1);
      }

      return { year: todayStart.getFullYear(), month: todayStart.getMonth() };
    }

    function focusSchedulingCalendarOnFirstAvailableMonth() {
      if (!consultationRequired) {
        if (selectedDate) return;
        var mainMonth = findFirstMonthWithAvailableSlots(getMainRequiredMinutes());
        calYear = mainMonth.year;
        calMonth = mainMonth.month;
        return;
      }

      if (!ccConsultDate) {
        var consultMonth = findFirstMonthWithAvailableSlots(getConsultSelectionRequiredMinutes());
        ccCalYear = consultMonth.year;
        ccCalMonth = consultMonth.month;
      }
    }

    function renderMainCal() {
      var grid = document.getElementById('calGrid');
      var label = document.getElementById('calMonth');
      if (!grid || !label) return;

      grid.innerHTML = '';
      label.textContent = monthNames[calMonth] + ' ' + calYear;
      var prevBtn = document.getElementById('calPrev');
      if (prevBtn) {
        var allowPrev = canNavigateToMonth(calYear, calMonth - 1);
        prevBtn.disabled = !allowPrev;
        prevBtn.classList.toggle('opacity-40', !allowPrev);
        prevBtn.classList.toggle('cursor-not-allowed', !allowPrev);
      }

      var firstDay = new Date(calYear, calMonth, 1).getDay();
      var startOffset = (firstDay + 6) % 7;
      var daysInMonth = new Date(calYear, calMonth + 1, 0).getDate();

      for (var i = 0; i < startOffset; i++) {
        var empty = document.createElement('div');
        empty.className = 'cal-day empty';
        grid.appendChild(empty);
      }

      for (var d = 1; d <= daysInMonth; d++) {
        (function(day) {
          var dt = new Date(calYear, calMonth, day);
          var div = document.createElement('div');
          div.textContent = day;

          var ymdCell = formatYmdFromParts(calYear, calMonth, day);
          var isBlockedDay = !!(ymdCell && isArtistDateBlocked(ymdCell));
          var reqMinMain = getMainRequiredMinutes();
          var isAvail = getSlotsForDate(dt, reqMinMain, ymdCell).length > 0;
          var isFullyBooked = !isAvail && !isBlockedDay && (isFuture || isToday) && isDateFullyBookedOut(dt, reqMinMain, ymdCell);
          var isSel = selectedDate && dt.toDateString() === selectedDate.toDateString();
          var isToday = dt.toDateString() === today.toDateString();
          var isFuture = dt > today;

          var cls = 'cal-day';
          if (isSel) cls += ' selected';
          else if (isAvail) cls += ' available';
          else if (isBlockedDay && (isFuture || isToday)) {
            cls += ' blocked-by-artist';
            div.title = 'Artist unavailable';
          } else if (isFullyBooked) {
            cls += ' fully-booked-day';
            div.title = 'Fully booked / calendar busy';
          } else if (isFuture || isToday) cls += ' unavailable-future';
          else cls += ' unavailable';
          if (isToday && !isSel) cls += ' today';
          div.className = cls;

          if (isAvail) {
            div.addEventListener('click', function() {
              selectedDate = dt;
              selectedTime = null;
              renderMainCal();
              showMainTimeSlots();
            });
          }
          grid.appendChild(div);
        })(d);
      }
    }

    function showMainTimeSlots() {
      if (!selectedDate) return;
      $('#timeSlotsEmpty').addClass('hidden');
      $('#timeSlotsContent').removeClass('hidden');
      $('#selectedDateLabel').text(selectedDate.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }));

      var slots = getSlotsForDate(selectedDate, getMainRequiredMinutes());
      var html = '';
      slots.forEach(function(slot) {
        var bookedClass = slot.booked ? ' booked' : '';
        var bookedText = slot.booked ? ' — Booked' : '';
        if (slot.booked) {
          html += '<button class="time-slot-card w-full' + bookedClass + '" data-time="' + slot.time + '" disabled>' + slot.time + bookedText + '</button>';
          } else {
          html += '<div class="time-slot-wrap">' +
            '<button type="button" class="time-slot-card" data-time="' + slot.time + '">' + slot.time + '</button>' +
            '<button type="button" class="time-slot-confirm js-time-slot-continue">Continue <span class="material-symbols-outlined text-[16px]">arrow_forward</span></button>' +
          '</div>';
        }
      });
      $('#timeSlots').html(html);
      $('#confirmBar').addClass('hidden');
    }

    function parseTime12hToMinutes(timeLabel) {
      var match = String(timeLabel || '').trim().match(/^(\d{1,2}):(\d{2})\s*(AM|PM)$/i);
      if (!match) return 0;
      var h = parseInt(match[1], 10);
      var m = parseInt(match[2], 10);
      var meridiem = match[3].toUpperCase();
      if (meridiem === 'PM' && h !== 12) h += 12;
      if (meridiem === 'AM' && h === 12) h = 0;
      return h * 60 + m;
    }

    function buildDateTime(dateObj, timeLabel) {
      var mins = parseTime12hToMinutes(timeLabel);
      var dt = new Date(dateObj.getFullYear(), dateObj.getMonth(), dateObj.getDate(), 0, 0, 0, 0);
      dt.setMinutes(mins);
      return dt;
    }

    function addGapToDateTime(dateObj, value, unit) {
      var dt = new Date(dateObj.getTime());
      if (!value || value <= 0) return dt;
      if (unit === 'minutes') dt.setMinutes(dt.getMinutes() + value);
      else if (unit === 'hours') dt.setHours(dt.getHours() + value);
      else if (unit === 'days') dt.setDate(dt.getDate() + value);
      return dt;
    }

    function renderCalendarInto(gridId, labelId, year, month, selectedDateObj, minDateObj, clickCb, requiredMinutes) {
      var grid = document.getElementById(gridId);
      var label = document.getElementById(labelId);
      if (!grid || !label) return;
      grid.innerHTML = '';
      label.textContent = monthNames[month] + ' ' + year;

      var firstDay = new Date(year, month, 1).getDay();
      var startOffset = (firstDay + 6) % 7;
      var daysInMonth = new Date(year, month + 1, 0).getDate();
      for (var i = 0; i < startOffset; i++) {
        var empty = document.createElement('div');
        empty.className = 'cal-day empty';
        grid.appendChild(empty);
      }

      var minDay = null;
      if (minDateObj instanceof Date) {
        minDay = new Date(minDateObj.getFullYear(), minDateObj.getMonth(), minDateObj.getDate(), 0, 0, 0, 0);
      }

      for (var d = 1; d <= daysInMonth; d++) {
        (function(day) {
          var dt = new Date(year, month, day);
          var div = document.createElement('div');
          div.textContent = day;
          var ymdCell = formatYmdFromParts(year, month, day);
          var isBlockedDay = !!(ymdCell && isArtistDateBlocked(ymdCell));
          var isSel = selectedDateObj && dt.toDateString() === selectedDateObj.toDateString();
          var isToday = dt.toDateString() === today.toDateString();
          var isFuture = dt > today;
          var isBeforeMin = minDay && dt < minDay;
          var isAvail = getSlotsForDate(dt, requiredMinutes, ymdCell).length > 0;
          var isFullyBooked = !isBeforeMin && !isAvail && !isBlockedDay && (isFuture || isToday) && isDateFullyBookedOut(dt, requiredMinutes, ymdCell);

          var cls = 'cal-day';
        if (isSel) cls += ' selected';
          else if (isAvail && !isBeforeMin) cls += ' available';
          else if (!isBeforeMin && isBlockedDay && (isFuture || isToday)) {
            cls += ' blocked-by-artist';
            div.title = 'Artist unavailable';
          } else if (isFullyBooked) {
            cls += ' fully-booked-day';
            div.title = 'Fully booked / calendar busy';
          } else if (isFuture || isToday) cls += ' unavailable-future';
        else cls += ' unavailable';
        if (isToday && !isSel) cls += ' today';
        div.className = cls;

          if (isAvail && !isBeforeMin) {
            div.addEventListener('click', function() { clickCb(dt); });
          }
        grid.appendChild(div);
        })(d);
      }
    }

    function renderCcConsultCal() {
      renderCalendarInto('ccCalGrid', 'ccCalMonth', ccCalYear, ccCalMonth, ccConsultDate, null, function(dt) {
        ccConsultDate = dt;
        ccConsultTime = null;
        ccTattooDate = null;
        ccTattooTime = null;
        $('#ccTattooChip, #ccBottomSummary').addClass('hidden');
        renderCcConsultCal();
        showCcConsultSlots();
      }, getConsultSelectionRequiredMinutes());
    }

    function showCcConsultSlots() {
      if (!ccConsultDate) return;
      $('#ccTimeSlotsEmpty').addClass('hidden');
      $('#ccTimeSlotsContent').removeClass('hidden');
      $('#ccSelectedDateLabel').text(ccConsultDate.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }));

      var slots = getSlotsForDate(ccConsultDate, getConsultSelectionRequiredMinutes());
      var html = '';
      slots.forEach(function(slot) {
        if (slot.booked) return;
        html += '<div class="time-slot-wrap">' +
          '<button type="button" class="time-slot-card js-cc-consult-slot" data-time="' + slot.time + '">' + slot.time + '</button>' +
          '<button type="button" class="time-slot-confirm js-cc-consult-continue">Continue <span class="material-symbols-outlined text-[16px]">arrow_forward</span></button>' +
        '</div>';
      });
      $('#ccTimeSlots').html(html);
    }

    function getTattooMinDateTime() {
      if (!ccConsultDate || !ccConsultTime) return null;
      // Separate mode: disable consultation day plus full gap days after it.
      // Example: consultation 1-May, gap=2 => earliest tattoo date is 4-May.
      if (consultationTiming === 'separate') {
        var gapDays = Math.max(0, consultGapValue);
        var minDate = new Date(ccConsultDate.getFullYear(), ccConsultDate.getMonth(), ccConsultDate.getDate(), 0, 0, 0, 0);
        minDate.setDate(minDate.getDate() + gapDays + 1);
        return minDate;
      }

      var base = buildDateTime(ccConsultDate, ccConsultTime);
      if (requireConsultGap && consultGapValue > 0) {
        return addGapToDateTime(base, consultGapValue, consultGapUnit);
      }
      return base;
    }

    function renderCcTattooCal() {
      var minDt = getTattooMinDateTime();
      renderCalendarInto('ccTatCalGrid', 'ccTatCalMonth', ccTatCalYear, ccTatCalMonth, ccTattooDate, minDt, function(dt) {
        ccTattooDate = dt;
        ccTattooTime = null;
        renderCcTattooCal();
        showCcTattooSlots();
      }, tattooDurationMinutes);
    }

    function showCcTattooSlots() {
      if (!ccTattooDate) return;
      $('#ccTatTimeSlotsEmpty').addClass('hidden');
      $('#ccTatTimeSlotsContent').removeClass('hidden');
      $('#ccTatSelectedDateLabel').text(ccTattooDate.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }));

      var minDt = getTattooMinDateTime();
      var slots = getSlotsForDate(ccTattooDate, tattooDurationMinutes);
      var html = '';
      slots.forEach(function(slot) {
        if (slot.booked) return;
        var slotDt = buildDateTime(ccTattooDate, slot.time);
        if (minDt && slotDt < minDt) return;
        html += '<div class="time-slot-wrap">' +
          '<button type="button" class="time-slot-card js-cc-tattoo-slot" data-time="' + slot.time + '">' + slot.time + '</button>' +
          '<button type="button" class="time-slot-confirm js-cc-tattoo-continue">Continue <span class="material-symbols-outlined text-[16px]">arrow_forward</span></button>' +
        '</div>';
      });
      $('#ccTatTimeSlots').html(html);
    }

    function showQuestion(index) {
      closeStyleOtherModal(false);
      var questions = $('div.question-div[data-q]');
      if (!questions.length) return;

      if (index < 0) index = 0;
      if (index >= questions.length) index = questions.length - 1;

      questions.removeClass('active');
      questions.filter('[data-q="' + index + '"]').addClass('active');
      currentQuestionIndex = index;
      restoreStyleQuestionUi(questions.filter('[data-q="' + index + '"]'));
    }

    function moveQuestion(step) {
      var nextIndex = currentQuestionIndex + step;
      var questions = $('div.question-div[data-q]');

      if (nextIndex < 0) nextIndex = 0;
      if (nextIndex >= questions.length) {
        goToStep(2);
        return;
      }

      showQuestion(nextIndex);
    }

    function nextQuestion(current_index) {
      if (!isNaN(current_index)) {
        currentQuestionIndex = current_index;
      } else {
        var activeIndex = parseInt($('div.question-div.active[data-q]').data('q'), 10);
        if (!isNaN(activeIndex)) currentQuestionIndex = activeIndex;
      }
      if (!validateActiveQuestion()) return;
      moveQuestion(1);
    }
    window.nextQuestion = nextQuestion;

    function prevQuestion() {
      var activeIndex = parseInt($('div.question-div.active[data-q]').data('q'), 10);
      if (!isNaN(activeIndex)) currentQuestionIndex = activeIndex;
      moveQuestion(-1);
    }
    window.prevQuestion = prevQuestion;

    function syncBookingOtpEmailDisplay() {
      var email = String($('#bdEmail').val() || $('#bdOtpEmail').val() || '').trim();
      if (email) {
        $('#bdOtpEmail').val(email);
        $('#bdOtpSentToEmail').text(email);
      } else {
        $('#bdOtpSentToEmail').text('your email');
      }
    }

    function resetBookingOtpUi() {
      $('#bdOtpCode').val('');
      $('#bdOtpError').addClass('hidden');
      $('#bdOtpStatus').addClass('hidden').removeClass('flex').text('');
      bookingOtpVerified = false;
      bookingConnectedEmail = '';
      bookingConnectedName = '';
      updateConnectedUi();
    }

    function editBookingContactDetails() {
      resetBookingOtpUi();
      showReg(1);
    }
    window.editBookingContactDetails = editBookingContactDetails;

    function showReg(index) {
      var regs = $('div.question-div[data-reg]');
      if (!regs.length) return;

      if (index < 0) index = 0;
      if (index >= regs.length) index = regs.length - 1;

      regs.removeClass('active');
      regs.filter('[data-reg="' + index + '"]').addClass('active');
      currentRegIndex = index;

      if (index === 3) {
        syncBookingOtpEmailDisplay();
        updateConnectedUi();
      }
    }

    function ensureErrT(el, message) {
      if (!el || !el.length) return;
      if (!el.hasClass('err-t') || !el.find('.js-reg-error-text').length) {
        el.attr('class', 'err-t').html('<span class="material-symbols-outlined ms">error</span><span class="js-reg-error-text"></span>');
      }
      el.find('.js-reg-error-text').text(message || '');
      el.removeClass('hidden');
    }

    function clearRegError(inputId, errorId) {
      $('#' + inputId).removeClass('border-error ring-1 ring-error/40 err');
      $('#' + errorId).addClass('hidden');
    }

    function setRegError(inputId, errorId, message) {
      $('#' + inputId).addClass('border-error ring-1 ring-error/40 err');
      ensureErrT($('#' + errorId), message);
    }

    function setOtpError(message) {
      ensureErrT($('#bdOtpError'), message);
    }

    function isValidEmail(email) {
      return /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(String(email || '').trim());
    }

    function isValidPhoneWithCountryCode(phone) {
      if (window.InkjinPhoneCountry && window.InkjinPhoneCountry.isValidFullPhone('bd')) {
        return true;
      }
      return /^\+[1-9]\d{7,14}$/.test(String(phone || '').trim());
    }

    async function validateBookingEmailRole(email) {
      var res = await fetch(bookpayUrl('/api/public/check-email-availability?email=' + encodeURIComponent(email)), {
        method: 'GET',
        credentials: 'include',
        headers: { 'Accept': 'application/json' }
      });

      if (!res.ok) {
        throw new Error('Unable to validate email right now. Please try again.');
      }

      var data = await res.json();
      // Allowed when email does not exist OR exists with role user.
      if (typeof data.allowed === 'boolean') return data.allowed;
      if (!data.exists) return true;
      return !!data.is_user;
    }

    async function nextReg() {
      var regs = $('div.question-div[data-reg]');
      var activeIndex = parseInt($('div.question-div.active[data-reg]').data('reg'), 10);
      if (!isNaN(activeIndex)) currentRegIndex = activeIndex;

      clearRegError('bdName', 'bdNameError');
      clearRegError('bdEmail', 'bdEmailError');
      clearRegError('bdPhone', 'bdPhoneError');

      if (currentRegIndex === 0) {
        var nameVal = $('#bdName').val().trim();
        if (!nameVal || nameVal.length < 2) {
          setRegError('bdName', 'bdNameError', 'Please enter your full name.');
          return;
        }
      }

      if (currentRegIndex === 1) {
        var emailVal = $('#bdEmail').val().trim();
        if (!emailVal || !isValidEmail(emailVal)) {
          setRegError('bdEmail', 'bdEmailError', 'That email doesn\'t look right.');
          return;
        }
        try {
          var allowed = await validateBookingEmailRole(emailVal);
          if (!allowed) {
            setRegError('bdEmail', 'bdEmailError', 'Please use another email.');
            return;
          }
        } catch (err) {
          setRegError('bdEmail', 'bdEmailError', err.message || 'Unable to validate email right now. Please try again.');
          return;
        }
      }

      if (currentRegIndex === 2) {
        var phoneVal = bookingPhone();
        var nationalVal = String($('#bdPhone').val() || '').trim();
        if (!nationalVal || !isValidPhoneWithCountryCode(phoneVal)) {
          setRegError('bdPhone', 'bdPhoneError', 'Please enter a valid phone number.');
          return;
        }
      }

      var nextIndex = currentRegIndex + 1;
      if (nextIndex >= regs.length) {
        goToStep(4);
        return;
      }
      showReg(nextIndex);
      if (nextIndex === 3 && !bookingOtpVerified) {
        syncBookingOtpEmailDisplay();
        await sendBookingOtp();
      }
    }
    window.nextReg = nextReg;

    function prevReg() {
      var activeIndex = parseInt($('div.question-div.active[data-reg]').data('reg'), 10);
      if (!isNaN(activeIndex)) currentRegIndex = activeIndex;

      if (currentRegIndex <= 0) {
        goToStep(2);
        return;
      }
      showReg(currentRegIndex - 1);
    }
    window.prevReg = prevReg;

    function updateConnectedUi() {
      if (bookingOtpVerified) {
        var label = bookingConnectedName ? bookingConnectedName + ' (' + bookingConnectedEmail + ')' : bookingConnectedEmail;
        $('#bdConnectedUser').removeClass('hidden').text('Already connected user: ' + label);
        $('#bdOtpStatus').removeClass('hidden').addClass('flex').html('<span class="material-symbols-outlined text-[18px] text-green-600">verified</span><span>Email already verified for this booking.</span>');
        $('#bdOtpCode').closest('.mb-4').addClass('hidden');
        $('#bdSendOtpBtn').addClass('hidden');
        $('#bdVerifyOtpBtn').text('Continue').prop('disabled', false);
      } else {
        $('#bdConnectedUser').addClass('hidden').text('Already connected user.');
        $('#bdOtpCode').closest('.mb-4').removeClass('hidden');
        $('#bdSendOtpBtn').removeClass('hidden');
        $('#bdVerifyOtpBtn').text('Verify & Continue');
      }
    }

    function formatSecondsToMMSS(seconds) {
      var s = Math.max(0, parseInt(seconds || 0, 10) || 0);
      var mm = String(Math.floor(s / 60)).padStart(2, '0');
      var ss = String(s % 60).padStart(2, '0');
      return mm + ':' + ss;
    }

    function applyOtpResendUi() {
      var currentEmail = String($('#bdEmail').val() || $('#bdOtpEmail').val() || '').trim().toLowerCase();
      if (bookingOtpResendRemaining > 0 && bookingOtpResendEmail && bookingOtpResendEmail === currentEmail) {
        $('#bdSendOtpBtn').prop('disabled', true).text('Resend in ' + formatSecondsToMMSS(bookingOtpResendRemaining));
      } else {
        $('#bdSendOtpBtn').prop('disabled', false).text('Resend code');
      }
    }

    function startOtpResendCountdown(seconds) {
      bookingOtpResendRemaining = Math.max(0, parseInt(seconds || 0, 10) || 0);
      if (bookingOtpResendTimer) {
        clearInterval(bookingOtpResendTimer);
        bookingOtpResendTimer = null;
      }
      applyOtpResendUi();
      if (bookingOtpResendRemaining <= 0) return;

      bookingOtpResendTimer = setInterval(function() {
        bookingOtpResendRemaining = Math.max(0, bookingOtpResendRemaining - 1);
        applyOtpResendUi();
        if (bookingOtpResendRemaining <= 0 && bookingOtpResendTimer) {
          clearInterval(bookingOtpResendTimer);
          bookingOtpResendTimer = null;
        }
      }, 1000);
    }

    async function sendBookingOtp() {
      syncBookingOtpEmailDisplay();
      var email = String($('#bdEmail').val() || $('#bdOtpEmail').val() || '').trim();
      $('#bdOtpEmail').val(email);
      $('#bdOtpError').addClass('hidden');
      if (bookingOtpResendRemaining > 0 && bookingOtpResendEmail === email.toLowerCase()) {
        setOtpError('Please wait ' + formatSecondsToMMSS(bookingOtpResendRemaining) + ' before requesting another code.');
        return;
      }
      if (!isValidEmail(email)) {
        setOtpError('That email doesn\'t look right.');
        return;
      }

      $('#bdSendOtpBtn').prop('disabled', true).text('Sending...');
      try {
        var res = await fetch(bookpayUrl('/api/public/send-booking-otp'), {
          method: 'POST',
          credentials: 'include',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken
          },
          body: JSON.stringify({
            email: email,
            name: String($('#bdName').val() || '').trim(),
            artist_username: bookingArtistUsername
          })
        });
        var data = await res.json();
        if (!res.ok) {
          if (data && data.resend_available_in_seconds) {
            bookingOtpResendEmail = email.toLowerCase();
            startOtpResendCountdown(data.resend_available_in_seconds);
          }
          throw new Error((data && data.message) || 'Could not send verification code.');
        }
        $('#bdOtpStatus').removeClass('hidden').addClass('flex').html('<span class="material-symbols-outlined text-[18px] text-green-600">mark_email_read</span><span>6-digit code sent to <strong>' + $('<span>').text(email).html() + '</strong>.</span>');
        syncBookingOtpEmailDisplay();
        bookingOtpResendEmail = email.toLowerCase();
        startOtpResendCountdown(data && data.resend_available_in_seconds ? data.resend_available_in_seconds : 60);
      } catch (err) {
        setOtpError(err.message || 'Could not send verification code.');
      } finally {
        if (bookingOtpResendRemaining <= 0) {
          $('#bdSendOtpBtn').prop('disabled', false).text('Resend code');
        } else {
          applyOtpResendUi();
        }
      }
    }
    window.sendBookingOtp = sendBookingOtp;

    async function verifyBookingOtp() {
      if (bookingOtpVerified) {
        finishRegister();
        return;
      }

      syncBookingOtpEmailDisplay();
      var email = String($('#bdEmail').val() || $('#bdOtpEmail').val() || '').trim();
      var code = String($('#bdOtpCode').val() || '').trim();
      var name = String($('#bdName').val() || '').trim();
      $('#bdOtpError').addClass('hidden');

      if (!isValidEmail(email)) {
        setOtpError('That email doesn\'t look right.');
        return;
      }
      if (!/^\d{6}$/.test(code)) {
        setOtpError('That code isn\'t right. Check the email and try again.');
        return;
      }

      $('#bdVerifyOtpBtn').prop('disabled', true).text('Verifying...');
      try {
        var res = await fetch(bookpayUrl('/api/public/verify-booking-otp'), {
          method: 'POST',
          credentials: 'include',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken
          },
          body: JSON.stringify({
            email: email,
            code: code,
            name: name,
            referral_source: String($('#bd_referral_source').val() || '').trim()
          })
        });
        var data = await res.json();
        if (!res.ok || !data || !data.verified) {
          throw new Error((data && data.message) || 'Verification failed.');
        }

        bookingOtpVerified = true;
        bookingConnectedEmail = (data.user && data.user.email) ? data.user.email : email;
        bookingConnectedName = (data.user && data.user.name) ? data.user.name : '';
        $('#bdEmail').val(bookingConnectedEmail);
        updateConnectedUi();
        finishRegister();
      } catch (err) {
        setOtpError(err.message || 'That code isn\'t right. Check the email and try again.');
      } finally {
        $('#bdVerifyOtpBtn').prop('disabled', false).text('Verify & Continue');
      }
    }
    window.verifyBookingOtp = verifyBookingOtp;

    function finishRegister() {
      if (!bookingOtpVerified) {
        setOtpError('Please verify your email to continue.');
        return;
      }
      goToStep(4);
    }
    window.finishRegister = finishRegister;

    function toggleBdAuth() {}
    window.toggleBdAuth = toggleBdAuth;

    $(document).on('click', '.single-choice-radio-button', function() {
      var $btn = $(this);
      var main_div = $btn.closest('div.question-div');
      if (!main_div.length) return;

      var qId = main_div.data('question-id');
      var value = String($btn.data('value') || '');
      var isOther = value.trim().toLowerCase() === 'other';
      var catalogQ = isCatalogChoiceQuestion(qId);

      main_div.find('.single-choice-radio-button').removeClass('selected').attr('aria-pressed', 'false');
      $btn.addClass('selected').attr('aria-pressed', 'true');
      clearQuestionError(main_div);

      if (catalogQ && isOther) {
        delete questionAnswers[qId];
        openStyleOtherModal(main_div);
        return;
      }

      closeStyleOtherModal(false);
      if (qId) questionAnswers[qId] = value;
      if (String(qId) === '__studio__') {
        var sid = parseInt($btn.attr('data-studio-id') || $btn.data('studioId') || 0, 10) || 0;
        if (sid > 0) questionAnswers.__studio_id__ = sid;
        else delete questionAnswers.__studio_id__;
        if (typeof updateStudioLocationUi === 'function') updateStudioLocationUi();
      }
    });

    $(document).on('click', '.js-style-other-close', function() {
      closeStyleOtherModal(true);
    });

    $(document).on('click', '.js-style-other-result-item', function() {
      var styleName = String($(this).data('value') || '');
      var ctx = styleOtherModalContext;
      if (!styleName || !ctx || ctx.qId == null) return;
      questionAnswers[ctx.qId] = styleName;
      clearQuestionError(ctx.$questionDiv);
      closeStyleOtherModal(false);
      restoreStyleQuestionUi(ctx.$questionDiv);
      // Match template / custom request: select only — user clicks Next
    });

    $(document).on('keydown', function(e) {
      if (e.key === 'Escape' && !getStyleOtherModal().hasClass('hidden')) {
        closeStyleOtherModal(true);
      }
    });

    $(document).on('click', '.js-prev-question', function() {
      prevQuestion();
    });

    $(document).on('click', '.js-next-question', function() {
      nextQuestion();
    });

    $(document).on('click', '.js-continue-scheduling', function() {
      if (!validateActiveQuestion()) return;
      goToStep(2);
    });

    $(document).on('change', '.js-select2-question, .js-question-toggle', async function() {
      var $question = $(this).closest('.question-div');
      var qId = $question.data('question-id');
      if (!qId) return;
      if ($(this).hasClass('js-question-toggle')) {
        questionAnswers[qId] = $(this).is(':checked');
      } else {
        questionAnswers[qId] = String($(this).val() || '').trim();
      }
      $question.find('.js-question-error').addClass('hidden');
    });

    $(document).on('input', '.js-question-input', function() {
      var $question = $(this).closest('.question-div');
      var qId = $question.data('question-id');
      if (!qId) return;
      questionAnswers[qId] = String($(this).val() || '').trim();
      $question.find('.js-question-error').addClass('hidden');
    });
    $('#bdName').on('input', function() { clearRegError('bdName', 'bdNameError'); });
    $('#bdEmail').on('input', function() {
      clearRegError('bdEmail', 'bdEmailError');
      if (bookingOtpVerified && String($(this).val() || '').trim().toLowerCase() !== String(bookingConnectedEmail || '').toLowerCase()) {
        resetBookingOtpUi();
      }
    });
    $('#bdPhone, #bdPhoneCountry').on('input change', function() {
      clearRegError('bdPhone', 'bdPhoneError');
      updateIrisTabVisibility();
      updatePaymentSummary();
    });
    $('#bdOtpEmail').on('input', function() {
      $('#bdOtpError').addClass('hidden');
      $('#bdOtpStatus').text('').addClass('hidden').removeClass('flex');
      applyOtpResendUi();
      if (String($(this).val() || '').trim().toLowerCase() !== String(bookingConnectedEmail || '').toLowerCase()) {
        bookingOtpVerified = false;
        bookingConnectedEmail = '';
        bookingConnectedName = '';
      }
      updateConnectedUi();
    });
    $('#bdOtpCode').on('input', function() {
      this.value = String(this.value || '').replace(/\D/g, '').slice(0, 6);
      $('#bdOtpError').addClass('hidden');
    });

    $(function() {
      renderQuestions();
      updateProgressDots();

      $('.js-select2-question').select2({
        width: '100%',
        minimumResultsForSearch: Infinity
      });

      var draftRestored = tryRestoreBookingDraftFromSession();
      var hasNoQuestions = !Array.isArray(questionDefinitions) || questionDefinitions.length === 0;

      // Always hide when there are no questions (including after draft restore / refresh).
      if (hasNoQuestions) {
        $('.js-back-to-questions').addClass('hidden');
      }

      if (!draftRestored && !vivaRestorePayload && hasNoQuestions) {
        goToStep(2);
      }

      updatePaymentSummary();
      mountStripeElements();
      checkPayReady();
      $('#inputCardName').on('input', checkPayReady);

      if (consultationRequired) {
        // Phone option is not part of current artist preference matrix.
        $('#ccConsultTypeCards .consult-type-card[data-type="phone"]').addClass('hidden');

        var allowedTypes = [];
        if (consultationSessionType === 'online') {
          allowedTypes = ['video'];
        } else if (consultationSessionType === 'physical') {
          allowedTypes = ['studio'];
            } else {
          allowedTypes = ['video', 'studio'];
        }

        $('#ccConsultTypeCards .consult-type-card').each(function() {
          var type = String($(this).data('type') || '');
          if (allowedTypes.indexOf(type) === -1) {
            $(this).addClass('hidden');
          }
        });

        if (allowedTypes.length === 1) {
          var onlyType = allowedTypes[0];
          var onlyCard = $('#ccConsultTypeCards .consult-type-card[data-type="' + onlyType + '"]').get(0);
          if (onlyCard) {
            selectConsultType(onlyCard, onlyType);
          }
        }
      }

      var q0 = parseInt($('div.question-div.active[data-q]').data('q'), 10);
      if (!isNaN(q0)) currentQuestionIndex = q0;

      var r0 = parseInt($('div.question-div.active[data-reg]').data('reg'), 10);
      if (!isNaN(r0)) currentRegIndex = r0;
      if ($('#bdEmail').length && $('#bdOtpEmail').length) {
        syncBookingOtpEmailDisplay();
        updateConnectedUi();
      }

      $('#calPrev').on('click', function() {
        if (!canNavigateToMonth(calYear, calMonth - 1)) return;
        calMonth--;
        if (calMonth < 0) { calMonth = 11; calYear--; }
        renderMainCal();
      });
      $('#calNext').on('click', function() {
        calMonth++;
        if (calMonth > 11) { calMonth = 0; calYear++; }
        renderMainCal();
      });
      $(document).on('click', '#timeSlots .time-slot-card:not(.booked)', function() {
        $('#timeSlots .time-slot-card').removeClass('selected');
        $('#timeSlots .time-slot-wrap').removeClass('selected');
        $(this).addClass('selected');
        $(this).closest('.time-slot-wrap').addClass('selected');
        selectedTime = $(this).data('time');
        $('#confirmBarText').text(selectedDate.toLocaleDateString('en-GB', { weekday: 'long', day: 'numeric', month: 'long' }) + ' at ' + selectedTime);
        $('#confirmBar').removeClass('hidden');
      });
      $(document).on('click', '#timeSlots .js-time-slot-continue', function() {
        if (!selectedDate || !selectedTime) return;
        goToStep(3);
      });
    function selectConsultType(card, type) {
      ccConsultType = type;
      $('#ccConsultTypeError').addClass('hidden');
      $('#ccConsultTypeCards .consult-type-card').removeClass('selected');
      $(card).addClass('selected');
      $('#ccConsultSection').removeClass('hidden');
      if (consultationTiming === 'separate') {
        $('#ccTattooSection').addClass('hidden');
      }
      $('#ccConsultChip, #ccTattooChip, #ccBottomSummary').addClass('hidden');
      ccConsultDate = null;
      ccConsultTime = null;
      ccTattooDate = null;
      ccTattooTime = null;
      renderCcConsultCal();
    }
    window.selectConsultType = selectConsultType;
    window.ccCalNav = function(dir) {
      if (dir < 0 && !canNavigateToMonth(ccCalYear, ccCalMonth - 1)) return;
      ccCalMonth += dir;
      if (ccCalMonth < 0) { ccCalMonth = 11; ccCalYear--; }
      if (ccCalMonth > 11) { ccCalMonth = 0; ccCalYear++; }
      renderCcConsultCal();
    };
    window.ccTatCalNav = function(dir) {
      if (dir < 0 && !canNavigateToMonth(ccTatCalYear, ccTatCalMonth - 1)) return;
      ccTatCalMonth += dir;
      if (ccTatCalMonth < 0) { ccTatCalMonth = 11; ccTatCalYear--; }
      if (ccTatCalMonth > 11) { ccTatCalMonth = 0; ccTatCalYear++; }
      renderCcTattooCal();
    };
    function applyCcConsultTimeSelection() {
      if (!ccConsultDate || !ccConsultTime) return;
      $('#ccConsultChip').removeClass('hidden');
      $('#ccConsultChipText').text('📹 Consultation: ' + ccConsultDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccConsultTime);
      if (consultationTiming === 'separate') {
        $('#ccTattooSection').removeClass('hidden');
        ccTatCalYear = ccConsultDate.getFullYear();
        ccTatCalMonth = ccConsultDate.getMonth();
        renderCcTattooCal();
    } else {
        var consultStartDt = buildDateTime(ccConsultDate, ccConsultTime);
        var tattooStartDt = addGapToDateTime(consultStartDt, consultDurationMinutes, 'minutes');
        ccTattooDate = new Date(tattooStartDt.getFullYear(), tattooStartDt.getMonth(), tattooStartDt.getDate());
        ccTattooTime = formatTo12Hour(tattooStartDt.getHours(), tattooStartDt.getMinutes());
        $('#ccTattooSection, #ccTattooChip').addClass('hidden');
        $('#ccSumConsult').text('📹 Consultation: ' + ccConsultDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccConsultTime + ' (' + consultDurationMinutes + ' min)');
        $('#ccSumTattoo').text('🎨 Tattoo Session: ' + ccTattooDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccTattooTime);
        $('#ccBottomSummary').removeClass('hidden');
      }
    }
    function applyCcTattooTimeSelection() {
      if (!ccTattooDate || !ccTattooTime) return;
      $('#ccTattooChip').removeClass('hidden');
      $('#ccTattooChipText').text('🎨 Tattoo Session: ' + ccTattooDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccTattooTime);
      $('#ccSumConsult').text('📹 Consultation: ' + ccConsultDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccConsultTime + (ccConsultType ? ' (' + ccConsultType + ')' : ''));
      $('#ccSumTattoo').text('🎨 Tattoo Session: ' + ccTattooDate.toLocaleDateString('en-GB', { weekday: 'short', day: 'numeric', month: 'short' }) + ' at ' + ccTattooTime);
      $('#ccBottomSummary').removeClass('hidden');
    }
    $(document).on('click', '.js-cc-consult-slot', function() {
      $('.js-cc-consult-slot').removeClass('selected');
      $('#ccTimeSlots .time-slot-wrap').removeClass('selected');
      $(this).addClass('selected');
      $(this).closest('.time-slot-wrap').addClass('selected');
      ccConsultTime = $(this).data('time');
    });
    $(document).on('click', '.js-cc-consult-continue', function() {
      var $wrap = $(this).closest('.time-slot-wrap');
      var $slot = $wrap.find('.js-cc-consult-slot');
      if ($slot.length) {
        $('.js-cc-consult-slot').removeClass('selected');
        $('#ccTimeSlots .time-slot-wrap').removeClass('selected');
        $slot.addClass('selected');
        $wrap.addClass('selected');
        ccConsultTime = $slot.data('time');
      }
      applyCcConsultTimeSelection();
    });
    $(document).on('click', '.js-cc-tattoo-slot', function() {
      $('.js-cc-tattoo-slot').removeClass('selected');
      $('#ccTatTimeSlots .time-slot-wrap').removeClass('selected');
      $(this).addClass('selected');
      $(this).closest('.time-slot-wrap').addClass('selected');
      ccTattooTime = $(this).data('time');
    });
    $(document).on('click', '.js-cc-tattoo-continue', function() {
      var $wrap = $(this).closest('.time-slot-wrap');
      var $slot = $wrap.find('.js-cc-tattoo-slot');
      if ($slot.length) {
        $('.js-cc-tattoo-slot').removeClass('selected');
        $('#ccTatTimeSlots .time-slot-wrap').removeClass('selected');
        $slot.addClass('selected');
        $wrap.addClass('selected');
        ccTattooTime = $slot.data('time');
      }
      applyCcTattooTimeSelection();
    });

      renderMainCal();

      if (vivaRestorePayload && vivaRestorePayload.booking_payload) {
        applyBookingPayloadFromRestore(vivaRestorePayload.booking_payload);
        restoreQuestionAnswersToDom();
        updateConnectedUi();
        updateIrisTabVisibility();
        goToStep(4);
        window.vivaRestoreToPaymentStep = false;
        if (typeof window.checkoutSetActivePayTab === 'function') {
          window.checkoutSetActivePayTab('iris');
        }
      }

      document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'hidden') {
          saveBookingDraftToSession();
        }
      });
      window.addEventListener('pagehide', saveBookingDraftToSession);

      $(document).on('input change', '#bdName, #bdEmail, #bdPhone, #bdPhoneCountry, #bdOtpEmail, #bdOtpCode, .js-question-input, .js-select2-question, .js-question-toggle', scheduleBookingDraftSave);
      $(document).on('click', '.single-choice-radio-button, .time-slot-card, .js-cc-consult-slot, .js-cc-tattoo-slot, .consult-type-card', function () {
        scheduleBookingDraftSave();
      });
    });
  </script>
  @include('partials.checkout-stripe-wallets')
  <script>
    window.checkoutStripeWalletConfig = {
      country: @json(strtoupper($userDetail->payout_bank_country ?? 'GR')),
      currency: bookingCurrencyCode.toLowerCase(),
      label: 'InkJin booking',
      getAmountCents: function () {
        return toStripeAmount(getDueNow());
      },
      isPolicyAccepted: function () {
        return $('#agreePolicy').is(':checked');
      },
      getClientSecret: async function (ev) {
        var cardholderName = (ev && ev.payerName)
          ? String(ev.payerName).trim()
          : String($('#inputCardName').val() || $('#bdName').val() || '').trim();
        var response = await fetch(bookpayUrl('/api/public/create-booking-payment-intent'), {
          method: 'POST',
          credentials: 'include',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken
          },
          body: JSON.stringify({
            artist_username: bookingArtistUsername,
            tattoo_slug: bookingTattooSlug,
            // the studio picked: a Bookpay studio's plan can set the booking fee
            studio_id: (typeof selectedStudioId === 'function') ? selectedStudioId() : null,
            guest_spot_id: guestSpotId || null,
            cardholder_name: cardholderName || 'Google Pay'
          })
        });
        var data = await response.json();
        if (!response.ok || !data || !data.client_secret) {
          throw new Error((data && data.message) || 'Unable to initialize payment.');
        }
        return data.client_secret;
      },
      onSuccess: async function (paymentIntentId) {
        goToStep(5);
        $('#processingView').removeClass('hidden');
        $('#confirmationCalendar, #confirmationManaged').addClass('hidden');
        $('#processingText').text('Processing your payment...');
        try {
          var savedBooking = await persistBookingRecord(paymentIntentId);
          applyCalendarConfirmationSuccess(
            savedBooking,
            '#INK-' + String(paymentIntentId || '').replace('pi_', '').slice(-6).toUpperCase()
          );
          $('#processingView').addClass('hidden');
          $('#confirmationCalendar').removeClass('hidden');
        } catch (error) {
          goToStep(4);
          $('#formError').removeClass('hidden').text(error.message || 'Payment succeeded but booking could not be saved.');
        }
      },
      onError: function (error) {
        $('#formError').removeClass('hidden').text(error.message || 'Google Pay payment failed.');
      }
    };

    function klarnaPendingStorageKey() {
      return 'inkjin_klarna_pending:' + bookingArtistUsername + ':' + bookingTattooSlug;
    }

    function syncKlarnaFieldsFromBooking() {
      var nameEl = document.getElementById('inputKlarnaName');
      var emailEl = document.getElementById('inputKlarnaEmail');
      var name = String(bookingConnectedName || $('#bdName').val() || $('#inputCardName').val() || '').trim();
      var email = String(bookingConnectedEmail || $('#bdEmail').val() || '').trim();
      if (nameEl && !String(nameEl.value || '').trim() && name) nameEl.value = name;
      if (emailEl && !String(emailEl.value || '').trim() && email) emailEl.value = email;
    }

    window.checkoutKlarnaConfig = {
      currency: bookingCurrencyCode.toLowerCase(),
      getStripe: function () {
        if (!stripe && typeof mountStripeElements === 'function') mountStripeElements();
        return stripe;
      },
      getAmountCents: function () {
        return toStripeAmount(getDueNow() || 0);
      },
      isPolicyAccepted: function () {
        return !!$('#agreePolicy').is(':checked');
      },
      onReturnStart: function () {
        goToStep(5);
        $('#processingView').removeClass('hidden');
        $('#confirmationCalendar, #confirmationManaged').addClass('hidden');
        $('#processingText').text('Confirming your Klarna payment...');
      },
      beforeRedirect: async function (billing) {
        syncKlarnaFieldsFromBooking();
        try {
          sessionStorage.setItem(klarnaPendingStorageKey(), JSON.stringify({
            booking_payload: buildBookingPayload(),
            billing: billing || null,
            savedAt: Date.now()
          }));
        } catch (e) {}
      },
      getClientSecret: async function (billing) {
        var response = await fetch(bookpayUrl('/api/public/create-booking-payment-intent'), {
          method: 'POST',
          credentials: 'include',
          headers: {
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': csrfToken
          },
          body: JSON.stringify({
            artist_username: bookingArtistUsername,
            tattoo_slug: bookingTattooSlug,
            // the studio picked: a Bookpay studio's plan can set the booking fee
            studio_id: (typeof selectedStudioId === 'function') ? selectedStudioId() : null,
            guest_spot_id: guestSpotId || null,
            cardholder_name: String((billing && billing.name) || '').trim() || 'Klarna',
            phone: bookingPhone()
          })
        });
        var data = await response.json();
        if (!response.ok || !data || !data.client_secret) {
          throw new Error((data && data.message) || 'Unable to initialize Klarna payment.');
        }
        return data.client_secret;
      },
      onSuccess: async function (paymentIntentId) {
        goToStep(5);
        $('#processingView').removeClass('hidden');
        $('#confirmationCalendar, #confirmationManaged').addClass('hidden');
        $('#processingText').text('Confirming your Klarna payment...');
        var payloadOverride = null;
        try {
          var raw = sessionStorage.getItem(klarnaPendingStorageKey());
          if (raw) {
            var parsed = JSON.parse(raw);
            payloadOverride = parsed && parsed.booking_payload ? parsed.booking_payload : null;
          }
        } catch (e) {}
        try {
          var savedBooking = await persistBookingRecord(paymentIntentId, payloadOverride);
          try { sessionStorage.removeItem(klarnaPendingStorageKey()); } catch (e) {}
          if (typeof window.clearBookingDraftSession === 'function') {
            window.clearBookingDraftSession();
          }
          applyCalendarConfirmationSuccess(
            savedBooking,
            '#INK-' + String(paymentIntentId || '').replace('pi_', '').slice(-6).toUpperCase()
          );
          $('#processingView').addClass('hidden');
          $('#confirmationCalendar').removeClass('hidden');
        } catch (error) {
          goToStep(4);
          if (typeof window.checkoutSetActivePayTab === 'function') {
            window.checkoutSetActivePayTab('klarna');
          }
          $('#formError').removeClass('hidden').text(error.message || 'Payment succeeded but booking could not be saved.');
          var klarnaErr = document.getElementById('klarnaFormError');
          if (klarnaErr) {
            klarnaErr.textContent = error.message || 'Payment succeeded but booking could not be saved.';
            klarnaErr.classList.remove('hidden');
          }
        }
      },
      onError: function (error) {
        goToStep(4);
        if (typeof window.checkoutSetActivePayTab === 'function') {
          window.checkoutSetActivePayTab('klarna');
        }
        $('#formError').removeClass('hidden').text(error.message || 'Klarna payment failed.');
      }
    };

    document.getElementById('tabPayKlarna')?.addEventListener('click', syncKlarnaFieldsFromBooking);
  </script>
  <script>
    window.checkoutBootstrapStripeWallets = function () {
      if (typeof mountStripeElements === 'function' && (!stripe || !isStripeMounted)) {
        mountStripeElements();
      }
      if (stripe && stripeElements && typeof window.checkoutInitStripeWallets === 'function') {
        window.checkoutInitStripeWallets(stripe, stripeElements);
      }
    };
  </script>
  @include('partials.checkout-payment-tabs-script')
  @include('partials.checkout-klarna-script')
</body>
</html>
