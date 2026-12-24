<style>
  .account-plan-card { border: 1px solid #eadcf0; border-radius: 20px; background: #fff; padding: 24px 28px 26px; }
  .account-plan-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 24px; }
  .account-plan-eyebrow { margin: 0 0 8px; color: #77707f; font-size: 12px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; }
  .account-plan-title-row { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; }
  .account-plan-title-row h2 { margin: 0; color: #17131b; font-size: 28px; font-weight: 800; letter-spacing: -.03em; line-height: 1.15; }
  .account-plan-badge, .account-plan-current { display: inline-flex; align-items: center; gap: 6px; border-radius: 999px; padding: 5px 11px; font-size: 12px; font-weight: 700; white-space: nowrap; }
  .account-plan-badge { background: #f0e8ff; color: #3e007c; }
  .account-plan-badge svg { flex: none; }
  .account-plan-trial-badge { background: #ead9ff; color: #3e007c; }
  .account-plan-current { background: #efedf0; color: #4b4452; }
  .account-plan-description { margin: 10px 0 16px; color: #4b4452; font-size: 15px; line-height: 1.5; }
  .account-plan-terms { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
  .account-plan-term { min-height: 66px; border-radius: 14px; background: #f7f2fc; padding: 11px 14px; }
  .account-plan-term strong, .account-plan-term span { display: block; }
  .account-plan-term strong { color: #19151d; font-size: 15px; font-weight: 800; line-height: 1.35; }
  .account-plan-term span { margin-top: 2px; color: #3f3848; font-size: 14px; line-height: 1.4; }
  .account-plan-action { flex: none; border: 1.5px solid #d9d2dc; border-radius: 10px; background: #fff; padding: 11px 16px; color: #1d1a21; font: inherit; font-size: 14px; font-weight: 700; white-space: nowrap; cursor: pointer; }
  .account-plan-action:hover { border-color: #1d1a21; }
  .account-plan-action:disabled, .pcat-btn:disabled { cursor: default; opacity: .6; }
  .account-plan-note { margin: 16px 0 0; color: #77707f; font-size: 14px; line-height: 1.55; }
  .account-plan-empty { max-width: 620px; color: #77707f; font-size: 14px; line-height: 1.6; }
  .account-plan-empty h2 { margin: 0 0 8px; color: #17131b; font-size: 22px; font-weight: 800; }
  .account-plan-empty p { margin: 0; }
  /* Billing card (paid plans) */
  .account-billing { margin-top: 16px; padding-bottom: 20px; }
  .account-billing-title { margin: 0; padding-bottom: 16px; border-bottom: 1px solid #eee7f1; color: #17131b; font-size: 19px; font-weight: 800; }
  .account-billing-row { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 16px 0; border-bottom: 1px solid #eee7f1; }
  .account-billing-row:last-of-type { border-bottom: 0; padding-bottom: 6px; }
  .account-billing-row strong, .account-billing-row span { display: block; }
  .account-billing-row strong { color: #19151d; font-size: 16px; font-weight: 800; line-height: 1.35; }
  .account-billing-row span { margin-top: 2px; color: #3f3848; font-size: 15px; line-height: 1.45; }
  .account-billing-amount { flex: none; color: #17131b; font-size: 16px; font-weight: 800; white-space: nowrap; }
  .account-billing-add { flex: none; border: 0; border-radius: 10px; background: #3e007c; padding: 12px 20px; color: #fff; font: inherit; font-size: 15px; font-weight: 700; white-space: nowrap; cursor: pointer; }
  .account-billing-add:hover { background: #2f005f; }
  .account-billing-note { margin: 12px 0 0; color: #77707f; font-size: 13.5px; line-height: 1.55; }
  .account-billing-alert { display: flex; gap: 10px; align-items: flex-start; margin-top: 16px; border-radius: 12px; background: #fdecec; padding: 12px 14px; color: #9b1c1c; font-size: 14px; font-weight: 600; line-height: 1.45; }
  .account-billing-alert .material-symbols-outlined { flex: none; font-size: 20px; }
  .account-invoice-status { display: inline-block; border-radius: 999px; background: #efedf0; padding: 4px 11px; color: #4b4452; font-size: 13px; font-weight: 700; line-height: 1.3; }
  .account-invoice-status.is-paid { background: #e6f6ee; color: #146c43; }
  .account-invoice-status.is-due, .account-invoice-status.is-unpaid { background: #fdecec; color: #9b1c1c; }
  .account-invoices { margin-top: 16px; }
  .account-invoices-head { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
  .account-invoices-title { margin: 0 0 10px; color: #17131b; font-size: 19px; font-weight: 800; }
  .account-invoices-email { color: #6f6878; font-size: 14px; line-height: 1.5; overflow-wrap: anywhere; text-align: right; }
  .account-invoices-tabs { display: flex; flex-wrap: wrap; gap: 8px; }
  .account-invoices-tabs button { border: 1px solid #ddd6e2; border-radius: 999px; background: #fff; padding: 8px 16px; color: #3f3848; font: inherit; font-size: 15px; font-weight: 600; cursor: pointer; }
  .account-invoices-tabs button:hover { border-color: #b9acc5; }
  .account-invoices-tabs button.is-on { border-color: #3e007c; background: #3e007c; color: #fff; }
  .account-invoices-row { display: grid; grid-template-columns: minmax(110px, 1.1fr) minmax(0, 3fr) minmax(80px, .9fr) minmax(90px, .8fr) 90px; gap: 16px; align-items: center; padding: 16px 0; border-bottom: 1px solid #eee7f1; color: #3f3848; font-size: 15px; }
  .account-invoices-row[hidden] { display: none; }
  .account-invoices-row.is-head { padding: 9px 0; border-radius: 6px 6px 0 0; background: #faf8fb; color: #77707f; font-size: 12.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; }
  .account-invoices-row .is-amount { text-align: right; }
  .account-invoices-date { color: #3f3848; }
  .account-invoices-for strong, .account-invoices-for small { display: block; }
  .account-invoices-for strong { color: #17131b; font-size: 15.5px; font-weight: 800; line-height: 1.35; }
  .account-invoices-for small { margin-top: 2px; color: #6f6878; font-size: 14px; line-height: 1.4; }
  .account-invoices-amount { color: #17131b; font-weight: 800; white-space: nowrap; }
  .account-invoices-action { text-align: right; }
  .account-invoices-action a { display: inline-flex; align-items: center; gap: 6px; color: #3e007c; font-weight: 700; text-decoration: none; white-space: nowrap; }
  .account-invoices-action a:hover { text-decoration: underline; }
  .account-invoices-action .material-symbols-outlined { font-size: 19px; }
  .account-invoices-empty { margin: 14px 0 0; color: #6f6878; font-size: 15px; }
  .account-invoices-foot { margin: 16px 0 0; color: #77707f; font-size: 13.5px; line-height: 1.55; }
  .account-invoices .sr-only { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); white-space: nowrap; }
  @media (max-width: 760px) {
    .account-invoices-head { flex-direction: column; gap: 6px; }
    .account-invoices-email { text-align: left; }
    .account-invoices-row.is-head { display: none; }
    .account-invoices-row { grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "for amount" "date status" "action action"; gap: 6px 12px; }
    .account-invoices-row > :nth-child(1) { grid-area: date; color: #6f6878; font-size: 14px; }
    .account-invoices-row > :nth-child(2) { grid-area: for; }
    .account-invoices-row > :nth-child(3) { grid-area: status; justify-self: end; }
    .account-invoices-row > :nth-child(4) { grid-area: amount; }
    .account-invoices-row > :nth-child(5) { grid-area: action; text-align: left; }
  }
  @media (max-width: 900px) {
    .account-plan-terms { grid-template-columns: repeat(2, minmax(0, 1fr)); }
  }
  @media (max-width: 520px) {
    .account-billing-row { flex-wrap: wrap; }
    .account-billing-amount { white-space: normal; }
  }
  @media (max-width: 700px) {
    .account-plan-card { padding: 20px 18px; }
    .account-plan-header { flex-direction: column; gap: 8px; }
  }
  @media (max-width: 440px) {
    .account-plan-terms { grid-template-columns: 1fr; }
    .account-plan-title-row h2 { font-size: 25px; }
  }
</style>
