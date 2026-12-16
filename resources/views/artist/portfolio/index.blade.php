@extends('layouts.new-artist-dashboard-layout')

@section('title', 'My Page')

@php
  $showInstagramUi = true;
  $userDetail = $userDetail ?? auth()->user()?->userDetail;
  $username = trim((string) ($userDetail?->user_name ?? ''));
  $publicPageUrl = $username !== '' ? url('/@'.$username) : null;
  $publicPageHost = 'inkjin.com/@'.($username !== '' ? $username : 'username');
  $quickLinkRows = $username !== '' ? [
    ['suffix' => '', 'label' => $publicPageHost],
    ['suffix' => '#designs', 'label' => $publicPageHost.'#designs'],
    ['suffix' => '#portfolio', 'label' => $publicPageHost.'#portfolio'],
    ['suffix' => '#guest-spots', 'label' => $publicPageHost.'#guest-spots'],
    ['suffix' => '#policies', 'label' => $publicPageHost.'#policies'],
    ['suffix' => '#faq', 'label' => $publicPageHost.'#faq'],
  ] : [];
  $displayPortfolio = (bool) ($displayPortfolio ?? ($userDetail?->display_portfolio ?? true));
  $availabilityStatus = (string) ($userDetail?->availability_status ?? '');
  $similarRequestsBlockedByAvailability = in_array($availabilityStatus, ['closed', 'design_only'], true);
  $igIconPath = 'M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266.057 1.645.069 4.849.069zM12 0C8.741 0 8.333.014 7.053.072 2.695.272.273 2.69.073 7.052.014 8.333 0 8.741 0 12c0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98C8.333 23.986 8.741 24 12 24c3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98C15.668.014 15.259 0 12 0zm0 5.838a6.162 6.162 0 100 12.324 6.162 6.162 0 000-12.324zM12 16a4 4 0 110-8 4 4 0 010 8zm6.406-11.845a1.44 1.44 0 100 2.881 1.44 1.44 0 000-2.881z';
  $instagramImportedCount = $instagramImportedCount ?? 0;
@endphp

@section('styles')
<meta name="csrf-token" content="{{ csrf_token() }}">
<script src="https://cdn.tailwindcss.com?plugins=forms,container-queries"></script>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css">
<link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
@include('partials.page-quick-links-styles')
<style>

    /* Modal */
    .modal-backdrop {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0,0,0,0.6);
      z-index: 200;
      align-items: center;
      justify-content: center;
      opacity: 0;
      transition: opacity 0.3s ease;
    }
    .modal-backdrop.modal-visible { display: flex; }
    .modal-backdrop.modal-visible:not(.modal-open) { pointer-events: none; }
    .modal-backdrop.modal-open { opacity: 1; pointer-events: auto; }
    #deletePortfolioModal.modal-backdrop { z-index: 400; }
    #disconnectInstagramModal.modal-backdrop { z-index: 400; }
    .add-work-modal-inner {
      transform: scale(0.96) translateY(10px);
      opacity: 0;
      transition: transform 0.32s cubic-bezier(0.22, 1, 0.36, 1), opacity 0.28s ease;
    }
    .modal-backdrop.modal-open .add-work-modal-inner {
      transform: scale(1) translateY(0);
      opacity: 1;
    }

    /* Toggle switch */
    .toggle-switch { position: relative; width: 44px; height: 24px; background: #cac4d3; border-radius: 12px; cursor: pointer; transition: background 0.2s; flex-shrink: 0; }
    .toggle-switch.active { background: #310f7a; }
    .toggle-switch::after { content: ''; position: absolute; top: 2px; left: 2px; width: 20px; height: 20px; background: white; border-radius: 50%; transition: transform 0.2s; }
    .toggle-switch.active::after { transform: translateX(20px); }

    .btn-connect-instagram {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.5rem;
      padding: 0.625rem 1.25rem;
      border-radius: 0.75rem;
      font-size: 0.875rem;
      font-weight: 600;
      color: #fff;
      border: 0;
      box-shadow: 0 1px 2px rgba(193, 53, 132, 0.25);
      background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%);
      transition: transform 0.15s ease, filter 0.15s ease, box-shadow 0.15s ease;
      text-decoration: none;
    }
    .btn-connect-instagram:hover {
      filter: brightness(1.05);
      box-shadow: 0 4px 14px rgba(188, 24, 136, 0.35);
      color: #fff;
    }
    .btn-connect-instagram:active {
      transform: scale(0.98);
    }
    .btn-connect-instagram svg {
      width: 1.125rem;
      height: 1.125rem;
      flex-shrink: 0;
    }

    .instagram-status-card {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 1rem;
      padding: 1rem 1.25rem;
      background: #fff;
      border: 1px solid rgba(121, 116, 126, 0.2);
      border-radius: 1rem;
    }
    .instagram-status-icon {
      width: 2.75rem;
      height: 2.75rem;
      border-radius: 0.75rem;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%);
      flex-shrink: 0;
    }
    .instagram-status-icon svg {
      width: 1.25rem;
      height: 1.25rem;
    }
    .instagram-status-avatar {
      position: relative;
      width: 3rem;
      height: 3rem;
      flex-shrink: 0;
    }
    .instagram-status-avatar img {
      width: 3rem;
      height: 3rem;
      border-radius: 9999px;
      object-fit: cover;
      display: block;
      background: #f3f0f6;
      border: 1px solid rgba(121, 116, 126, 0.15);
    }
    .instagram-status-avatar-badge {
      position: absolute;
      right: -2px;
      bottom: -2px;
      width: 1.15rem;
      height: 1.15rem;
      border-radius: 9999px;
      display: flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%);
      border: 2px solid #fff;
      box-shadow: 0 1px 2px rgba(0,0,0,0.12);
    }
    .instagram-status-avatar-badge svg {
      width: 0.65rem;
      height: 0.65rem;
    }
    .instagram-status-actions {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 0.5rem;
      margin-left: auto;
    }
    .btn-ig-refresh {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 0.35rem;
      padding: 0.5rem 1rem;
      border-radius: 0.75rem;
      font-size: 0.875rem;
      font-weight: 600;
      color: #1c1b1f;
      background: #fff;
      border: 1px solid rgba(121, 116, 126, 0.3);
      transition: background 0.15s ease;
    }
    .btn-ig-refresh:hover { background: #f7f2fa; }
    .btn-ig-disconnect {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      padding: 0.5rem 1rem;
      border-radius: 0.75rem;
      font-size: 0.875rem;
      font-weight: 600;
      color: #b3261e;
      background: #fff;
      border: 1px solid rgba(121, 116, 126, 0.3);
      transition: background 0.15s ease;
    }
    .btn-ig-disconnect:hover { background: #fceeee; }

    body.ig-import-lock #mobileSidebar,
    body.ig-import-lock #mobileMenuBtn,
    body.ig-import-lock .tabs,
    body.ig-import-lock .tabs a,
    body.ig-import-lock #btnAddWork,
    body.ig-import-lock #btnConnectInstagram,
    body.ig-import-lock #btnInstagramRefresh,
    body.ig-import-lock #btnInstagramDisconnect,
    body.ig-import-lock .btn-toggle-portfolio-visibility,
    body.ig-import-lock .portfolio-drag-handle {
      pointer-events: none !important;
      opacity: 0.55;
    }
    body.ig-import-lock #mobileSidebar a,
    body.ig-import-lock #mobileSidebar button {
      pointer-events: none !important;
    }
    body.ig-import-lock #instagramImportModal {
      pointer-events: auto;
      opacity: 1;
    }

    #instagramImportModal .ig-progress-track {
      height: 8px;
      border-radius: 999px;
      background: #efe7f4;
      overflow: hidden;
    }
    #instagramImportModal .ig-progress-bar {
      height: 100%;
      width: 0%;
      border-radius: 999px;
      background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%);
      transition: width 0.25s ease;
    }
    #igImportSpinner.animate-spin {
      animation: ig-spin 1s linear infinite;
    }
    @keyframes ig-spin {
      to { transform: rotate(360deg); }
    }

    /* Toggle badge pills */
    .toggle-badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 8px; border-radius: 8px; font-size: 11px; font-weight: 600; transition: all 0.2s; cursor: pointer; user-select: none; }
    .toggle-badge.on { background: #e8ddff; color: #310f7a; }
    .toggle-badge.off { background: #f2ecf5; color: #7a7583; }
    .toggle-badge .material-symbols-outlined { font-size: 14px; }

    /* Info tag */
    .info-tag { background: #e8ddff; color: #310f7a; }

    /* Portfolio card */
    .portfolio-card { transition: all 0.15s ease; }
    .portfolio-card:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.08); transform: translateY(-1px); }
    .portfolio-ig-badge {
      position: absolute;
      top: 0.75rem;
      left: 0.75rem;
      width: 2rem;
      height: 2rem;
      border-radius: 0.625rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #fff;
      background: linear-gradient(45deg, #f09433 0%, #e6683c 25%, #dc2743 50%, #cc2366 75%, #bc1888 100%);
      box-shadow: 0 2px 8px rgba(0,0,0,0.25);
      z-index: 2;
    }
    .portfolio-ig-badge svg {
      width: 1rem;
      height: 1rem;
    }
    .portfolio-drag-handle {
      position: absolute;
      top: 0.75rem;
      right: 0.75rem;
      z-index: 3;
      width: 2rem;
      height: 2rem;
      border-radius: 0.625rem;
      display: inline-flex;
      align-items: center;
      justify-content: center;
      color: #1c1b1f;
      background: rgba(255, 255, 255, 0.92);
      border: 0;
      box-shadow: 0 1px 4px rgba(0,0,0,0.18);
      cursor: grab;
    }
    .portfolio-drag-handle:active { cursor: grabbing; }
    .portfolio-drag-handle .material-symbols-outlined { font-size: 1.125rem; }
    .portfolio-card.sortable-ghost { opacity: 0.45; }
    .portfolio-card.sortable-chosen { cursor: grabbing; box-shadow: 0 8px 24px rgba(0,0,0,0.12); }

    /* Tag pill */
    .tag-pill { display: inline-block; padding: 2px 8px; border-radius: 6px; font-size: 11px; font-weight: 600; background: #f2ecf5; color: #494552; }

    /* Other styles chip picker */
    .style-chip {
      display: inline-flex;
      align-items: center;
      gap: 4px;
      padding: 8px 12px;
      border-radius: 12px;
      font-size: 12px;
      font-weight: 600;
      border: 1px solid rgba(122, 117, 131, 0.35);
      background: #fff;
      color: #494552;
      cursor: pointer;
      transition: border-color 0.2s, background 0.2s, color 0.2s, box-shadow 0.2s, transform 0.15s;
    }
    .style-chip:hover:not(:disabled) {
      border-color: rgba(26, 26, 26, 0.35);
      background: #f8f1fb;
    }
    .style-chip.is-selected {
      border-color: #310f7a;
      background: #e8ddff;
      color: #310f7a;
      box-shadow: 0 1px 2px rgba(49, 15, 122, 0.12);
    }
    .style-chip:disabled {
      opacity: 0.42;
      cursor: not-allowed;
    }
    .style-chip .style-chip-check {
      display: none;
      font-size: 15px;
      font-variation-settings: 'FILL' 0, 'wght' 600, 'GRAD' 0, 'opsz' 20;
    }
    .style-chip.is-selected .style-chip-check { display: inline-flex; }

    /* Mobile overflow fixes */
    @media (max-width: 1023px) {
      .main-content { overflow-x: hidden; padding: 16px; padding-top: 70px; }
      body { overflow-x: hidden; }
    }

    /* Image crop modal must sit above Add Work (z-index 500) */
    .crop-modal-backdrop {
      display: none;
      position: fixed;
      inset: 0;
      z-index: 600;
      background: rgba(0, 0, 0, 0.78);
      align-items: center;
      justify-content: center;
      padding: 16px;
    }
    .crop-modal-backdrop.is-open { display: flex; }
    .crop-modal-inner {
      width: 100%; max-width: 560px; max-height: min(92vh, 900px);
      display: flex; flex-direction: column;
      background: #fff; border-radius: 22px;
      box-shadow: 0 20px 60px rgba(0,0,0,.25); overflow: hidden;
    }
    #workCropModal .mh{
      padding:22px 24px 14px;border-bottom:1px solid #F0EAF2;
      display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-shrink:0
    }
    #workCropModal .mh h2{font-size:18px;font-weight:800;margin:0}
    #workCropModal .mx{
      border:0;background:none;cursor:pointer;color:var(--muted);
      width:36px;height:36px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center
    }
    #workCropModal .mx:hover{background:#F7F3F9;color:var(--ink)}
    #workCropModal .mf{
      display:flex;gap:10px;justify-content:flex-end;padding:16px 24px;
      background:#FCF6FE;border-top:1px solid #F0E4F5;flex-shrink:0
    }
    #workCropModal .mf .btn{min-width:120px;justify-content:center}
    .cropper-stage-wrap {
      flex: 1;
      min-height: 200px;
      max-height: min(58vh, 520px);
      background: #1a1a1a;
      border-radius: 12px;
      overflow: hidden;
      margin: 12px 16px;
    }
    .cropper-stage-wrap img { max-height: min(58vh, 520px); display: block; }
    .cropper-stage-wrap .cropper-container,
    .cropper-stage-wrap .cropper-wrap-box,
    .cropper-stage-wrap .cropper-canvas img { max-height: min(58vh, 520px); }

    /* Select2 (Add Work modal — dropdown on body so it is not clipped by overflow) */
    #addWorkModal .select2-container { width: 100% !important; z-index: 1; }
    .select2-container--open { z-index: 10060 !important; }
    #addWorkModal .select2-container--default .select2-selection--single {
      min-height: 46px;
      padding: 4px 10px;
      border-radius: 0.75rem;
      border: 1px solid rgba(202,196,211,0.5) !important;
      background: #fff !important;
    }
    #addWorkModal .select2-container--default .select2-selection--single .select2-selection__rendered {
      line-height: 2.15rem;
      padding-left: 2px;
      color: #1c1b21;
      font-size: 0.875rem;
    }
    #addWorkModal .select2-container--default .select2-selection--single .select2-selection__arrow { height: 44px; }
    #addWorkModal .select2-container--default.select2-container--focus .select2-selection--single,
    #addWorkModal .select2-container--default.select2-container--open .select2-selection--single {
      border-color: rgba(26, 26, 26, 0.35) !important;
      box-shadow: 0 0 0 2px rgba(26, 26, 26, 0.12);
    }
    .select2-dropdown { border-radius: 0.75rem; border-color: rgba(202,196,211,0.5); overflow: hidden; }
    .select2-container--default .select2-results__option--highlighted[aria-selected] { background-color: #1a1a1a !important; }
    .select2-container--default .select2-search--dropdown .select2-search__field {
      border-radius: 0.5rem;
      border-color: rgba(202,196,211,0.5);
    }

    /* Portfolio modal — image frame sizes to preview (intrinsic image bounds) */
    .work-image-upload {
      margin-left: auto;
      margin-right: auto;
      transition: border-color 0.2s, box-shadow 0.2s, background 0.2s;
    }
    .work-image-upload--empty {
      width: 100%;
      max-width: 20rem;
      min-height: 220px;
    }
    .work-image-upload--has-image {
      width: fit-content;
      max-width: 100%;
      border-style: solid;
      border-color: rgba(202, 196, 211, 0.55);
      box-shadow: 0 1px 4px rgba(0, 0, 0, 0.06);
    }
    .work-image-upload--has-image:hover {
      border-color: rgba(26, 26, 26, 0.28);
    }
    .work-image-upload-preview-wrap {
      position: relative;
      line-height: 0;
      background: transparent;
      overflow: hidden;
    }
    #workImagePreviewImg.work-image-preview-img {
      display: block;
      width: auto;
      height: auto;
      max-width: min(100%, 22rem);
      max-height: min(65vh, 420px);
    }
    .work-ai-overlay {
      display: none;
      position: absolute;
      inset: 0;
      z-index: 5;
      align-items: center;
      justify-content: center;
      flex-direction: column;
      gap: 0.5rem;
      background: rgba(28, 27, 33, 0.55);
      color: #fff;
      text-align: center;
      padding: 1rem;
      pointer-events: none;
      border-radius: 1rem;
    }
    .work-image-upload.ai-busy .work-ai-overlay { display: flex; }
    .work-ai-overlay .material-symbols-outlined {
      font-size: 28px;
      animation: work-ai-pulse 1.1s ease-in-out infinite;
    }
    @keyframes work-ai-pulse {
      0%, 100% { opacity: 0.55; transform: scale(0.96); }
      50% { opacity: 1; transform: scale(1); }
    }

    /* My Page portfolio chrome */
    .mp-pf .tog{width:38px;height:22px;border-radius:12px;background:#D9D2DD;position:relative;flex-shrink:0;cursor:pointer;border:0}
    .mp-pf .tog:after{content:'';position:absolute;width:16px;height:16px;border-radius:50%;background:#fff;top:3px;left:3px;transition:left .15s}
    .mp-pf .tog.on{background:var(--pri)}.mp-pf .tog.on:after{left:19px}
    .mp-pf .tog:disabled{opacity:.55;cursor:not-allowed}
    .mp-pf .mp-toast{position:fixed;top:22px;right:24px;background:#1A1A1A;color:#fff;padding:12px 18px;border-radius:10px;font-weight:600;font-size:14px;z-index:400;box-shadow:0 10px 30px rgba(0,0,0,.22);display:flex;gap:10px;align-items:center;opacity:0;transform:translateX(calc(100% + 40px));transition:opacity .25s,transform .35s;pointer-events:none}
    .mp-pf .mp-toast.on{opacity:1;transform:none}
    .mp-pf .mp-toast .ms{color:#3DD68C;font-size:20px}
    .mp-pf .pgrid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px}
    .mp-pf .pcard{overflow:hidden;cursor:grab;transition:opacity .15s,box-shadow .15s}
    .mp-pf .pcard.dragging,.mp-pf .pcard.sortable-ghost{opacity:.4}
    .mp-pf .pcard.sortable-chosen{cursor:grabbing;box-shadow:0 8px 24px rgba(0,0,0,.12)}
    .mp-pf .pimg{height:220px;background:#EEE center/cover;position:relative}
    .mp-pf .igb{position:absolute;top:10px;left:10px;width:24px;height:24px;border-radius:7px;background:linear-gradient(45deg,#F58529,#DD2A7B,#8134AF);display:flex;align-items:center;justify-content:center;z-index:2}
    .mp-pf .phd{position:absolute;top:10px;right:10px;background:#fff;border-radius:7px;padding:3px;border:0;cursor:grab;z-index:3;display:inline-flex;align-items:center;justify-content:center;box-shadow:0 1px 4px rgba(0,0,0,.12)}
    .mp-pf .phd .ms{font-size:18px}
    .mp-pf .phd:active{cursor:grabbing}
    .mp-pf .pcard.off .pimg{filter:grayscale(1);opacity:.55}
    .mp-pf .ptags{display:flex;flex-wrap:wrap;gap:5px}
    .mp-pf .pst{background:#EDE7F1;color:#1A1A1A;border-radius:6px;padding:3px 8px;font-size:11.5px;font-weight:600}
    .mp-pf .ptg{background:#F6F2F8;color:#5A5360;border-radius:6px;padding:2px 7px;font-size:11px}
    .mp-pf .pic{border:0;background:none;cursor:pointer;padding:2px;color:#5A5360;display:inline-flex}
    .mp-pf .pic .ms{font-size:18px}
    .mp-pf .igcard{display:flex;align-items:center;gap:14px;padding:14px 18px;margin-bottom:14px}
    .mp-pf .igav{width:40px;height:40px;border-radius:50%;background:#1A1A1A;color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:12px;position:relative;flex-shrink:0;overflow:hidden}
    .mp-pf .igav img{width:100%;height:100%;object-fit:cover}
    .mp-pf .igav .igb{top:auto;left:auto;right:-4px;bottom:-4px;width:18px;height:18px;border-radius:5px}
    .mp-pf .igbtn{border:1px solid var(--line);background:#fff;border-radius:10px;padding:8px 13px;font:inherit;font-size:13px;font-weight:600;cursor:pointer;display:inline-flex;gap:6px;align-items:center;text-decoration:none;color:var(--ink)}
    .mp-pf .igbtn .ms{font-size:17px}
    .mp-pf .igbtn.red{color:#C62828;border-color:#F3C9C9}
    .mp-pf .igconn{background:linear-gradient(90deg,#F58529,#DD2A7B,#8134AF);color:#fff;border:0;padding:9px 14px}
    .mp-pf .igconn:hover{color:#fff;filter:brightness(1.05)}
    .mp-pf .ignote{display:flex;gap:10px;align-items:flex-start;background:#F4EEFB;border:1px solid #E4D6F5;border-radius:12px;padding:11px 14px;font-size:13px;line-height:1.5;color:#3a3a3a;margin:0 0 16px}
    .mp-pf .ignote .ms{font-size:18px;color:#5B2A94;margin-top:1px}
    .mp-pf .pff{display:inline-flex;background:#F1ECF3;border-radius:10px;padding:3px}
    .mp-pf .pff button{font:inherit;font-weight:600;font-size:12.5px;border:0;background:none;padding:6px 11px;border-radius:8px;cursor:pointer;color:#6F6874}
    .mp-pf .pff button.on{background:#fff;color:#1A1A1A;box-shadow:0 1px 3px rgba(0,0,0,.1)}
    .mp-pf .pff span{color:#9A93A0;font-weight:600;margin-left:4px}
    .mp-pf .secsw .ic{width:38px;height:38px;border-radius:10px;background:var(--chip);display:flex;align-items:center;justify-content:center;flex-shrink:0}
    .mp-pf .secsw .ic .ms{font-size:20px}
    @media(max-width:1000px){.mp-pf .pgrid{grid-template-columns:repeat(2,1fr)}}
    @media(max-width:600px){.mp-pf .pgrid{grid-template-columns:1fr}.mp-pf .igcard{flex-wrap:wrap}.mp-pf .pfhead{flex-direction:column;align-items:flex-start!important;gap:12px}.mp-pf .mp-toast{left:16px;right:16px;top:74px}}


    /* Add work modal (C03) */
    #addWorkModal.aw-ov{z-index:500;background:rgba(20,10,30,.45);padding:16px;align-items:center}
    #addWorkModal .modal.xl{
      width:min(1040px,100%);max-width:100%;max-height:calc(100vh - 48px);max-height:calc(100dvh - 48px);
      background:#fff;border-radius:22px;box-shadow:0 20px 60px rgba(0,0,0,.25);
      display:flex;flex-direction:column;overflow:hidden;opacity:1;transform:none
    }
    #addWorkModal .mh{padding:22px 24px 14px;border-bottom:1px solid #F0EAF2;display:flex;align-items:flex-start;justify-content:space-between;gap:12px;flex-shrink:0}
    #addWorkModal .mh h2{font-size:18px;font-weight:800;margin:0}
    #addWorkModal .mx{border:0;background:none;cursor:pointer;color:var(--muted);width:36px;height:36px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center}
    #addWorkModal .mx:hover{background:#F7F3F9;color:var(--ink)}
    #addWorkModal .mb{padding:18px 24px;flex:1 1 auto;min-height:0;overflow-y:auto;overscroll-behavior:contain}
    #addWorkModal .mf{display:flex;gap:10px;justify-content:flex-end;padding:16px 24px;background:#FCF6FE;border-top:1px solid #F0E4F5;flex-shrink:0}
    #addWorkModal .mf .btn{min-width:120px;justify-content:center}
    #addWorkModal .aw-grid{grid-template-columns:300px 1fr;gap:26px;align-items:start}
    #addWorkModal .aw-half{grid-template-columns:1fr 1fr;gap:12px}
    #addWorkModal .ai{display:inline-flex;align-items:center;gap:3px;background:#F3E8FF;color:#6A2BB8;border-radius:6px;font-size:10.5px;font-weight:700;padding:1px 6px;margin-left:6px;vertical-align:middle}
    #addWorkModal .ai .ms{font-size:12px}
    #addWorkModal .cnt2{margin-left:auto;background:#F0EDF2;border-radius:6px;font-size:10.5px;font-weight:700;padding:2px 7px;color:#6F6874}
    #addWorkModal .chip.style-chip{cursor:pointer;font:inherit}
    #addWorkModal .chip.style-chip.is-selected,#addWorkModal .chip.style-chip.sel{background:#F3E8FF;border-color:#3E007C;color:#3E007C}
    #addWorkModal .chip.style-chip:disabled{opacity:.42;cursor:not-allowed}
    #addWorkModal .chip.style-chip .style-chip-check{display:none}
    #addWorkModal .aw-banner{border:1px solid #F3C9C9;background:#FDECEC;color:#C62828;border-radius:12px;padding:10px 12px;font-size:12.5px;margin-bottom:14px}
    #addWorkModal .work-field-error{color:#C62828;font-size:12px;margin-top:6px}
    #addWorkModal .aw-img{border-radius:14px;overflow:hidden;position:relative;cursor:pointer}
    #addWorkModal .aw-img.work-image-upload--empty{border:1.5px dashed var(--line);background:#FAF7FB;aspect-ratio:3/4;display:flex;align-items:center;justify-content:center}
    #addWorkModal .aw-img.work-image-upload--has-image{border:1px solid var(--line);aspect-ratio:auto;width:100%;max-width:300px}
    #addWorkModal .aw-img-empty{display:flex;flex-direction:column;align-items:center;justify-content:center;gap:6px;padding:24px;text-align:center}
    #addWorkModal .aw-img-empty .ms{font-size:36px;color:var(--faint)}
    #addWorkModal .aw-img-empty b{font-size:14px}
    #addWorkModal .aw-img-frame{aspect-ratio:3/4;background:#EEE;position:relative;overflow:hidden;border-radius:14px}
    #addWorkModal .aw-img-frame img{width:100%;height:100%;object-fit:cover;display:block}
    #addWorkModal .aw-ai-pill{position:absolute;left:10px;bottom:10px;background:#fff;color:#6A2BB8;z-index:2}
    #addWorkModal .aw-ai-pill .ms{font-size:14px}
    #addWorkModal .aw-img-meta{justify-content:space-between;margin-top:10px}
    #addWorkModal .aw-replace{border:0;background:none;font:inherit;font-size:12.5px;font-weight:600;color:var(--ink);cursor:pointer;padding:0}
    #addWorkModal .aw-replace:hover{color:var(--pri)}
    #addWorkModal .hidden{display:none!important}
    #addWorkModal .tog.toggle-switch{width:38px;height:22px;border-radius:12px;background:#D9D2DD;position:relative;flex-shrink:0;cursor:pointer}
    #addWorkModal .tog.toggle-switch::after{content:'';position:absolute;width:16px;height:16px;border-radius:50%;background:#fff;top:3px;left:3px;transition:left .15s;transform:none}
    #addWorkModal .tog.toggle-switch.active,#addWorkModal .tog.toggle-switch.on{background:var(--pri)}
    #addWorkModal .tog.toggle-switch.active::after,#addWorkModal .tog.toggle-switch.on::after{left:19px;transform:none}
    #addWorkModal select.in{appearance:auto;-webkit-appearance:menulist}
    #addWorkModal textarea.in{display:block;line-height:1.45;padding:10px 13px}
    #addWorkModal .select2-container--default .select2-selection--single{
      min-height:40px;padding:4px 8px;border-radius:10px;border:1px solid var(--line)!important;background:#fff!important
    }
    #addWorkModal .select2-container--default .select2-selection--single .select2-selection__rendered{line-height:30px;padding-left:4px;font-size:13.5px;color:var(--ink)}
    #addWorkModal .select2-container--default .select2-selection--single .select2-selection__arrow{height:38px}
    @media (max-width:900px){
      #addWorkModal .aw-grid{grid-template-columns:1fr!important}
      #addWorkModal .aw-img.work-image-upload--empty,#addWorkModal .aw-img.work-image-upload--has-image{max-width:200px;margin:0 auto}
      #addWorkModal .aw-half{grid-template-columns:1fr!important}
      #addWorkModal .mf{flex-wrap:wrap}
      #addWorkModal .mf .btn{flex:1}
    }

    #addWorkModal .in{
      background:#fff;border:1px solid var(--line);border-radius:10px;padding:10px 13px;
      font-family:inherit;font-size:13.5px;font-weight:400;line-height:normal;
      display:flex;align-items:center;gap:8px;min-height:40px;width:100%;color:var(--ink);outline:none
    }
    #addWorkModal .in > input,
    #addWorkModal .in > input[type="number"],
    #addWorkModal .in > input[type="text"]{
      border:0!important;outline:none!important;box-shadow:none!important;
      background:transparent!important;padding:0!important;margin:0!important;
      min-height:0!important;height:auto!important;width:100%;min-width:0;
      font:inherit;font-size:inherit;font-weight:inherit;line-height:inherit;color:inherit;
      border-radius:0!important;-webkit-appearance:none!important;appearance:textfield!important
    }
    #addWorkModal .in > input:focus,
    #addWorkModal .in > input:focus-visible{
      border:0!important;outline:none!important;box-shadow:none!important
    }
    #addWorkModal .in > input[type="number"]::-webkit-inner-spin-button,
    #addWorkModal .in > input[type="number"]::-webkit-outer-spin-button{
      -webkit-appearance:none!important;margin:0
    }

</style>
@endsection

@section('content')
<div class="mp-pf">
  <div class="head">
          <div>
      <h1>
        My Page
        <a class="help-q" href="https://help.inkjin.com/en/articles/17201295-dashboard-my-page-portfolio" target="_blank" rel="noopener" title="Help with this page" aria-label="Help with this page">
          <span class="ms">help</span>
        </a>
      </h1>
      <div class="sub">Everything clients see on your booking page.</div>
          </div>
    <div class="btns">
      @include('partials.page-quick-links', [
        'qlPublicUrl' => $publicPageUrl,
        'qlDisplayHost' => $publicPageHost,
        'qlRows' => $quickLinkRows,
        'qlButtonLabel' => 'My Page links',
        'qlButtonClass' => 'btn',
      ])
        </div>
      </div>

  @include('artist.partials.my-page-tabs', [
    'myPageTab' => 'portfolio',
    'designsCount' => $designsCount ?? 0,
    'portfolioCount' => $portfolioCount ?? $portfolios->count(),
    'faqCount' => $faqCount ?? 0,
  ])

  @if (session('success'))
    <div class="note" style="margin-bottom:14px">{{ session('success') }}</div>
  @endif
  @if (session('error'))
    <div class="note" style="margin-bottom:14px;border-color:#F3C9C9;background:#FDECEC;color:#C62828">{{ session('error') }}</div>
  @endif

  @if ($similarRequestsBlockedByAvailability)
    <div class="note" style="margin-bottom:14px" role="status">
      <span class="ms">visibility_off</span>
      <span style="flex:1;min-width:0;line-height:1.45">
        Clients cannot request similar tattoos until you open your books.
        <a href="{{ route('availability.index') }}?tab=status" style="color:inherit;font-weight:700;text-decoration:underline;text-underline-offset:2px">Update Schedule &gt; Availability</a>
      </span>
      </div>
  @endif

  <div class="card secsw" style="display:flex;align-items:center;gap:14px;padding:14px 18px;margin-bottom:16px">
    <div class="ic"><span class="ms">visibility</span></div>
    <div style="flex:1">
      <b style="font-size:14.5px">Show Portfolio on my page</b>
      <div class="faint secsub" id="displayPortfolioSub" style="font-size:12.5px;margin-top:2px">
        {{ $displayPortfolio
          ? 'Clients see the Portfolio tab on your booking page.'
          : 'Hidden. Clients don’t see the Portfolio tab. Your portfolio stays saved here.' }}
        </div>
      </div>
    <button type="button" class="tog {{ $displayPortfolio ? 'on' : '' }}" id="displayPortfolioTog" data-own="1" role="switch" aria-checked="{{ $displayPortfolio ? 'true' : 'false' }}" aria-label="Show Portfolio on my page"></button>
          </div>

  <div class="row pfhead" style="justify-content:space-between;margin-bottom:14px">
    <div>
      <b style="font-size:15px">Show your best work to attract new clients</b>
      <div class="faint" id="pfsub" style="font-size:12.5px;margin-top:2px">
        @if ($showInstagramUi && !empty($instagramConnected))
          Add work to upload images yourself. Refresh to pull in your latest posts from Instagram.
        @elseif ($showInstagramUi)
          Add work to upload images yourself. Connect Instagram to import posts (needs an Instagram Business or Creator account).
              @else
          Add work to upload an image yourself.
              @endif
            </div>
    </div>
    <div class="btns">
      @if ($showInstagramUi && empty($instagramConnected))
        <a href="{{ route('instagram.connect') }}" id="btnConnectInstagram" class="igbtn igconn">
          <span class="ms">photo_camera</span>Connect Instagram
        </a>
      @endif
      <button type="button" id="btnAddWork" class="btn"><span class="ms">add</span>Add work</button>
        </div>
      </div>

  @if ($showInstagramUi && !empty($instagramConnected))
  <div class="card igcard" id="igcard">
    @if (!empty($instagramProfilePictureUrl))
      <div class="igav">
        <img src="{{ $instagramProfilePictureUrl }}" alt="{{ !empty($instagramUsername) ? '@'.ltrim((string) $instagramUsername, '@') : 'Instagram profile' }}" loading="lazy" referrerpolicy="no-referrer">
        <span class="igb" aria-hidden="true">
          <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="#fff" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="#fff" stroke="none"/></svg>
              </span>
          </div>
              @else
      <div class="igav" aria-hidden="true">IG
        <span class="igb">
          <svg viewBox="0 0 24 24" width="10" height="10" fill="none" stroke="#fff" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1" fill="#fff" stroke="none"/></svg>
        </span>
            </div>
              @endif
    <div style="flex:1;min-width:180px">
      <div class="row" style="gap:8px">
        <b>Instagram</b>
        <span class="pill g">Connected</span>
            </div>
      <div class="faint" style="font-size:12.5px;margin-top:2px" id="instagramImportedMeta">
        <span id="instagramImportedCountLabel">{{ $instagramImportedCount }} {{ $instagramImportedCount === 1 ? 'post' : 'posts' }} imported</span>
        @if (!empty($instagramUsername))
          · Connected account: {{ '@'.ltrim((string) $instagramUsername, '@') }}
        @endif
            </div>
        </div>
    <div class="row" style="gap:8px">
      <button type="button" class="igbtn" id="btnInstagramRefresh"
        data-start-url="{{ route('instagram.import-portfolio.start') }}"
        data-next-url="{{ route('instagram.import-portfolio.next') }}">
        <span class="ms">refresh</span>Refresh
      </button>
      <form method="POST" action="{{ route('instagram.disconnect') }}" id="formInstagramDisconnect" style="margin:0">
        @csrf
        <button type="button" id="btnInstagramDisconnect" class="igbtn red">Disconnect</button>
      </form>
    </div>
  </div>
  <div class="ignote" id="ignote">
    <span class="ms">info</span>
    <span><b>Refresh brings in your new Instagram posts.</b> To keep a post off your page, turn off <b>Visible</b> or delete it. Hidden posts stay hidden after a refresh. Deleted posts may come back if you refresh from Instagram again.</span>
            </div>
            @endif

  <div id="pflist">
    @if ($portfolios->isNotEmpty())
    <div class="row" style="justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:12px">
      <div class="faint" style="font-size:12.5px">
        <span class="ms" style="font-size:16px;vertical-align:-3px">drag_indicator</span>
        Drag pieces to change the order they appear on your page.
            </div>
      <div class="pff" id="pfFilter" role="radiogroup" aria-label="Show">
        <button type="button" role="radio" data-f="all" class="on" aria-checked="true">All <span id="pfFilterAllCnt"></span></button>
        <button type="button" role="radio" data-f="vis" aria-checked="false">Visible <span id="pfFilterVisCnt"></span></button>
        <button type="button" role="radio" data-f="hid" aria-checked="false">Hidden <span id="pfFilterHidCnt"></span></button>
          </div>
        </div>
    @endif

    <div id="portfolioGrid" class="pgrid">
      @forelse ($portfolios as $portfolio)
        @include('artist.portfolio._card', ['portfolio' => $portfolio, 'sizeUnit' => $sizeUnit ?? 'cm'])
        @empty
        <div class="col-span-full" id="portfolioEmptyState" style="grid-column:1/-1;padding:48px 22px;text-align:center;border:1px dashed var(--line);border-radius:16px;background:#fff">
          <span class="ms" style="font-size:36px;color:var(--faint)">photo_library</span>
          <div style="font-weight:700;margin-top:10px">No portfolio pieces yet</div>
          <div class="faint" style="font-size:12.5px;margin-top:4px">Add your first work with the button above.</div>
        </div>
        @endforelse
      </div>
    </div>

  <div class="mp-toast" id="mpToast" role="status"><span class="ms">check_circle</span><span id="mpToastText">Saved</span></div>
</div>

  <!-- Instagram Import Progress Modal -->
  <div class="modal-backdrop" id="instagramImportModal" aria-hidden="true">
    <div class="add-work-modal-inner bg-white rounded-2xl w-full max-w-sm mx-4 shadow-2xl overflow-hidden">
      <div class="px-6 py-5 border-b border-outline-variant/15">
        <h3 class="text-lg font-bold text-on-surface">Importing from Instagram</h3>
      </div>
      <div class="p-6 space-y-4">
        <div class="flex items-center gap-3">
          <span class="material-symbols-outlined text-primary animate-spin text-2xl" id="igImportSpinner">progress_activity</span>
          <div class="min-w-0">
            <p class="text-sm font-semibold text-on-surface" id="igImportStatus">Preparing…</p>
            <p class="text-xs text-on-surface-variant mt-0.5" id="igImportDetail">Please wait while we pull your latest images.</p>
          </div>
        </div>
        <div class="ig-progress-track" aria-hidden="true">
          <div class="ig-progress-bar" id="igImportProgressBar"></div>
        </div>
        <p class="text-center text-sm font-bold text-on-surface tabular-nums" id="igImportCount">0 / 0</p>
      </div>
    </div>
  </div>

  <!-- Add Work Modal -->
  <div class="modal-backdrop aw-ov" id="addWorkModal" aria-hidden="true" role="dialog" aria-modal="true" aria-labelledby="addWorkModalTitle">
    <div class="modal xl add-work-modal-inner">
      <div class="mh">
        <div>
          <h2 id="addWorkModalTitle">Add work</h2>
          <div class="muted" id="addWorkModalSubtitle" style="font-size:13.5px;margin-top:4px">Upload a photo of a finished tattoo. AI fills in what it can.</div>
      </div>
        <button type="button" class="mx" id="btnCloseAddWork" aria-label="Close"><span class="ms">close</span></button>
      </div>
      <div class="mb">
        <input type="hidden" id="workPortfolioId" value="">
        <input type="hidden" id="workPortfolioUpdateUrl" value="">
        <div id="workFormBanner" class="hidden aw-banner"></div>

        <div class="grid aw-grid">
          <div class="work-field-section" data-work-field="image">
            <div id="workImageUpload" class="aw-img work-image-upload work-image-upload--empty" role="button" tabindex="0">
              <div id="workImageUploadEmpty" class="aw-img-empty">
                <span class="ms">cloud_upload</span>
                <b>Drop image here</b>
                <span class="faint">or click to browse · PNG, JPG up to 10MB</span>
              </div>
              <div id="workImageUploadPreview" class="hidden aw-img-preview">
                <div class="aw-img-frame">
                  <img id="workImagePreviewImg" src="" alt="Selected work preview">
                  <span id="workAiFilledPill" class="pill nd aw-ai-pill" hidden>
                    <span class="ms">auto_awesome</span><span id="workAiFilledText">AI filled</span>
                  </span>
            </div>
              </div>
              <div class="work-ai-overlay" aria-live="polite">
                <span class="ms">auto_awesome</span>
                <p>Filling empty fields with AI…</p>
            </div>
          </div>
            <div class="row aw-img-meta">
              <span class="faint" style="font-size:12px">1080 × 1440 · 3:4</span>
              <button type="button" class="aw-replace" id="btnReplaceWorkImage">Upload image</button>
          </div>
          <input type="file" id="workImage" name="workImage" accept="image/*,image/heic,image/heif,.heic,.heif,.hif" class="hidden">
          <input type="hidden" id="workImageData" name="workImageData" value="">
            <p class="hidden work-field-error" data-error-for="image"></p>
        </div>

          <div class="aw-fields">
            <div class="work-field-section" data-work-field="is_active">
              <div class="row" style="gap:8px">
                <div id="workToggleVisibility" class="tog toggle-switch active on" role="switch" aria-checked="true"></div>
                <span style="font-size:13.5px;font-weight:600">Visible on my page</span>
        </div>
              <p class="hidden work-field-error" data-error-for="is_active"></p>
        </div>

            <div class="work-field-section" data-work-field="title" style="margin-top:16px">
              <div class="row" style="margin-bottom:6px">
                <label class="fl" for="workTitle" style="margin:0">Title<span class="ai"><span class="ms">auto_awesome</span>AI</span></label>
            </div>
              <input class="in" type="text" id="workTitle" name="workTitle" placeholder="e.g., Koi Fish Half Sleeve" autocomplete="off">
              <p class="hidden work-field-error" data-error-for="title"></p>
          </div>

            <div class="work-field-section" data-work-field="description" style="margin-top:16px">
              <div class="row" style="margin-bottom:6px">
                <label class="fl" for="workDescription" style="margin:0">Description <span class="faint" style="font-weight:500">(optional)</span><span class="ai"><span class="ms">auto_awesome</span>AI</span></label>
        </div>
              <textarea class="in" id="workDescription" name="workDescription" rows="3" placeholder="Describe this piece…" style="min-height:58px;align-items:flex-start;resize:vertical"></textarea>
              <p class="hidden work-field-error" data-error-for="description"></p>
            </div>

            <div class="work-field-section" data-work-field="primary_style" style="margin-top:16px">
              <div class="row" style="margin-bottom:6px">
                <label class="fl" for="workPrimaryStyle" style="margin:0">Primary style<span class="ai"><span class="ms">auto_awesome</span>AI</span></label>
              </div>
              <select id="workPrimaryStyle" name="workPrimaryStyle" class="in js-portfolio-modal-select2">
            <option value="">Select style…</option>
            @foreach ($styles as $style)
            <option value="{{ $style }}">{{ $style }}</option>
            @endforeach
          </select>
              <p class="hidden work-field-error" data-error-for="primary_style"></p>
        </div>

            <div class="work-field-section" data-work-field="other_styles" style="margin-top:16px">
              <div class="row" style="margin-bottom:6px">
                <span class="fl" style="margin:0">Other styles<span class="ai"><span class="ms">auto_awesome</span>AI</span></span>
                <span class="cnt2"><span id="workOtherStylesCount">0</span> / 2</span>
          </div>
              <div class="chips" id="workOtherStylesChips" role="group" aria-label="Other tattoo styles">
            @foreach ($styles as $style)
                <button type="button" class="chip style-chip" data-value="{{ $style }}" aria-pressed="false">{{ $style }}</button>
            @endforeach
          </div>
          <select id="workOtherStyles" name="workOtherStyles" multiple class="hidden" tabindex="-1" aria-hidden="true">
            @foreach ($styles as $style)
            <option value="{{ $style }}">{{ $style }}</option>
            @endforeach
          </select>
              <p class="hidden work-field-error" data-error-for="other_styles"></p>
        </div>

            <div class="work-field-section" data-work-field="placement" style="margin-top:16px">
              <div class="row" style="margin-bottom:6px">
                <span class="fl" style="margin:0">Placement</span>
                <span class="cnt2"><span id="workPlacementsCount">0</span> / 1</span>
              </div>
              <div class="chips" id="workPlacementsChips" role="group" aria-label="Placement">
                @foreach (($placements ?? []) as $placement)
                <button type="button" class="chip style-chip" data-value="{{ $placement }}" aria-pressed="false">{{ $placement }}</button>
                @endforeach
              </div>
              <select id="workPlacement" name="workPlacement" class="hidden" tabindex="-1" aria-hidden="true">
                <option value=""></option>
                @foreach (($placements ?? []) as $placement)
                <option value="{{ $placement }}">{{ $placement }}</option>
                @endforeach
              </select>
              <p class="hidden work-field-error" data-error-for="placement"></p>
            </div>

            @php
              $portfolioSizeUnit = in_array(($sizeUnit ?? 'cm'), ['cm', 'in'], true) ? ($sizeUnit ?? 'cm') : 'cm';
            @endphp
            <div class="work-field-section" data-work-field="size" style="margin-top:16px">
              <div class="row" style="margin-bottom:6px">
                <label class="fl" for="workSize" style="margin:0">Size<span class="ai"><span class="ms">auto_awesome</span>AI</span></label>
              </div>
              <div class="in">
                <input type="number" id="workSize" name="workSize" placeholder="e.g. {{ $portfolioSizeUnit === 'in' ? '4' : '10' }}" min="1" step="any" inputmode="decimal" autocomplete="off">
                <span class="faint" id="workSizeUnitLabel" style="margin-left:auto">{{ $portfolioSizeUnit }}</span>
              </div>
              <p class="hidden work-field-error" data-error-for="size"></p>
            </div>

            <div class="grid aw-half" style="margin-top:4px">
              <div class="work-field-section" data-work-field="color">
                <div class="row" style="margin-top:12px;margin-bottom:6px">
                  <label class="fl" for="workColors" style="margin:0">Colors<span class="ai"><span class="ms">auto_awesome</span>AI</span></label>
                </div>
                <select id="workColors" name="workColors" class="in js-portfolio-modal-select2">
            <option value="">Select…</option>
            <option value="color">Color</option>
            <option value="black-grey">Black & Grey</option>
            <option value="both">Both</option>
          </select>
                <p class="hidden work-field-error" data-error-for="color"></p>
        </div>
              <div class="work-field-section" data-work-field="tags">
                <div class="row" style="margin-top:12px;margin-bottom:6px">
                  <label class="fl" for="workTags" style="margin:0">Tags<span class="ai"><span class="ms">auto_awesome</span>AI</span></label>
        </div>
                <input class="in" type="text" id="workTags" name="workTags" placeholder="e.g., dragon, rose, traditional" autocomplete="off">
                <p class="hidden work-field-error" data-error-for="tags"></p>
      </div>
            </div>
          </div>
        </div>
      </div>
      <div class="mf">
        <button type="button" class="btn ghost" id="btnCancelAddWork">Cancel</button>
        <button type="button" class="btn" id="btnSaveWork"><span class="ms">save</span><span class="save-btn-label">Save</span></button>
      </div>
    </div>
  </div>

  <!-- Crop image (3:4 → 1080×1440) -->
  <div id="workCropModal" class="crop-modal-backdrop" aria-hidden="true">
    <div class="crop-modal-inner">
      <div class="mh">
        <div>
          <h2>Crop image</h2>
          <div class="muted" style="font-size:13px;margin-top:4px">Output <b style="color:var(--ink);font-weight:700">1080 × 1440 px</b> · ratio 3:4</div>
        </div>
        <button type="button" class="mx" id="btnCropClose" aria-label="Close cropper"><span class="ms">close</span></button>
      </div>
      <div class="cropper-stage-wrap">
        <img id="workCropperImg" src="" alt="" class="max-w-full">
      </div>
      <div class="mf">
        <button type="button" class="btn ghost" id="btnCropCancel">Cancel</button>
        <button type="button" class="btn" id="btnCropApply"><span class="ms">check</span>Apply crop</button>
      </div>
    </div>
  </div>

  <!-- Delete portfolio confirmation -->
  <div class="modal-backdrop" id="deletePortfolioModal" aria-hidden="true">
    <div class="add-work-modal-inner bg-white rounded-2xl w-full max-w-md mx-4 shadow-2xl overflow-hidden">
      <div class="p-6">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-2xl bg-error-container flex items-center justify-center flex-shrink-0">
            <span class="material-symbols-outlined text-error text-2xl">delete_forever</span>
          </div>
          <div class="min-w-0 flex-1">
            <h3 class="text-lg font-bold text-on-surface tracking-tight">Delete this piece?</h3>
            <p class="text-sm text-on-surface-variant mt-2 leading-relaxed">This will permanently remove the work from your portfolio. You cannot undo this.</p>
            <p id="deletePortfolioError" class="hidden mt-3 text-xs text-error font-semibold leading-snug"></p>
          </div>
        </div>
      </div>
      <div class="px-6 py-4 border-t border-outline-variant/15 flex items-center justify-end gap-3 bg-surface-container-low/30">
        <button type="button" id="btnDeletePortfolioCancel" class="text-sm font-semibold text-on-surface-variant hover:text-on-surface px-4 py-2.5 rounded-xl transition-colors">Cancel</button>
        <button type="button" id="btnDeletePortfolioConfirm" class="bg-error text-on-error px-5 py-2.5 rounded-xl font-semibold text-sm hover:opacity-95 transition-opacity shadow-sm flex items-center gap-2">
          <span class="material-symbols-outlined text-lg confirm-delete-icon">delete</span> <span class="confirm-delete-label">Delete</span>
        </button>
      </div>
    </div>
  </div>

  <!-- Disconnect Instagram confirmation -->
  <div class="modal-backdrop" id="disconnectInstagramModal" aria-hidden="true">
    <div class="add-work-modal-inner bg-white rounded-2xl w-full max-w-md mx-4 shadow-2xl overflow-hidden">
      <div class="p-6">
        <div class="flex items-start gap-4">
          <div class="w-12 h-12 rounded-2xl bg-error-container flex items-center justify-center flex-shrink-0">
            <span class="material-symbols-outlined text-error text-2xl">link_off</span>
          </div>
          <div class="min-w-0 flex-1">
            <h3 class="text-lg font-bold text-on-surface tracking-tight">Disconnect Instagram?</h3>
            <p class="text-sm text-on-surface-variant mt-2 leading-relaxed">Your account will be disconnected. Already imported portfolio items will stay in your portfolio.</p>
          </div>
        </div>
      </div>
      <div class="px-6 py-4 border-t border-outline-variant/15 flex items-center justify-end gap-3 bg-surface-container-low/30">
        <button type="button" id="btnDisconnectInstagramCancel" class="text-sm font-semibold text-on-surface-variant hover:text-on-surface px-4 py-2.5 rounded-xl transition-colors">Cancel</button>
        <button type="button" id="btnDisconnectInstagramConfirm" class="bg-error text-on-error px-5 py-2.5 rounded-xl font-semibold text-sm hover:opacity-95 transition-opacity shadow-sm flex items-center gap-2">
          <span class="material-symbols-outlined text-lg">link_off</span> Disconnect
        </button>
      </div>
    </div>
  </div>

@endsection

@section('scripts')
<script src="https://cdn.jsdelivr.net/npm/jquery@3.7.1/dist/jquery.min.js"></script>

@php
    $portfolioSizeUnit = in_array(($sizeUnit ?? 'cm'), ['cm', 'in'], true) ? ($sizeUnit ?? 'cm') : 'cm';
    $portfolioEditorData = $portfolios->mapWithKeys(function ($p) {
        return [(string) $p->id => [
            'title' => $p->title,
            'description' => $p->description,
            'is_active' => (bool) $p->is_active,
            'primary_style' => $p->primary_style,
            'other_styles' => $p->other_styles ?? [],
            'placement' => $p->placement,
            'size' => $p->size,
            'color' => $p->color,
            'tags' => $p->tags ?? [],
            'image_url' => asset($p->image),
        ]];
    })->all();
@endphp
<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/sortablejs@1.15.3/Sortable.min.js"></script>
  <script>
    window.PORTFOLIO_EDITOR_DATA = @json($portfolioEditorData);
    var PORTFOLIO_STYLE_OPTIONS = @json($styles);
    var PORTFOLIO_PLACEMENT_OPTIONS = @json($placements ?? []);
    var PORTFOLIO_SIZE_UNIT = @json($portfolioSizeUnit ?? 'cm');
    var PORTFOLIO_STORE_URL = @json(route('portfolio.store'));
    var PORTFOLIO_AI_SUGGEST_URL = @json(route('portfolio.ai-suggest'));
    var PORTFOLIO_REORDER_URL = @json(route('portfolio.reorder'));
    var INSTAGRAM_AUTO_IMPORT = @json(!empty($instagramAutoImport) && !empty($showInstagramUi));
    $(function () {
      var MODAL_MS = 350;
      var DISPLAY_PORTFOLIO_URL = @json(route('personal-page.display-portfolio'));

      function mpToast(msg) {
        var $t = $('#mpToast');
        if (!$t.length) {
          showToastMessage(msg);
          return;
        }
        $('#mpToastText').text(msg);
        $t.addClass('on');
        clearTimeout($t.data('t'));
        $t.data('t', setTimeout(function () { $t.removeClass('on'); }, 2400));
      }

      $('#displayPortfolioTog').on('click', function () {
        var $t = $(this);
        if ($t.prop('disabled')) return;
        var on = !$t.hasClass('on');
        $t.toggleClass('on', on).attr('aria-checked', on ? 'true' : 'false').prop('disabled', true);
        $('#displayPortfolioSub').text(on
          ? 'Clients see the Portfolio tab on your booking page.'
          : 'Hidden. Clients don’t see the Portfolio tab. Your portfolio stays saved here.');
        $.ajax({
          url: DISPLAY_PORTFOLIO_URL,
          method: 'POST',
          headers: { 'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '', Accept: 'application/json' },
          data: { display_portfolio: on ? 1 : 0 },
          success: function (res) { mpToast(res.message || (on ? 'Portfolio shown on your page' : 'Portfolio hidden from your page')); },
          error: function () {
            $t.toggleClass('on', !on).attr('aria-checked', !on ? 'true' : 'false');
            $('#displayPortfolioSub').text(!on
              ? 'Clients see the Portfolio tab on your booking page.'
              : 'Hidden. Clients don’t see the Portfolio tab. Your portfolio stays saved here.');
            mpToast('Could not update portfolio visibility');
          },
          complete: function () { $t.prop('disabled', false); }
        });
      });

      $('#pfFilter').on('click', 'button[data-f]', function () {
        var $b = $(this);
        $('#pfFilter button').removeClass('on').attr('aria-checked', 'false');
        $b.addClass('on').attr('aria-checked', 'true');
        applyPortfolioFilter();
      });
      updatePortfolioFilterCounts();

      var $deletePortfolioModal = $('#deletePortfolioModal');
      var $disconnectInstagramModal = $('#disconnectInstagramModal');
      var $addWorkModal = $('#addWorkModal');
      var $workCropModal = $('#workCropModal');
      var $workCropperImg = $('#workCropperImg');
      var workCropper = null;
      var CROP_OUT_W = 1080;
      var CROP_OUT_H = 1440;
      var CROP_RATIO = 3 / 4;
      var MAX_FILE_BYTES = 10 * 1024 * 1024;

      function destroyWorkCropper() {
        if (workCropper) {
          workCropper.destroy();
          workCropper = null;
        }
      }

      function revokeWorkCropBlob() {
        var u = $workCropperImg.data('blob-url');
        if (u) {
          URL.revokeObjectURL(u);
          $workCropperImg.removeData('blob-url');
        }
      }

      function closeWorkCropModal() {
        destroyWorkCropper();
        revokeWorkCropBlob();
        $workCropperImg.attr('src', '');
        $workCropModal.removeClass('is-open').attr('aria-hidden', 'true');
      }

      function openWorkCropModalWithFile(file) {
        if (!file) return;
        if (window.InkjinHeic && InkjinHeic.isHeic(file)) {
          InkjinHeic.normalize(file).then(openWorkCropModalWithFile).catch(function (err) {
            mpToast((err && err.message) || 'Could not read this HEIC/HEIF image.');
          });
          return;
        }
        if (!/^image\//.test(file.type)) {
          mpToast('Please choose an image file (JPG, PNG, WebP, HEIC or HEIF).');
          return;
        }
        if (file.size > MAX_FILE_BYTES) {
          mpToast('Image must be 10MB or smaller.');
          return;
        }
        if (typeof Cropper === 'undefined') {
          mpToast('Cropper failed to load. Refresh the page and try again.');
          return;
        }
        destroyWorkCropper();
        revokeWorkCropBlob();
        var url = URL.createObjectURL(file);
        $workCropperImg.data('blob-url', url);
        $workCropModal.addClass('is-open').attr('aria-hidden', 'false');

        function initCropperOnImg() {
          var img = $workCropperImg[0];
          if (!img) return;
          destroyWorkCropper();
          workCropper = new Cropper(img, {
            aspectRatio: CROP_RATIO,
            viewMode: 1,
            dragMode: 'move',
            autoCropArea: 1,
            responsive: true,
            restore: false,
            guides: true,
            center: true,
            highlight: true,
            background: false
          });
        }

        var cropInitDone = false;
        function startCropperOnce() {
          if (cropInitDone) return;
          cropInitDone = true;
          $workCropperImg.off('load.workcrop error.workcrop');
          initCropperOnImg();
        }

        $workCropperImg.off('load.workcrop error.workcrop');
        $workCropperImg.on('load.workcrop', startCropperOnce);
        $workCropperImg.on('error.workcrop', function () {
          $workCropperImg.off('load.workcrop error.workcrop');
          closeWorkCropModal();
          mpToast('Could not open that image. Try another file.');
        });
        $workCropperImg.attr('src', url);
        var imgEl = $workCropperImg[0];
        if (imgEl && imgEl.complete && imgEl.naturalWidth > 0) {
          startCropperOnce();
        }
      }

      function setWorkImageUploadHasPreview(hasPreview) {
        var $u = $('#workImageUpload');
        if (hasPreview) {
          $u.removeClass('work-image-upload--empty').addClass('work-image-upload--has-image');
        } else {
          $u.removeClass('work-image-upload--has-image').addClass('work-image-upload--empty');
        }
      }

      function applyWorkCrop() {
        if (!workCropper) return;
        var canvas = workCropper.getCroppedCanvas({
          width: CROP_OUT_W,
          height: CROP_OUT_H,
          // Flatten transparent areas onto light grey (avoids black JPEG fill).
          fillColor: '#e8e8e8',
          imageSmoothingEnabled: true,
          imageSmoothingQuality: 'high'
        });
        if (!canvas) {
          mpToast('Could not read the crop. Try again.');
          return;
        }
        var dataUrl = canvas.toDataURL('image/jpeg', 0.92);
        $('#workImageData').val(dataUrl);
        $('#workImagePreviewImg').attr('src', dataUrl);
        $('#workImageUploadEmpty').addClass('hidden');
        $('#workImageUploadPreview').removeClass('hidden');
        setWorkImageUploadHasPreview(true);
        $('#btnReplaceWorkImage').text('Replace image');
        $('#workAiFilledPill').prop('hidden', true);
        closeWorkCropModal();
        $('#workImage').val('');
        requestPortfolioAiSuggestions(dataUrl);
      }

      var portfolioAiSuggestXhr = null;

      function parseWorkTagsInput() {
        return ($('#workTags').val() || '').split(',').map(function (t) {
          return $.trim(t);
        }).filter(Boolean);
      }

      function collectEmptyPortfolioAiFieldsSnapshot() {
        return {
          title: !$.trim($('#workTitle').val() || ''),
          description: !$.trim($('#workDescription').val() || ''),
          primary_style: !($('#workPrimaryStyle').val() || ''),
          other_styles: $('#workOtherStyles option:selected').length === 0,
          placement: !($('#workPlacement').val() || ''),
          size: !$.trim(String($('#workSize').val() || '')),
          color: !($('#workColors').val() || ''),
          tags: parseWorkTagsInput().length === 0
        };
      }

      function setPortfolioAiBusy(busy) {
        $('#workImageUpload').toggleClass('ai-busy', !!busy);
      }

      function applyPortfolioAiSuggestions(suggestions, emptyAtRequest) {
        if (!suggestions || typeof suggestions !== 'object') return;
        var emptyNow = collectEmptyPortfolioAiFieldsSnapshot();

        if (emptyAtRequest.title && emptyNow.title && suggestions.title) {
          $('#workTitle').val(suggestions.title);
        }
        if (emptyAtRequest.description && emptyNow.description && suggestions.description) {
          $('#workDescription').val(suggestions.description);
        }
        if (emptyAtRequest.primary_style && emptyNow.primary_style && suggestions.primary_style) {
          ensureWorkStyleSelectValue($('#workPrimaryStyle'), suggestions.primary_style);
          $('#workPrimaryStyle').trigger('change');
        }
        if (emptyAtRequest.other_styles && emptyNow.other_styles && Array.isArray(suggestions.other_styles)) {
          var primary = $('#workPrimaryStyle').val() || '';
          var picked = [];
          suggestions.other_styles.forEach(function (styleValue) {
            if (!styleValue || styleValue === primary) return;
            if (picked.indexOf(styleValue) !== -1) return;
            if (!workOtherStyleOptionByValue(styleValue).length) return;
            picked.push(styleValue);
          });
          picked = picked.slice(0, 2);
          $('#workOtherStyles option').prop('selected', false);
          picked.forEach(function (styleValue) {
            workOtherStyleOptionByValue(styleValue).prop('selected', true);
          });
          syncOtherStylesChipsFromSelect();
        }
        if (emptyAtRequest.placement && emptyNow.placement) {
          var aiPlacements = Array.isArray(suggestions.suggested_placements) ? suggestions.suggested_placements : [];
          var firstPlacement = '';
          aiPlacements.forEach(function (placementValue) {
            if (firstPlacement || !placementValue) return;
            if (!workPlacementOptionByValue(placementValue).length) return;
            firstPlacement = placementValue;
          });
          if (firstPlacement) {
            $('#workPlacement').val(firstPlacement);
            syncWorkPlacementsChipsFromSelect();
          }
        }
        if (emptyAtRequest.size && emptyNow.size && suggestions.size) {
          $('#workSize').val(suggestions.size);
        }
        if (emptyAtRequest.color && emptyNow.color && suggestions.color) {
          $('#workColors').val(suggestions.color).trigger('change');
        }
        if (emptyAtRequest.tags && emptyNow.tags && Array.isArray(suggestions.tags) && suggestions.tags.length) {
          $('#workTags').val(suggestions.tags.join(', '));
        }

        var filled = 0;
        if (emptyAtRequest.title && suggestions.title) filled++;
        if (emptyAtRequest.description && suggestions.description) filled++;
        if (emptyAtRequest.primary_style && suggestions.primary_style) filled++;
        if (emptyAtRequest.other_styles && Array.isArray(suggestions.other_styles) && suggestions.other_styles.length) filled++;
        if (emptyAtRequest.placement && Array.isArray(suggestions.suggested_placements) && suggestions.suggested_placements.length) filled++;
        if (emptyAtRequest.size && suggestions.size) filled++;
        if (emptyAtRequest.color && suggestions.color) filled++;
        if (emptyAtRequest.tags && Array.isArray(suggestions.tags) && suggestions.tags.length) filled++;
        if (filled > 0) {
          $('#workAiFilledText').text('AI filled ' + filled + ' field' + (filled === 1 ? '' : 's'));
          $('#workAiFilledPill').prop('hidden', false);
        }
      }

      function requestPortfolioAiSuggestions(dataUrl) {
        if (!PORTFOLIO_AI_SUGGEST_URL || !dataUrl) return;

        var emptyAtRequest = collectEmptyPortfolioAiFieldsSnapshot();
        var anyEmpty = Object.keys(emptyAtRequest).some(function (k) { return emptyAtRequest[k]; });
        if (!anyEmpty) return;

        if (portfolioAiSuggestXhr && portfolioAiSuggestXhr.readyState !== 4) {
          try { portfolioAiSuggestXhr.abort(); } catch (e) { /* ignore */ }
        }

        var fd = new FormData();
        fd.append('image_data', dataUrl);
        fd.append('title', $('#workTitle').val() || '');
        fd.append('description', $('#workDescription').val() || '');
        fd.append('primary_style', $('#workPrimaryStyle').val() || '');
        fd.append('color', $('#workColors').val() || '');
        $('#workOtherStyles option:selected').each(function () {
          fd.append('other_styles[]', $(this).val());
        });
        if ($('#workPlacement').val()) {
          fd.append('suggested_placements[]', $('#workPlacement').val());
        }
        fd.append('size', $.trim(String($('#workSize').val() || '')));
        fd.append('size_unit', PORTFOLIO_SIZE_UNIT || 'cm');
        parseWorkTagsInput().forEach(function (tag) {
          fd.append('tags[]', tag);
        });

        setPortfolioAiBusy(true);
        portfolioAiSuggestXhr = $.ajax({
          url: PORTFOLIO_AI_SUGGEST_URL,
          method: 'POST',
          data: fd,
          processData: false,
          contentType: false,
          headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content'),
            'Accept': 'application/json'
          },
          success: function (res) {
            if (!res || !res.success) return;
            applyPortfolioAiSuggestions(res.suggestions || {}, emptyAtRequest);
          },
          error: function (xhr) {
            if (xhr && xhr.statusText === 'abort') return;
          },
          complete: function () {
            setPortfolioAiBusy(false);
            portfolioAiSuggestXhr = null;
          }
        });
      }

      function updateOtherStylesChipsUI() {
        var $chips = $('#workOtherStylesChips .style-chip');
        var n = $chips.filter('.is-selected').length;
        $('#workOtherStylesCount').text(n);
        var atMax = n >= 2;
        $chips.each(function () {
          var on = $(this).hasClass('is-selected');
          $(this).prop('disabled', atMax && !on).attr('aria-pressed', on ? 'true' : 'false');
        });
      }

      function workOtherStyleOptionByValue(val) {
        return $('#workOtherStyles option').filter(function () {
          return $(this).val() === val;
        });
      }

      function workStyleChipByValue(val) {
        return $('#workOtherStylesChips .style-chip').filter(function () {
          return $(this).attr('data-value') === val;
        });
      }

      function ensureWorkStyleSelectValue($select, value) {
        if (!value) {
          return;
        }
        var exists = false;
        $select.find('option').each(function () {
          if ($(this).val() === value) {
            exists = true;
            return false;
          }
        });
        if (!exists) {
          $select.append($('<option></option>').attr('value', value).text(value));
        }
        $select.val(value);
      }

      function syncOtherStylesChipsFromSelect() {
        $('#workOtherStylesChips .style-chip').removeClass('is-selected').prop('disabled', false);
        $('#workOtherStyles option').each(function () {
          if (this.selected) {
            workStyleChipByValue(this.value).addClass('is-selected');
          }
        });
        updateOtherStylesChipsUI();
      }

      function updateWorkPlacementsChipsUI() {
        var $chips = $('#workPlacementsChips .style-chip');
        var n = $chips.filter('.is-selected').length;
        $('#workPlacementsCount').text(n);
        var atMax = n >= 1;
        $chips.each(function () {
          var on = $(this).hasClass('is-selected');
          $(this).prop('disabled', atMax && !on).attr('aria-pressed', on ? 'true' : 'false');
        });
      }

      function workPlacementOptionByValue(val) {
        return $('#workPlacement option').filter(function () {
          return $(this).val() === val;
        });
      }

      function workPlacementChipByValue(val) {
        return $('#workPlacementsChips .style-chip').filter(function () {
          return $(this).attr('data-value') === val;
        });
      }

      function syncWorkPlacementsChipsFromSelect() {
        $('#workPlacementsChips .style-chip').removeClass('is-selected').prop('disabled', false);
        var val = $('#workPlacement').val() || '';
        if (val) {
          workPlacementChipByValue(val).addClass('is-selected');
        }
        updateWorkPlacementsChipsUI();
      }

      function initPortfolioModalSelect2() {
        if (!window.jQuery || !$.fn.select2) return;
        var $primary = $('#workPrimaryStyle');
        var $colors = $('#workColors');
        if ($primary.length && !$primary.hasClass('select2-hidden-accessible')) {
          $primary.select2({
            width: '100%',
            dropdownParent: $('body'),
            placeholder: 'Select style…',
            allowClear: true
          });
        }
        if ($colors.length && !$colors.hasClass('select2-hidden-accessible')) {
          $colors.select2({
            width: '100%',
            dropdownParent: $('body'),
            placeholder: 'Select…',
            allowClear: true,
            minimumResultsForSearch: Infinity
          });
        }
      }

      function closePortfolioModalSelect2() {
        ['#workPrimaryStyle', '#workColors'].forEach(function (sel) {
          var $n = $(sel);
          if ($n.length && $n.hasClass('select2-hidden-accessible')) {
            try {
              $n.select2('close');
            } catch (e) { /* ignore */ }
          }
        });
      }

      function openAddWorkModal() {
        clearTimeout($addWorkModal.data('closeTimer'));
        $addWorkModal.addClass('modal-visible').attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
        syncOtherStylesChipsFromSelect();
        syncWorkPlacementsChipsFromSelect();
        requestAnimationFrame(function () {
          requestAnimationFrame(function () {
            $addWorkModal.addClass('modal-open');
            initPortfolioModalSelect2();
            $('#workPrimaryStyle, #workColors').each(function () {
              if ($(this).hasClass('select2-hidden-accessible')) {
                $(this).trigger('change.select2');
              }
            });
          });
        });
      }

      function resetWorkImageState() {
        closeWorkCropModal();
        if (portfolioAiSuggestXhr && portfolioAiSuggestXhr.readyState !== 4) {
          try { portfolioAiSuggestXhr.abort(); } catch (e) { /* ignore */ }
        }
        setPortfolioAiBusy(false);
        $('#workImageData').val('');
        $('#workImagePreviewImg').attr('src', '').off('load.portfoliofit');
        $('#workImageUploadEmpty').removeClass('hidden');
        $('#workImageUploadPreview').addClass('hidden');
        $('#workImage').val('');
        setWorkImageUploadHasPreview(false);
      }

      function closeAddWorkModal() {
        closePortfolioModalSelect2();
        resetWorkImageState();
        $addWorkModal.removeClass('modal-open');
        clearTimeout($addWorkModal.data('closeTimer'));
        var t = setTimeout(function () {
          $addWorkModal.removeClass('modal-visible').attr('aria-hidden', 'true');
          $('body').css('overflow', '');
        }, MODAL_MS);
        $addWorkModal.data('closeTimer', t);
      }

      function showSaveToast() {
        var $toast = $('#saveToast');
        if (!$toast.length) return;
        $toast.removeClass('translate-x-full opacity-0').addClass('translate-x-0 opacity-100');
        clearTimeout($toast.data('hideTimer'));
        $toast.data('hideTimer', setTimeout(function () {
          $toast.addClass('translate-x-full opacity-0').removeClass('translate-x-0 opacity-100');
        }, 3000));
      }

      function showToastMessage(message) {
        var $toast = $('#saveToast');
        if (!$toast.length) {
          return;
        }
        $toast.find('span').last().text(message || 'Saved successfully');
        showSaveToast();
      }

      var $igImportModal = $('#instagramImportModal');
      var igImportBusy = false;
      var $igImportInsertAfter = null;

      function setIgImportLock(locked) {
        $('body').toggleClass('ig-import-lock', !!locked);
        $('#btnInstagramRefresh, #btnInstagramDisconnect, #btnAddWork, #btnConnectInstagram').prop('disabled', !!locked);
      }

      function openIgImportModal() {
        clearTimeout($igImportModal.data('closeTimer'));
        $igImportModal.addClass('modal-visible').attr('aria-hidden', 'false');
        requestAnimationFrame(function () {
          $igImportModal.addClass('modal-open');
        });
        $('body').css('overflow', 'hidden');
      }

      function closeIgImportModal() {
        $igImportModal.removeClass('modal-open');
        clearTimeout($igImportModal.data('closeTimer'));
        var t = setTimeout(function () {
          $igImportModal.removeClass('modal-visible').attr('aria-hidden', 'true');
          if (!$addWorkModal.hasClass('modal-open') && !$deletePortfolioModal.hasClass('modal-open') && !$disconnectInstagramModal.hasClass('modal-open')) {
            $('body').css('overflow', '');
          }
        }, MODAL_MS);
        $igImportModal.data('closeTimer', t);
      }

      function updateIgImportProgress(current, total, status, detail) {
        var safeTotal = Math.max(0, parseInt(total, 10) || 0);
        var safeCurrent = Math.max(0, Math.min(safeTotal, parseInt(current, 10) || 0));
        var pct = safeTotal > 0 ? Math.round((safeCurrent / safeTotal) * 100) : 0;
        $('#igImportCount').text(safeCurrent + ' / ' + safeTotal);
        $('#igImportProgressBar').css('width', pct + '%');
        if (status) $('#igImportStatus').text(status);
        if (detail) $('#igImportDetail').text(detail);
      }

      function updateInstagramImportedCount(count) {
        var n = parseInt(count, 10);
        if (isNaN(n)) return;
        var label = n + ' ' + (n === 1 ? 'post' : 'posts') + ' imported';
        $('#instagramImportedCountLabel').text(label);
      }

      function appendImportedCard(html, editor) {
        if (!html) return;
        var $grid = $('#portfolioGrid');
        $('#portfolioEmptyState').remove();
        var $card = $(html);
        // Queue is newest→oldest (sort_order 1, 2, 3…). Keep new batch at the top.
        if ($igImportInsertAfter && $igImportInsertAfter.closest('#portfolioGrid').length) {
          $igImportInsertAfter.after($card);
        } else {
          $grid.prepend($card);
        }
        $igImportInsertAfter = $card;
        if (editor && editor.id) {
          window.PORTFOLIO_EDITOR_DATA = window.PORTFOLIO_EDITOR_DATA || {};
          window.PORTFOLIO_EDITOR_DATA[String(editor.id)] = {
            title: editor.title,
            description: editor.description,
            is_active: !!editor.is_active,
            primary_style: editor.primary_style,
            other_styles: editor.other_styles || [],
            placement: editor.placement || null,
            size: editor.size || null,
            color: editor.color,
            tags: editor.tags || [],
            image_url: editor.image_url
          };
        }
        if (typeof updatePortfolioFilterCounts === 'function') {
          updatePortfolioFilterCounts();
          applyPortfolioFilter();
        }
      }

      function igAjaxPost(url) {
        return $.ajax({
          url: url,
          method: 'POST',
          dataType: 'json',
          headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '',
            'Accept': 'application/json'
          }
        });
      }

      function finishIgImport(message, isError) {
        igImportBusy = false;
        setIgImportLock(false);
        closeIgImportModal();
        if (message) {
          showToastMessage(message);
        }
      }

      function runIgImportNext(nextUrl, expectingCurrent, total) {
        updateIgImportProgress(
          expectingCurrent,
          total,
          'Importing images…',
          'Importing image ' + expectingCurrent + ' of ' + total
        );

        igAjaxPost(nextUrl)
          .done(function (data) {
            var current = data && data.current ? data.current : expectingCurrent;
            var totalNow = data && data.total ? data.total : total;
            updateIgImportProgress(
              current,
              totalNow,
              'Importing images…',
              'Imported ' + current + ' of ' + totalNow
            );

            if (data && data.card_html) {
              appendImportedCard(data.card_html, data.editor);
            }
            if (data && typeof data.imported_count !== 'undefined') {
              updateInstagramImportedCount(data.imported_count);
            }

            if (data && data.done) {
              finishIgImport((data && data.message) || 'Import complete.');
              return;
            }

            runIgImportNext(nextUrl, current + 1, totalNow);
          })
          .fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message)
              ? xhr.responseJSON.message
              : 'Failed to import Instagram images. Please try again.';
            finishIgImport(msg, true);
          });
      }

      function startInstagramImport() {
        if (igImportBusy) return;

        var $btn = $('#btnInstagramRefresh');
        if (!$btn.length) return;

        var startUrl = $btn.data('start-url');
        var nextUrl = $btn.data('next-url');
        if (!startUrl || !nextUrl) return;

        igImportBusy = true;
        $igImportInsertAfter = null;
        setIgImportLock(true);
        updateIgImportProgress(0, 0, 'Preparing…', 'Checking your latest Instagram posts.');
        openIgImportModal();

        igAjaxPost(startUrl)
          .done(function (data) {
            var total = data && data.total ? parseInt(data.total, 10) : 0;
            if (!data || !data.ok) {
              finishIgImport((data && data.message) || 'Could not start Instagram import.');
              return;
            }

            if (!total) {
              finishIgImport((data && data.message) || 'No new Instagram images to import.');
              return;
            }

            runIgImportNext(nextUrl, 1, total);
          })
          .fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.message)
              ? xhr.responseJSON.message
              : 'Failed to start Instagram import. Please try again.';
            finishIgImport(msg, true);
          });
      }

      $(document).on('click', '#btnInstagramRefresh', function (e) {
        e.preventDefault();
        startInstagramImport();
      });

      if (INSTAGRAM_AUTO_IMPORT) {
        setTimeout(function () {
          startInstagramImport();
        }, 300);
      }

      var WORK_FORM_FIELD_ORDER = ['image', 'title', 'description', 'is_active', 'primary_style', 'other_styles', 'placement', 'size', 'color', 'tags'];

      function clearWorkFormErrors() {
        $('#workFormBanner').addClass('hidden').empty();
        $('.work-field-error').addClass('hidden').empty();
      }

      function applyWorkFormErrorMap(map) {
        Object.keys(map).forEach(function (key) {
          var raw = map[key];
          var msg = typeof raw === 'string' ? raw : (Array.isArray(raw) ? raw.join(' ') : String(raw));
          var baseKey = key.indexOf('.') !== -1 ? key.split('.')[0] : key;
          var $el = $('.work-field-error[data-error-for="' + key + '"]');
          if (!$el.length) {
            $el = $('.work-field-error[data-error-for="' + baseKey + '"]');
          }
          if ($el.length) {
            $el.removeClass('hidden').text(msg);
          } else {
            $('#workFormBanner').removeClass('hidden').append($('<p></p>').text(msg));
          }
        });
      }

      function scrollWorkModalToElement(el) {
        if (!el) return;
        var inner = document.querySelector('#addWorkModal .add-work-modal-inner');
        if (inner && typeof inner.getBoundingClientRect === 'function') {
          var er = el.getBoundingClientRect();
          var ir = inner.getBoundingClientRect();
          var delta = er.top - ir.top + inner.scrollTop - 16;
          inner.scrollTo({ top: Math.max(0, delta), behavior: 'smooth' });
          return;
        }
        if (typeof el.scrollIntoView === 'function') {
          el.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
      }

      function scrollToFirstWorkFormError() {
        var found = false;
        for (var i = 0; i < WORK_FORM_FIELD_ORDER.length; i++) {
          var f = WORK_FORM_FIELD_ORDER[i];
          var $err = $('.work-field-error[data-error-for="' + f + '"]');
          if (!$err.length || $err.hasClass('hidden') || !$.trim($err.text())) {
            continue;
          }
          found = true;
          var $section = $('.work-field-section[data-work-field="' + f + '"]');
          var $target = $section.length ? $section : $err;
          var el = $target[0];
          scrollWorkModalToElement(el);
          if (f === 'primary_style' || f === 'color') {
            var $sel = f === 'primary_style' ? $('#workPrimaryStyle') : $('#workColors');
            setTimeout(function ($node) {
              return function () {
                try {
                  var $box = $node.next('.select2-container').find('.select2-selection');
                  if ($box.length) {
                    $box.trigger('focus');
                  }
                } catch (e) { /* ignore */ }
              };
            }($sel), 320);
          } else if (f !== 'image') {
            var $focus = $section.find('select:visible, textarea:visible, input[type="text"]:visible').first();
            if ($focus.length) {
              setTimeout(function ($node) {
                return function () {
                  try {
                    $node.trigger('focus');
                  } catch (e) { /* ignore */ }
                };
              }($focus), 320);
            }
          }
          break;
        }
        if (!found) {
          var banner = document.getElementById('workFormBanner');
          if (banner && !banner.classList.contains('hidden') && $.trim($(banner).text())) {
            scrollWorkModalToElement(banner);
          }
        }
      }

      function collectWorkFormClientErrors() {
        var errors = {};
        var editing = !!$.trim($('#workPortfolioId').val());
        var dataUrl = $('#workImageData').val();
        var blob = dataUrl ? dataUrlToBlob(dataUrl) : null;
        if (!blob) {
          if (!editing) {
            errors.image = 'Please add and crop an image.';
          } else {
            var previewSrc = ($('#workImagePreviewImg').attr('src') || '').trim();
            if (!previewSrc) {
              errors.image = 'Please add an image or keep the existing one.';
            }
          }
        }
        var title = $.trim($('#workTitle').val());
        if (!title) {
          errors.title = 'Please enter a title.';
        } else if (title.length > 255) {
          errors.title = 'Title must not exceed 255 characters.';
        }
        var desc = $.trim($('#workDescription').val());
        if (desc.length > 2000) {
          errors.description = 'Description must not exceed 2000 characters.';
        }
        var primary = $('#workPrimaryStyle').val();
        if (!primary) {
          errors.primary_style = 'Please select a primary style.';
        }
        var otherSelected = [];
        $('#workOtherStyles option:selected').each(function () {
          otherSelected.push($(this).val());
        });
        if (otherSelected.length > 2) {
          errors.other_styles = 'You can select at most 2 other styles.';
        }
        if (primary && otherSelected.indexOf(primary) !== -1) {
          errors.other_styles = 'Other styles cannot include the same value as primary style.';
        }
        var placement = $('#workPlacement').val() || '';
        var allowedPlacements = Array.isArray(PORTFOLIO_PLACEMENT_OPTIONS) ? PORTFOLIO_PLACEMENT_OPTIONS : [];
        if (placement && allowedPlacements.indexOf(placement) === -1) {
          errors.placement = 'Please select a valid placement.';
        }
        var size = $.trim(String($('#workSize').val() || ''));
        if (!size) {
          errors.size = 'Please enter a size.';
        } else if (!/^\d+(?:\.\d+)?$/.test(size) || Number(size) < 1) {
          errors.size = 'Please enter a valid size.';
        } else if (Number(size) > 9999) {
          errors.size = 'Size must be 9999 or less.';
        }
        var color = $('#workColors').val();
        if (!color) {
          errors.color = 'Please select a color option.';
        } else if (['color', 'black-grey', 'both'].indexOf(color) === -1) {
          errors.color = 'Please select a valid color option.';
        }
        var allowedStyles = Array.isArray(PORTFOLIO_STYLE_OPTIONS) ? PORTFOLIO_STYLE_OPTIONS : [];
        if (primary && allowedStyles.indexOf(primary) === -1) {
          errors.primary_style = 'Please select a valid primary style.';
        }
        otherSelected.forEach(function (v) {
          if (allowedStyles.indexOf(v) === -1) {
            errors.other_styles = 'One or more other styles are not valid.';
          }
        });
        var rawTags = $('#workTags').val();
        if (rawTags && $.trim(rawTags)) {
          var tagList = [];
          rawTags.split(',').forEach(function (t) {
            t = $.trim(t);
            if (t) tagList.push(t);
          });
          if (tagList.length > 30) {
            errors.tags = 'You can add at most 30 tags.';
          }
          for (var ti = 0; ti < tagList.length; ti++) {
            if (tagList[ti].length > 64) {
              errors.tags = 'Each tag must be 64 characters or fewer.';
              break;
            }
          }
        }
        return errors;
      }

      function showWorkFormErrorsFromPayload(payload) {
        clearWorkFormErrors();
        var errs = (payload && payload.errors) ? payload.errors : {};
        var map = {};
        Object.keys(errs).forEach(function (key) {
          var msgs = errs[key];
          var msg = Array.isArray(msgs) ? msgs.join(' ') : String(msgs);
          var baseKey = key.indexOf('.') !== -1 ? key.split('.')[0] : key;
          if (map[baseKey]) {
            map[baseKey] += ' ' + msg;
          } else {
            map[baseKey] = msg;
          }
        });
        applyWorkFormErrorMap(map);
        requestAnimationFrame(function () {
          scrollToFirstWorkFormError();
        });
      }

      function dataUrlToBlob(dataUrl) {
        if (!dataUrl || dataUrl.indexOf(',') === -1) return null;
        var parts = dataUrl.split(',');
        var mimeMatch = parts[0].match(/:(.*?);/);
        if (!mimeMatch) return null;
        var mime = mimeMatch[1];
        var binary = atob(parts[1]);
        var len = binary.length;
        var arr = new Uint8Array(len);
        for (var i = 0; i < len; i++) {
          arr[i] = binary.charCodeAt(i);
        }
        return new Blob([arr], { type: mime });
      }

      function resetAddWorkFormFields() {
        $('#workPortfolioId').val('');
        $('#workPortfolioUpdateUrl').val('');
        $('#addWorkModalTitle').text('Add work');
        $('#addWorkModalSubtitle').text('Upload a photo of a finished tattoo. AI fills in what it can.');
        $('#btnSaveWork .save-btn-label').text('Save');
        $('#workTitle').val('');
        $('#workDescription').val('');
        $('#workPrimaryStyle').val('').trigger('change');
        $('#workColors').val('').trigger('change');
        $('#workTags').val('');
        $('#workOtherStyles option').prop('selected', false);
        $('#workOtherStylesChips .style-chip').removeClass('is-selected').prop('disabled', false);
        updateOtherStylesChipsUI();
        $('#workPlacement').val('');
        $('#workPlacementsChips .style-chip').removeClass('is-selected').prop('disabled', false);
        updateWorkPlacementsChipsUI();
        $('#workSize').val('');
        $('#workToggleVisibility').addClass('active on').attr('aria-checked', 'true');
        $('#workAiFilledPill').prop('hidden', true);
        $('#btnReplaceWorkImage').text('Upload image');
        resetWorkImageState();
      }

      function populateEditPortfolioForm(id) {
        var p = window.PORTFOLIO_EDITOR_DATA && window.PORTFOLIO_EDITOR_DATA[String(id)];
        if (!p) return;
        $('#workTitle').val(p.title || '');
        $('#workDescription').val(p.description || '');
        ensureWorkStyleSelectValue($('#workPrimaryStyle'), p.primary_style || '');
        $('#workPrimaryStyle').trigger('change');
        $('#workColors').val(p.color || '').trigger('change');
        $('#workTags').val((p.tags && p.tags.length) ? p.tags.join(', ') : '');
        $('#workOtherStyles option').prop('selected', false);
        (p.other_styles || []).forEach(function (v) {
          workOtherStyleOptionByValue(v).prop('selected', true);
        });
        syncOtherStylesChipsFromSelect();
        $('#workPlacement').val(p.placement || '');
        syncWorkPlacementsChipsFromSelect();
        $('#workSize').val(p.size || '');
        $('#workToggleVisibility').toggleClass('active', !!p.is_active).toggleClass('on', !!p.is_active).attr('aria-checked', p.is_active ? 'true' : 'false');
        $('#workAiFilledPill').prop('hidden', true);
        $('#btnReplaceWorkImage').text('Replace image');
        $('#workImageData').val('');
        var $prevImg = $('#workImagePreviewImg');
        $prevImg.off('load.portfoliofit').on('load.portfoliofit', function () {
          setWorkImageUploadHasPreview(true);
        });
        $prevImg.attr('src', p.image_url || '');
        var el = $prevImg[0];
        if (el && el.complete && el.naturalWidth) {
          setWorkImageUploadHasPreview(true);
        }
        $('#workImageUploadEmpty').addClass('hidden');
        $('#workImageUploadPreview').removeClass('hidden');
        $('#btnSaveWork .save-btn-label').text('Save changes');
        $('#addWorkModalSubtitle').text('Update this piece. AI can still fill empty fields.');
      }

      function saveWork() {
        clearWorkFormErrors();
        var clientErrors = collectWorkFormClientErrors();
        if (Object.keys(clientErrors).length) {
          applyWorkFormErrorMap(clientErrors);
          requestAnimationFrame(function () {
            scrollToFirstWorkFormError();
          });
          return;
        }
        var editing = !!$.trim($('#workPortfolioId').val());
        var updateUrl = $.trim($('#workPortfolioUpdateUrl').val());
        var dataUrl = $('#workImageData').val();
        var blob = dataUrl ? dataUrlToBlob(dataUrl) : null;
        var fd = new FormData();
        if (blob) {
          fd.append('image', blob, 'work.jpg');
        }
        fd.append('title', $.trim($('#workTitle').val()));
        fd.append('description', $.trim($('#workDescription').val()));
        fd.append('is_active', $('#workToggleVisibility').hasClass('active') ? '1' : '0');
        fd.append('primary_style', $('#workPrimaryStyle').val());
        $('#workOtherStyles option:selected').each(function () {
          fd.append('other_styles[]', $(this).val());
        });
        fd.append('placement', $('#workPlacement').val() || '');
        fd.append('size', $.trim($('#workSize').val() || ''));
        fd.append('color', $('#workColors').val());
        var rawTags = $('#workTags').val();
        if (rawTags) {
          rawTags.split(',').forEach(function (t) {
            t = $.trim(t);
            if (t) fd.append('tags[]', t);
          });
        }
        var url = editing && updateUrl ? updateUrl : PORTFOLIO_STORE_URL;
        if (editing && updateUrl) {
          fd.append('_method', 'PUT');
        }
        var $btn = $('#btnSaveWork');
        var btnHtml = $btn.html();
        var busyLabel = editing ? 'Updating…' : 'Saving…';
        $btn.prop('disabled', true).html('<span class="material-symbols-outlined text-lg animate-pulse">hourglass_empty</span> ' + busyLabel);
        fetch(url, {
          method: 'POST',
          headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          body: fd,
          credentials: 'same-origin'
        }).then(function (res) {
          var ct = res.headers.get('content-type') || '';
          if (ct.indexOf('application/json') !== -1) {
            return res.json().then(function (data) {
              return { ok: res.ok, status: res.status, data: data };
            });
          }
          return res.text().then(function () {
            return { ok: false, status: res.status, data: { message: 'Unexpected response from server.' } };
          });
        }).then(function (result) {
          if (result.ok && result.data && result.data.success) {
            showSaveToast();
            resetAddWorkFormFields();
            closeAddWorkModal();
            setTimeout(function () {
              window.location.reload();
            }, 500);
            return;
          }
          if (result.status === 422 && result.data && result.data.errors) {
            showWorkFormErrorsFromPayload(result.data);
            return;
          }
          var msg = (result.data && (result.data.message || result.data.error)) ? (result.data.message || result.data.error) : 'Something went wrong. Try again.';
          clearWorkFormErrors();
          $('#workFormBanner').removeClass('hidden').append($('<p></p>').text(msg));
          requestAnimationFrame(function () {
            scrollToFirstWorkFormError();
            var inner = document.querySelector('#addWorkModal .add-work-modal-inner');
            if (inner) inner.scrollTo({ top: 0, behavior: 'smooth' });
          });
        }).catch(function () {
          clearWorkFormErrors();
          $('#workFormBanner').removeClass('hidden').append($('<p></p>').text('Network error. Try again.'));
          requestAnimationFrame(function () {
            var inner = document.querySelector('#addWorkModal .add-work-modal-inner');
            if (inner) inner.scrollTo({ top: 0, behavior: 'smooth' });
          });
        }).finally(function () {
          $btn.prop('disabled', false).html(btnHtml);
        });
      }

      function updatePortfolioCardVisibility($card, isActive) {
        if (!$card || !$card.length) return;
        $card.attr('data-is-active', isActive ? '1' : '0');
        $card.toggleClass('off', !isActive);
        $card.find('.btn-toggle-portfolio-visibility')
          .toggleClass('active', !!isActive)
          .toggleClass('on', !!isActive)
          .attr('aria-checked', isActive ? 'true' : 'false');
        $card.find('.portfolio-visibility-label')
          .text(isActive ? 'Visible' : 'Hidden');
        updatePortfolioFilterCounts();
        applyPortfolioFilter();
      }

      function updatePortfolioFilterCounts() {
        var $cards = $('#portfolioGrid .portfolio-card');
        var all = $cards.length;
        var vis = $cards.filter('[data-is-active="1"]').length;
        var hid = all - vis;
        $('#pfFilterAllCnt').text(all ? all : '');
        $('#pfFilterVisCnt').text(vis ? vis : '');
        $('#pfFilterHidCnt').text(hid ? hid : '');
      }

      function applyPortfolioFilter() {
        var f = ($('#pfFilter .on').data('f') || 'all');
        $('#portfolioGrid .portfolio-card').each(function () {
          var active = String($(this).attr('data-is-active')) === '1';
          var show = f === 'all' || (f === 'vis' && active) || (f === 'hid' && !active);
          $(this).toggle(show);
        });
      }

      function persistPortfolioOrder() {
        var ids = [];
        $('#portfolioGrid .portfolio-card').each(function (index) {
          var id = parseInt($(this).attr('data-portfolio-id'), 10);
          if (!id) return;
          ids.push(id);
          $(this).attr('data-sort-order', index + 1);
        });
        if (!ids.length || !PORTFOLIO_REORDER_URL) return;

        $.ajax({
          url: PORTFOLIO_REORDER_URL,
          method: 'POST',
          contentType: 'application/json; charset=UTF-8',
          data: JSON.stringify({ ids: ids }),
          headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          }
        }).done(function (data) {
          if (data && data.message) {
            showToastMessage(data.message);
          }
        }).fail(function (xhr) {
          var msg = (xhr.responseJSON && xhr.responseJSON.message)
            ? xhr.responseJSON.message
            : 'Could not save portfolio order.';
          showToastMessage(msg);
        });
      }

      if (typeof Sortable !== 'undefined') {
        var portfolioGridEl = document.getElementById('portfolioGrid');
        if (portfolioGridEl) {
          Sortable.create(portfolioGridEl, {
            draggable: '.portfolio-card',
            handle: '.portfolio-drag-handle',
            animation: 150,
            ghostClass: 'sortable-ghost',
            chosenClass: 'sortable-chosen',
            filter: '#portfolioEmptyState',
            onEnd: function () {
              if (igImportBusy) return;
              persistPortfolioOrder();
            }
          });
        }
      }

      $(document).on('click', '.btn-toggle-portfolio-visibility', function () {
        var $toggle = $(this);
        if ($toggle.data('loading')) {
          return;
        }
        var toggleUrl = $toggle.data('toggle-url');
        if (!toggleUrl) {
          return;
        }
        var willBeActive = !$toggle.hasClass('active');
        $toggle.data('loading', true);
        fetch(toggleUrl, {
          method: 'PATCH',
          headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '',
            'Accept': 'application/json',
            'Content-Type': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin',
          body: JSON.stringify({ is_active: willBeActive })
        }).then(function (res) {
          return res.json().then(function (data) {
            return { ok: res.ok, data: data };
          });
        }).then(function (result) {
          if (!result.ok || !result.data || !result.data.success) {
            throw new Error((result.data && result.data.message) || 'Could not update visibility.');
          }
          var isActive = !!result.data.is_active;
          var portfolioId = String($toggle.data('portfolio-id') || '');
          var $card = $toggle.closest('.portfolio-card');
          updatePortfolioCardVisibility($card, isActive);
          if (portfolioId && window.PORTFOLIO_EDITOR_DATA && window.PORTFOLIO_EDITOR_DATA[portfolioId]) {
            window.PORTFOLIO_EDITOR_DATA[portfolioId].is_active = isActive;
          }
        }).catch(function (e) {
          mpToast(e.message || 'Could not update visibility.');
        }).finally(function () {
          $toggle.data('loading', false);
        });
      });

      $('#btnAddWork').on('click', function () {
        resetAddWorkFormFields();
        openAddWorkModal();
      });

      $(document).on('click', '.btn-edit-portfolio', function () {
        var id = $(this).data('portfolio-id');
        var updateUrl = $(this).data('update-url');
        if (!id) return;
        resetAddWorkFormFields();
        $('#workPortfolioId').val(String(id));
        $('#workPortfolioUpdateUrl').val(updateUrl || '');
        $('#addWorkModalTitle').text('Edit work');
        populateEditPortfolioForm(id);
        openAddWorkModal();
      });

      function openDeletePortfolioModal(delUrl) {
        if (!delUrl) return;
        $deletePortfolioModal.data('delete-url', delUrl);
        $('#deletePortfolioError').addClass('hidden').text('');
        $('#btnDeletePortfolioConfirm').prop('disabled', false);
        $('#btnDeletePortfolioConfirm .confirm-delete-icon').text('delete');
        $('#btnDeletePortfolioConfirm .confirm-delete-label').text('Delete');
        clearTimeout($deletePortfolioModal.data('closeTimer'));
        $deletePortfolioModal.addClass('modal-visible').attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
        requestAnimationFrame(function () {
          requestAnimationFrame(function () {
            $deletePortfolioModal.addClass('modal-open');
          });
        });
      }

      function closeDeletePortfolioModal() {
        $deletePortfolioModal.removeClass('modal-open');
        clearTimeout($deletePortfolioModal.data('closeTimer'));
        var t = setTimeout(function () {
          $deletePortfolioModal.removeClass('modal-visible').attr('aria-hidden', 'true');
          if (!$addWorkModal.hasClass('modal-open') && !$addWorkModal.hasClass('modal-visible') && !$disconnectInstagramModal.hasClass('modal-open')) {
            $('body').css('overflow', '');
          }
          $deletePortfolioModal.removeData('delete-url');
        }, MODAL_MS);
        $deletePortfolioModal.data('closeTimer', t);
      }

      function runPortfolioDeleteRequest(delUrl) {
        return fetch(delUrl, {
          method: 'DELETE',
          headers: {
            'X-CSRF-TOKEN': $('meta[name="csrf-token"]').attr('content') || '',
            'Accept': 'application/json',
            'X-Requested-With': 'XMLHttpRequest'
          },
          credentials: 'same-origin'
        }).then(function (res) {
          var ct = res.headers.get('content-type') || '';
          if (ct.indexOf('application/json') !== -1) {
            return res.json().then(function (data) {
              return { ok: res.ok, status: res.status, data: data };
            });
          }
          return res.text().then(function () {
            return { ok: false, status: res.status, data: {} };
          });
        });
      }

      $(document).on('click', '.btn-delete-portfolio', function () {
        var delUrl = $(this).data('delete-url');
        if (!delUrl) return;
        openDeletePortfolioModal(delUrl);
      });

      $('#btnDeletePortfolioCancel').on('click', closeDeletePortfolioModal);
      $deletePortfolioModal.on('click', function (e) {
        if (e.target === this) {
          closeDeletePortfolioModal();
        }
      });
      $deletePortfolioModal.find('.add-work-modal-inner').on('click', function (e) {
        e.stopPropagation();
      });

      function openDisconnectInstagramModal() {
        if (igImportBusy) return;
        clearTimeout($disconnectInstagramModal.data('closeTimer'));
        $disconnectInstagramModal.addClass('modal-visible').attr('aria-hidden', 'false');
        $('body').css('overflow', 'hidden');
        requestAnimationFrame(function () {
          requestAnimationFrame(function () {
            $disconnectInstagramModal.addClass('modal-open');
          });
        });
      }

      function closeDisconnectInstagramModal() {
        $disconnectInstagramModal.removeClass('modal-open');
        clearTimeout($disconnectInstagramModal.data('closeTimer'));
        var t = setTimeout(function () {
          $disconnectInstagramModal.removeClass('modal-visible').attr('aria-hidden', 'true');
          if (!$addWorkModal.hasClass('modal-open') && !$deletePortfolioModal.hasClass('modal-open') && !$igImportModal.hasClass('modal-open')) {
            $('body').css('overflow', '');
          }
        }, MODAL_MS);
        $disconnectInstagramModal.data('closeTimer', t);
      }

      $('#btnInstagramDisconnect').on('click', function (e) {
        e.preventDefault();
        openDisconnectInstagramModal();
      });
      $('#btnDisconnectInstagramCancel').on('click', closeDisconnectInstagramModal);
      $disconnectInstagramModal.on('click', function (e) {
        if (e.target === this) {
          closeDisconnectInstagramModal();
        }
      });
      $disconnectInstagramModal.find('.add-work-modal-inner').on('click', function (e) {
        e.stopPropagation();
      });
      $('#btnDisconnectInstagramConfirm').on('click', function () {
        var $form = $('#formInstagramDisconnect');
        if (!$form.length) return;
        $(this).prop('disabled', true);
        $form.trigger('submit');
      });

      $('#btnDeletePortfolioConfirm').on('click', function () {
        var delUrl = $deletePortfolioModal.data('delete-url');
        if (!delUrl) return;
        var $btn = $('#btnDeletePortfolioConfirm');
        $('#deletePortfolioError').addClass('hidden').text('');
        $btn.prop('disabled', true);
        $btn.find('.confirm-delete-icon').text('hourglass_empty').addClass('animate-pulse');
        $btn.find('.confirm-delete-label').text('Deleting…');
        runPortfolioDeleteRequest(delUrl).then(function (result) {
          if (result.ok && result.data && result.data.success) {
            closeDeletePortfolioModal();
            window.location.reload();
            return;
          }
          var msg = (result.data && result.data.message) ? result.data.message : 'Could not delete this piece.';
          $('#deletePortfolioError').removeClass('hidden').text(msg);
          $btn.prop('disabled', false);
          $btn.find('.confirm-delete-icon').text('delete').removeClass('animate-pulse');
          $btn.find('.confirm-delete-label').text('Delete');
        }).catch(function () {
          $('#deletePortfolioError').removeClass('hidden').text('Network error. Try again.');
          $btn.prop('disabled', false);
          $btn.find('.confirm-delete-icon').text('delete').removeClass('animate-pulse');
          $btn.find('.confirm-delete-label').text('Delete');
        });
      });
      $('#btnCloseAddWork, #btnCancelAddWork').on('click', closeAddWorkModal);
      $addWorkModal.on('click', function (e) {
        if (e.target === this) {
          closeAddWorkModal();
        }
      });
      $addWorkModal.find('.add-work-modal-inner').on('click', function (e) {
        e.stopPropagation();
      });

      function triggerWorkImagePicker() {
        var input = document.getElementById('workImage');
        if (input) input.click();
      }

      $('#btnReplaceWorkImage').on('click', function (e) {
        e.preventDefault();
        e.stopPropagation();
        triggerWorkImagePicker();
      });

      $('#workImageUpload').on('click', function (e) {
        e.preventDefault();
        triggerWorkImagePicker();
      });

      $('#workImage').on('change', function () {
        var file = this.files && this.files[0];
        if (file) {
          openWorkCropModalWithFile(file);
        }
      });

      $('#workImageUpload')
        .on('dragover', function (e) {
          e.preventDefault();
          e.stopPropagation();
          $(this).addClass('border-primary/60 bg-primary/5');
        })
        .on('dragleave drop', function (e) {
          e.preventDefault();
          e.stopPropagation();
          $(this).removeClass('border-primary/60 bg-primary/5');
        })
        .on('drop', function (e) {
          var file = e.originalEvent.dataTransfer && e.originalEvent.dataTransfer.files[0];
          if (file) {
            openWorkCropModalWithFile(file);
          }
        });

      $('#btnCropApply').on('click', applyWorkCrop);
      $('#btnCropCancel, #btnCropClose').on('click', function () {
        closeWorkCropModal();
        $('#workImage').val('');
      });

      $workCropModal.on('click', function (e) {
        if (e.target === this) {
          closeWorkCropModal();
          $('#workImage').val('');
        }
      });

      $('#workOtherStylesChips').on('click', '.style-chip', function () {
        var $btn = $(this);
        if ($btn.prop('disabled')) return;
        var val = $btn.attr('data-value');
        var $opt = workOtherStyleOptionByValue(val);
        if ($btn.hasClass('is-selected')) {
          $btn.removeClass('is-selected');
          $opt.prop('selected', false);
        } else {
          if ($('#workOtherStylesChips .style-chip.is-selected').length >= 2) return;
          $btn.addClass('is-selected');
          $opt.prop('selected', true);
        }
        updateOtherStylesChipsUI();
      });

      $('#workPlacementsChips').on('click', '.style-chip', function () {
        var $btn = $(this);
        if ($btn.prop('disabled')) return;
        var val = $btn.attr('data-value');
        if ($btn.hasClass('is-selected')) {
          $('#workPlacement').val('');
        } else {
          $('#workPlacement').val(val);
        }
        syncWorkPlacementsChipsFromSelect();
      });

      $('#workToggleVisibility, #workToggleSensitive').on('click', function () {
        var on = !$(this).hasClass('active');
        $(this).toggleClass('active', on).toggleClass('on', on).attr('aria-checked', on ? 'true' : 'false');
      });

      $(document).on('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if ($workCropModal.hasClass('is-open')) {
          closeWorkCropModal();
          $('#workImage').val('');
          return;
        }
        if ($deletePortfolioModal.hasClass('modal-open')) {
          closeDeletePortfolioModal();
          return;
        }
        if ($disconnectInstagramModal.hasClass('modal-open')) {
          closeDisconnectInstagramModal();
          return;
        }
        if ($addWorkModal.hasClass('modal-open')) {
          closeAddWorkModal();
        }
      });

      $('#btnSaveWork').on('click', saveWork);

      syncOtherStylesChipsFromSelect();
      syncWorkPlacementsChipsFromSelect();
    });
  </script>
@include('partials.page-quick-links-script')
@endsection