<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Book a journey · Central Executive Transfers</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='22' fill='%230b0b0c'/><text x='50' y='72' font-size='64' text-anchor='middle' fill='%23FBBA2A' font-family='Georgia,serif' font-weight='bold'>C</text></svg>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --gold:#FBBA2A; --gold-deep:#E9A413;
            --ink:#0b0b0c; --ink-2:#17171a;
            --paper:#ffffff; --cream:#fbfaf6;
            --line:#e9e7e0; --muted:#6a6a70; --muted-2:#74747c;
            --ok:#1f8b4c; --err:#c02626;
            --shadow:0 24px 60px -24px rgba(0,0,0,.45), 0 8px 24px -12px rgba(0,0,0,.25);
            --radius:16px;
        }
        * { box-sizing:border-box; }
        /* Ensure [hidden] always wins over component display rules (flex/grid),
           so gated bits (account payment, meet & greet, panels) stay hidden. */
        [hidden] { display:none !important; }
        html, body { margin:0; }
        body {
            font-family:"Inter",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;
            color:var(--ink); background:transparent; line-height:1.45; -webkit-font-smoothing:antialiased;
        }
        html.standalone body {
            background:
                radial-gradient(1200px 500px at 50% -10%, rgba(251,186,42,.18), transparent 60%),
                radial-gradient(800px 600px at 100% 0%, rgba(251,186,42,.06), transparent 55%),
                linear-gradient(180deg, #0b0b0c 0%, #121216 55%, #0b0b0c 100%);
            min-height:100vh; padding:32px 16px 44px;
        }
        html.standalone .cet-tagline-top { display:block; }

        .cet-tagline-top { display:none; text-align:center; margin:0 0 20px; }
        .cet-tagline-top .k { color:var(--gold); font-weight:800; letter-spacing:3px; font-size:12px; text-transform:uppercase; }
        .cet-tagline-top .t { color:#f4f2ec; font-size:26px; font-weight:800; letter-spacing:-.4px; margin-top:6px; }
        .cet-tagline-top .s { color:#b9b8b2; font-size:13px; margin-top:4px; }

        .cet-widget { max-width:600px; margin:0 auto; background:var(--paper);
            border:1px solid var(--line); border-radius:var(--radius); box-shadow:var(--shadow); overflow:hidden; }

        .cet-hero {
            background:radial-gradient(600px 200px at 12% -40%, rgba(251,186,42,.30), transparent 60%),
                linear-gradient(135deg, #17171a 0%, #0b0b0c 100%);
            color:#fff; padding:11px 20px 11px; position:relative;
            display:flex; flex-direction:column;
        }
        .cet-hero::after { content:""; position:absolute; left:0; right:0; bottom:0; height:3px;
            background:linear-gradient(90deg, var(--gold), var(--gold-deep)); }
        .cet-brand { display:flex; align-items:center; gap:10px; }
        .cet-mark { width:34px; height:34px; border-radius:9px; background:var(--gold); color:#0b0b0c;
            font-family:Georgia,serif; font-weight:800; font-size:22px; display:grid; place-items:center; flex:0 0 auto; }
        .cet-brand .name { font-weight:800; letter-spacing:1.5px; font-size:15px; line-height:1.1; }
        .cet-brand .name span { color:var(--gold); }
        .cet-brand .sub { color:#b7b6b0; font-size:11px; letter-spacing:.5px; margin-top:2px; }
        .cet-hero h1 { margin:8px 0 1px; font-size:17px; font-weight:800; letter-spacing:-.4px; }
        .cet-hero p { margin:0; color:#c7c6c0; font-size:12.5px; }

        /* Language switcher (ETO-style) — drives Google's free website translation. */
        .cet-lang { align-self:flex-end; display:inline-flex; align-items:center; gap:5px;
            background:rgba(255,255,255,.12); border:1px solid rgba(255,255,255,.22); border-radius:999px;
            padding:5px 8px 5px 11px; margin-bottom:12px; z-index:5; }
        .cet-lang .ic { font-size:13px; line-height:1; }
        .cet-lang select { background:transparent; border:0; color:#fff; font-family:inherit; font-size:12.5px;
            font-weight:700; cursor:pointer; outline:none; padding-right:2px; }
        .cet-lang select option { color:#111; }
        /* Hide Google's own gadget + top banner; keep the page from being pushed down. */
        #google_translate_element { display:none; }
        .goog-te-banner-frame, .goog-te-gadget-icon, .skiptranslate iframe { display:none !important; }
        body { top:0 !important; }
        /* Google wraps translated runs in <font> — keep them inheriting our styles. */
        font { font:inherit !important; color:inherit !important; background:transparent !important; }

        /* Progress steps */
        .cet-steps { display:flex; align-items:center; gap:6px; padding:10px 20px 2px; }
        .cet-steps .st { display:flex; align-items:center; gap:8px; }
        .cet-steps .num { width:26px; height:26px; border-radius:50%; display:grid; place-items:center;
            font-size:13px; font-weight:800; background:#eee; color:#9a9aa2; flex:0 0 auto; transition:.2s; }
        .cet-steps .lbl { font-size:12px; font-weight:700; color:var(--muted-2); text-transform:uppercase; letter-spacing:.6px; }
        .cet-steps .st.active .num { background:var(--gold); color:#0b0b0c; box-shadow:0 4px 12px -4px rgba(233,164,19,.7); }
        .cet-steps .st.active .lbl { color:var(--ink); }
        .cet-steps .st.done .num { background:var(--ink); color:#fff; }
        .cet-steps .bar { flex:1; height:2px; background:#ececec; border-radius:2px; }
        .cet-steps .bar.fill { background:var(--gold); }
        .cet-steps [hidden] { display:none !important; }
        .cet-help a, #b-server-errors a { color:var(--gold); font-weight:600; word-break:break-word; }
        @media (max-width:460px){ .cet-steps .lbl { display:none; } }

        .cet-body { padding:10px 20px 14px; }

        .cet-step[hidden] { display:none; }
        .cet-step-title { font-size:15px; font-weight:800; margin:2px 0 8px; letter-spacing:-.2px; }
        /* Booking summary on the details step */
        .cet-summary { border:1px solid var(--line); border-radius:14px; background:var(--cream); padding:14px 16px; margin-bottom:16px; }
        .cet-summary h4 { margin:0 0 10px; font-size:12px; font-weight:800; letter-spacing:.7px; text-transform:uppercase; color:var(--muted); }
        .cet-summary .row { display:flex; justify-content:space-between; gap:14px; padding:5px 0; font-size:13.5px; }
        .cet-summary .row .k { color:var(--muted); flex:0 0 auto; }
        .cet-summary .row .v { font-weight:700; text-align:right; }
        .cet-summary .tot { margin-top:8px; padding-top:10px; border-top:1px solid var(--line); }
        .cet-summary .tot .v { font-size:18px; font-weight:800; }

        .cet-field { margin-bottom:7px; }
        .cet-field label { display:block; font-size:12px; font-weight:600; color:#3a3a40; margin-bottom:4px; }
        .cet-field label .opt { font-weight:400; color:var(--muted-2); }
        .cet-field input, .cet-field select, .cet-field textarea {
            width:100%; padding:8px 11px; border:1px solid var(--line); border-radius:10px;
            font-size:14px; background:var(--cream); font-family:inherit; color:var(--ink);
            transition:border-color .15s, box-shadow .15s, background .15s;
        }
        .cet-field input::placeholder, .cet-field textarea::placeholder { color:#b3b2ad; }
        .cet-field input:focus, .cet-field select:focus, .cet-field textarea:focus {
            outline:none; border-color:var(--gold); background:#fff; box-shadow:0 0 0 4px rgba(251,186,42,.18); }
        .cet-field.bad input, .cet-field.bad textarea { border-color:var(--err); background:#fdf3f3; }
        .cet-field.icon { position:relative; }
        .cet-field.icon input { padding-right:46px; }
        /* Address stays full width (never cropped); the postcode sits on its own
           line below it as a compact box. */
        .cet-addr-row .cet-field { margin-bottom:12px; }
        .cet-pc { max-width:180px; }
        /* The location/clear button turns into a red ✕ when the field has an address. */
        .cet-field.icon .geo.is-clear { color:var(--err); font-weight:700; }
        /* "Use my current location" button (like ETO's crosshair). */
        .cet-field.icon .geo { position:absolute; right:7px; top:25px; width:38px; height:40px; border:0;
            background:transparent; color:var(--muted); font-size:20px; line-height:1; cursor:pointer;
            display:grid; place-items:center; border-radius:9px; transition:background .15s, color .15s; }
        .cet-field.icon .geo:hover { background:rgba(0,0,0,.05); color:var(--gold-deep); }
        .cet-field.icon .geo.busy { opacity:.5; cursor:default; }
        .cet-field.icon .geo.busy::after { content:""; }
        .cet-stop-row { position:relative; display:flex; align-items:center; gap:8px; margin-bottom:8px; }
        .cet-stop-row .pin { position:absolute; left:13px; top:50%; transform:translateY(-50%); font-size:14px; pointer-events:none; }
        .cet-stop-row input { flex:1; padding-left:38px; }
        .cet-stop-mv { color:#0b0b0c !important; width:34px !important; }
        .cet-stop-x { flex:0 0 auto; width:40px; height:44px; border:1px solid var(--line); border-radius:11px; background:#fff; color:var(--err,#c02626); font-size:16px; font-weight:800; cursor:pointer; }
        .cet-addstop { border:1px dashed var(--line); background:var(--cream,#fbfaf6); border-radius:11px; padding:10px 14px; font-weight:700; font-size:13px; cursor:pointer; color:var(--ink,#111); }
        .cet-addstop:disabled { opacity:.5; cursor:default; }
        .cet-swap { border:1px solid var(--line); background:#fff; border-radius:999px; padding:6px 13px; font-weight:700; font-size:12.5px; cursor:pointer; color:var(--ink,#111); display:inline-flex; align-items:center; gap:6px; }
        .cet-swap:hover { background:var(--cream,#fbfaf6); border-color:var(--gold,#FBBA2A); color:var(--gold-deep,#9a7400); }
        .cet-swap:active { transform:translateY(1px); }
        .cet-acctbar { border:1px solid var(--line); border-radius:12px; padding:12px 14px; margin-bottom:14px; background:var(--cream,#fbfaf6); }
        .cet-linkbtn { background:none; border:0; padding:0; color:var(--gold-deep,#E9A413); font-weight:700; font-size:13.5px; cursor:pointer; text-decoration:underline; }
        #b-loggedin { font-size:14px; color:#1f7a44; font-weight:600; }
        #b-loggedin #b-me-acct { color:var(--muted,#666); font-weight:500; }
        .cet-bad-note { background:#fbeaea; color:#b32020; border-radius:8px; padding:8px 10px; font-size:13px; }
        .cet-two { display:grid; grid-template-columns:1fr 1fr; gap:10px; }
        @media (max-width:460px){ .cet-two { grid-template-columns:1fr; } }

        /* Vehicle cards — a tidy 3-column grid: photo · details · tick. The price
           sits on its own line inside the details so it never collides with the
           capacity text, and each capacity stat stays on one piece when it wraps. */
        .cet-vehs { display:flex; flex-direction:column; gap:10px; }
        .cet-veh { display:grid; grid-template-columns:88px 1fr 22px; gap:12px; align-items:center;
            padding:12px; border:1.5px solid var(--line); border-radius:16px; background:var(--cream);
            cursor:pointer; position:relative; transition:transform .12s ease,border-color .15s,box-shadow .15s; }
        @media (min-width:440px){ .cet-veh { grid-template-columns:118px 1fr 24px; gap:15px; padding:13px 15px; } }
        .cet-veh:hover { border-color:var(--gold-deep); background:#fff; box-shadow:0 8px 20px rgba(0,0,0,.07); transform:translateY(-1px); }
        .cet-veh input { position:absolute; opacity:0; pointer-events:none; }
        .cet-veh.sel { border-color:var(--gold); background:#fff; box-shadow:0 0 0 4px rgba(251,186,42,.16); }
        /* Uniform premium photo tile: the whole car shows (contain, never cropped),
           centred on a soft white ground with a subtle drop shadow. */
        .cet-veh-img { width:100%; height:64px; border-radius:12px; overflow:hidden; padding:7px;
            border:1px solid var(--line);
            background:radial-gradient(130% 130% at 50% 16%,#ffffff 0%,#f1efe8 100%);
            display:grid; place-items:center; }
        @media (min-width:440px){ .cet-veh-img { height:78px; padding:8px; } }
        .cet-veh-img img { width:100%; height:100%; object-fit:contain; object-position:center;
            filter:drop-shadow(0 6px 9px rgba(0,0,0,.16)); }
        .cet-veh-img svg { width:82px; height:auto; opacity:.8; }
        .cet-veh.sel .cet-veh-img { border-color:rgba(251,186,42,.55); }
        .cet-veh-meta { min-width:0; }
        .cet-veh-name { font-weight:800; font-size:16px; line-height:1.15; letter-spacing:-.2px; }
        .cet-veh-tag { font-size:12px; color:var(--gold-deep); font-weight:700; margin-top:2px; }
        .cet-veh-cap { display:flex; flex-wrap:wrap; gap:3px 12px; margin-top:6px; font-size:11.5px; color:var(--muted); }
        .cet-veh-cap span { white-space:nowrap; }
        /* Price on its own line under the details. */
        .cet-veh-price { margin-top:8px; }
        .cet-veh-price .amt { font-weight:900; font-size:19px; letter-spacing:-.4px; color:var(--ink); }
        .cet-veh-price .amt.poa { font-size:14px; font-weight:800; color:var(--muted); }
        .cet-veh-price .sub { font-size:11px; color:var(--muted-2); font-weight:600; margin-left:6px; }
        .cet-veh-tick { width:22px; height:22px; border-radius:50%; border:2px solid var(--line);
            display:grid; place-items:center; color:#fff; font-size:12px; font-weight:900; }
        @media (min-width:440px){ .cet-veh-tick { width:24px; height:24px; font-size:13px; } }
        .cet-veh.sel .cet-veh-tick { background:var(--gold); border-color:var(--gold); color:#0b0b0c; }
        .cet-veh[hidden] { display:none; }
        /* A vehicle that can't fit the party/luggage is greyed and not selectable. */
        .cet-veh.unfit { opacity:.5; filter:grayscale(.55); cursor:not-allowed; }
        .cet-veh.unfit:hover { border-color:var(--line); background:var(--cream); box-shadow:none; transform:none; }
        .cet-veh.unfit .cet-veh-price { display:none; }
        .cet-veh-warn { display:none; margin-top:7px; font-size:11.5px; font-weight:700; color:var(--err); }
        .cet-veh.unfit .cet-veh-warn { display:block; }

        /* Extras (step 3) — ETO-style add-ons. */
        .cet-mini-title { font-size:14px; font-weight:800; margin:18px 0 9px; letter-spacing:-.2px; display:flex; align-items:center; gap:7px; }
        .cet-mini-title .opt { font-weight:500; }
        .cet-check { display:flex; align-items:center; gap:11px; border:1px solid var(--line); border-radius:12px;
            padding:12px 13px; cursor:pointer; background:var(--cream); font-size:14px; font-weight:600; }
        .cet-check:hover { border-color:var(--gold-deep); background:#fff; }
        .cet-check input { width:19px; height:19px; flex:0 0 auto; accent-color:var(--gold-deep); }
        .cet-check .px { margin-left:auto; font-weight:800; color:var(--ink); }
        .cet-check.on { border-color:var(--gold); background:#fff; box-shadow:0 0 0 3px rgba(251,186,42,.14); }
        /* ETO-style auth tabs (guest / sign in / register). */
        .cet-authtabs { display:flex; gap:6px; margin-bottom:14px; background:var(--cream); border:1px solid var(--line); border-radius:12px; padding:4px; }
        .cet-authtabs button { flex:1; padding:9px 6px; border:0; border-radius:9px; background:transparent; font-weight:700; font-size:13px; color:var(--muted); cursor:pointer; }
        .cet-authtabs button.on { background:#fff; color:var(--ink); box-shadow:0 1px 3px rgba(0,0,0,.10); }
        .cet-signedin { border:1px solid #bfe6cd; background:#eef8f1; color:#1f7a44; border-radius:12px; padding:11px 14px; font-size:14px; font-weight:600; margin-bottom:14px; }
        .cet-signedin #b-me-acct { color:var(--muted); font-weight:500; }
        .cet-btn-sm { padding:9px 18px; font-size:14px; }
        /* Compact extras list. */
        .cet-xtras { display:flex; flex-direction:column; gap:8px; }
        .cet-check-sm { padding:10px 12px; font-size:13.5px; font-weight:600; gap:10px; }
        .cet-check-sm input { width:17px; height:17px; }
        .cet-check-sm .opt { font-weight:400; color:var(--muted-2); font-size:12.5px; }
        .cet-check-sm .px { margin-left:auto; font-weight:800; color:var(--ink); font-size:13px; }
        .cet-steppers { display:grid; grid-template-columns:1fr 1fr 1fr; gap:10px; margin-top:2px; }
        @media (max-width:460px){ .cet-steppers { grid-template-columns:1fr; } }
        .cet-stepper label { display:block; font-size:12.5px; font-weight:600; color:#3a3a40; margin-bottom:6px; }
        .cet-stepper label .opt { font-weight:400; color:var(--muted-2); }
        .cet-stepper .ctrl { display:flex; align-items:center; border:1px solid var(--line); border-radius:11px; overflow:hidden; background:var(--cream); }
        .cet-stepper .ctrl button { width:44px; height:46px; border:0; background:transparent; font-size:22px; font-weight:700;
            color:var(--gold-deep); cursor:pointer; line-height:1; flex:0 0 auto; }
        .cet-stepper .ctrl button:active { background:#f2efe6; }
        .cet-stepper .ctrl input { border:0; background:transparent; text-align:center; font-size:16px; font-weight:800;
            width:100%; padding:12px 0; -moz-appearance:textfield; }
        .cet-stepper .ctrl input::-webkit-outer-spin-button,
        .cet-stepper .ctrl input::-webkit-inner-spin-button { -webkit-appearance:none; margin:0; }

        .cet-vat { display:flex; gap:11px; align-items:flex-start; margin-top:16px; padding:13px 14px;
            border:1px dashed var(--line); border-radius:12px; background:var(--cream); cursor:pointer; }
        .cet-vat input { width:19px; height:19px; margin-top:2px; flex:0 0 auto; accent-color:var(--gold-deep); }
        .cet-vat .t { font-size:13px; color:var(--muted); line-height:1.4; }
        .cet-vat .t b { color:var(--ink); }
        .cet-vat.on { border-style:solid; border-color:var(--gold); background:#fff; box-shadow:0 0 0 3px rgba(251,186,42,.14); }

        /* Payment method (ETO-style radios). */
        .cet-pay { display:flex; align-items:center; gap:11px; border:1.5px solid var(--line); border-radius:12px;
            padding:10px 12px; cursor:pointer; background:var(--cream); margin-top:7px; }
        .cet-pay:hover { border-color:var(--gold-deep); background:#fff; }
        .cet-pay input { width:19px; height:19px; flex:0 0 auto; accent-color:var(--gold-deep); }
        .cet-pay .t { font-size:14px; }
        .cet-pay .t .opt { color:var(--muted-2); font-weight:400; }
        .cet-pay.on { border-color:var(--gold); background:#fff; box-shadow:0 0 0 3px rgba(251,186,42,.14); }

        /* Total price band. */
        .cet-total { display:flex; align-items:center; justify-content:space-between; gap:14px; margin-top:16px;
            padding:14px 16px; border-radius:13px; background:linear-gradient(135deg,#fff9ea,#fdf3d6);
            border:1px solid var(--gold); box-shadow:0 6px 18px -10px rgba(233,164,19,.5); }
        .cet-total .lbl { font-size:13px; font-weight:700; color:var(--ink); text-transform:uppercase; letter-spacing:.5px; }
        .cet-total .amt { font-size:26px; font-weight:900; letter-spacing:-.6px; }
        .cet-total .amt small { font-size:11px; font-weight:600; color:var(--muted); }

        /* Terms / privacy acceptance. */
        .cet-agree { display:flex; align-items:center; gap:10px; margin-top:11px; font-size:13.5px; color:#3a3a40; cursor:pointer; }
        .cet-agree input { width:18px; height:18px; flex:0 0 auto; accent-color:var(--gold-deep); }
        .cet-agree a { color:var(--gold-deep); font-weight:700; }

        /* Short-notice note: a calm gold INFO box, not an error (directors, 18 Dec 2026). */
        .cet-banner { display:none; margin:0 0 14px; padding:12px 14px; border-radius:11px; font-size:13.5px;
            background:rgba(251,186,42,.12); border:1px solid rgba(251,186,42,.55); color:#fde7b0; font-weight:500; line-height:1.5; }
        .cet-banner.show { display:block; }

        .cet-actions { display:flex; gap:10px; margin-top:13px; }
        /* Small ETO-style hand-off to the payment page. */
        .cet-redirect { max-width:340px; margin:18px auto; padding:18px 18px 14px; text-align:center;
            border:1px solid var(--line); border-radius:12px; background:var(--cream); }
        .cet-redirect-t { margin:0 0 10px; font-size:15px; font-weight:600; }
        .cet-redirect-btn { display:inline-block; padding:9px 16px; border-radius:8px; font-size:14px; font-weight:700;
            text-decoration:none; color:#0b0b0c; background:var(--gold); }
        .cet-redirect-btn:hover { filter:brightness(1.05); }
        .cet-redirect-ref { margin:10px 0 0; font-size:12px; color:var(--muted); }
        .cet-spin { width:22px; height:22px; margin:0 auto 10px; border-radius:50%;
            border:2px solid var(--line); border-top-color:var(--gold); animation:cetSpin .8s linear infinite; }
        .cet-spin[hidden] { display:none; }
        @keyframes cetSpin { to { transform:rotate(360deg); } }
        @media (prefers-reduced-motion: reduce) { .cet-spin { animation:none; } }
        .cet-btn { flex:1; padding:13px; border:0; border-radius:12px;
            background:linear-gradient(135deg, var(--gold), var(--gold-deep)); color:#0b0b0c;
            font-weight:800; font-size:16px; cursor:pointer; letter-spacing:.2px;
            box-shadow:0 10px 24px -10px rgba(233,164,19,.7); transition:transform .12s, filter .12s; }
        .cet-btn:hover { transform:translateY(-1px); filter:brightness(1.03); }
        .cet-btn:active { transform:translateY(0); }
        .cet-btn:disabled { opacity:.6; cursor:default; transform:none; box-shadow:none; }
        .cet-back { flex:0 0 auto; padding:15px 20px; border:1.5px solid var(--line); border-radius:12px;
            background:#fff; color:var(--ink); font-weight:700; font-size:15px; cursor:pointer; }
        .cet-back:hover { background:#f5f4f0; }

        .cet-err { color:var(--err); font-size:13px; margin-top:10px; background:rgba(192,38,38,.07);
            border:1px solid rgba(192,38,38,.25); border-radius:9px; padding:9px 11px; display:none; }
        .cet-foot { text-align:center; color:var(--muted); font-size:11.5px; margin-top:12px; }

        .cet-trust { display:flex; gap:8px; flex-wrap:wrap; margin-top:16px; padding-top:16px; border-top:1px solid var(--line); }
        .cet-trust span { flex:1; min-width:120px; display:flex; align-items:center; gap:7px; font-size:11.5px; color:#4a4a50; font-weight:600; }
        .cet-trust .ic { color:var(--gold-deep); font-size:14px; }

        /* "Add a return?" prompt shown when a one-way booking moves on. */
        /* Anchored to the BOTTOM (near the Continue button the customer just tapped) —
           centring it in the tall iframe put it above the visible area, so it got missed. */
        .cet-modal { position:fixed; inset:0; z-index:60; display:grid; place-items:end center; padding:20px 20px 30px;
            background:rgba(11,11,12,.55); backdrop-filter:blur(3px); }
        .cet-modal[hidden] { display:none; }
        .cet-modal-card { background:var(--paper); border-radius:16px; max-width:380px; width:100%;
            box-shadow:var(--shadow); padding:24px 22px 20px; text-align:center; }
        .cet-modal-emoji { font-size:34px; line-height:1; margin-bottom:8px; }
        .cet-modal-card h3 { margin:0 0 8px; font-size:19px; font-weight:800; letter-spacing:-.3px; }
        .cet-modal-card p { margin:0 0 18px; font-size:14px; color:var(--muted); line-height:1.5; }
        .cet-modal-actions { display:flex; flex-direction:column; gap:9px; }
        .cet-modal-actions .cet-btn, .cet-modal-actions .cet-back { flex:none; width:100%; }

        .cet-hp { position:absolute; left:-9999px; width:1px; height:1px; overflow:hidden; }
        .cet-done { text-align:center; padding:30px 12px 34px; }
        .cet-done .tick { width:70px; height:70px; border-radius:50%; margin:0 auto 14px;
            background:radial-gradient(circle at 50% 35%, #34c56f, #1f8b4c); color:#fff; font-size:36px;
            display:grid; place-items:center; box-shadow:0 12px 30px -12px rgba(31,139,76,.7); }
        .cet-done h2 { margin:6px 0 6px; font-size:22px; font-weight:800; }
        .cet-ref { display:inline-block; margin-top:2px; font-weight:800; letter-spacing:1px;
            background:var(--cream); border:1px dashed var(--gold); border-radius:8px; padding:5px 12px; color:var(--ink); }

        /* ============================================================
           DARK PREMIUM THEME — matches the website (black/gold, Sora).
           Re-skins by flipping the palette + spot-fixing the few places
           that hard-coded a light colour. Markup & JS unchanged.
           ============================================================ */
        :root{
            --paper:#131318; --cream:#1b1b22; --line:#2a2a33; --ink:#f0eef6;
            --muted:#a2a2ac; --muted-2:#6f6f7a;
            --shadow:0 40px 90px -40px rgba(0,0,0,.85),0 12px 30px -16px rgba(0,0,0,.6);
        }
        .cet-step-title,.cet-mini-title{font-family:'Sora','Inter',sans-serif}
        .cet-widget{background:linear-gradient(180deg,#15151b,#0f0f14)}
        .cet-field label{color:#b7b7c2}
        .cet-field input,.cet-field select,.cet-field textarea{background:var(--cream);color:#fff;border-color:var(--line)}
        .cet-field input::placeholder,.cet-field textarea::placeholder{color:#6d6d78}
        .cet-field input:focus,.cet-field select:focus,.cet-field textarea:focus{background:#20202b;border-color:var(--gold)}
        .cet-field.bad input,.cet-field.bad textarea{border-color:var(--err);background:#2a1618}
        select option{background:#1b1b22;color:#fff}
        /* steps */
        .cet-steps .num{background:rgba(255,255,255,.08);color:var(--muted);border:1px solid var(--line)}
        .cet-steps .st.done .num{background:#fff;color:#0b0b0c;border-color:transparent}
        .cet-steps .bar{background:rgba(255,255,255,.12)}
        /* grouped surfaces */
        .cet-summary,.cet-acctbar,.cet-authtabs{background:rgba(255,255,255,.04);border-color:var(--line)}
        .cet-summary .row .v{color:#fff}
        .cet-authtabs button{color:var(--muted)} .cet-authtabs button.on{background:#262630;color:#fff}
        .cet-swap{background:#17171d;color:var(--gold);border-color:var(--line)}
        .cet-swap:hover{background:#20202a;color:var(--gold)}
        .cet-addstop{background:rgba(255,255,255,.03);color:#e7e7ee}
        /* vehicle cards */
        .cet-veh{background:rgba(255,255,255,.035);border-color:var(--line)}
        .cet-veh:hover{background:rgba(255,255,255,.06);border-color:var(--gold-deep)}
        .cet-veh.sel{background:rgba(251,186,42,.08);border-color:var(--gold)}
        .cet-veh-name{color:#fff} .cet-veh-price .amt{color:#fff} .cet-veh-tick{border-color:var(--line)}
        /* extras / checks / payment / vat */
        .cet-check,.cet-pay,.cet-vat{background:rgba(255,255,255,.04);border-color:var(--line);color:var(--ink)}
        .cet-check:hover,.cet-pay:hover{background:rgba(255,255,255,.07)}
        .cet-check.on,.cet-pay.on,.cet-vat.on{background:rgba(251,186,42,.08);border-color:var(--gold)}
        .cet-check .px,.cet-check-sm .px,.cet-pay .t b,.cet-vat .t b{color:#fff}
        .cet-stepper .ctrl{background:var(--cream);border-color:var(--line)}
        .cet-stepper .ctrl input{color:#fff}
        .cet-stepper label{color:#b7b7c2}
        /* total band */
        .cet-total{background:linear-gradient(135deg,rgba(251,186,42,.16),rgba(233,164,19,.05));border-color:rgba(251,186,42,.5)}
        .cet-total .lbl{color:#fff} .cet-total .amt{color:#fff}
        /* buttons / misc */
        .cet-back{background:transparent;color:#fff;border-color:var(--line-2,rgba(255,255,255,.22))}
        .cet-back:hover{background:rgba(255,255,255,.06)}
        .cet-agree{color:#b7b7c2}
        .cet-trust{border-color:var(--line)} .cet-trust span{color:#b7b7c2}
        .cet-signedin{background:rgba(31,139,76,.14);border-color:#2f6b45;color:#6fe0a0}
        .cet-modal-card{background:#15151b;color:var(--ink)}
        .cet-modal-card p{color:var(--muted)}
        .cet-bad-note{background:#2a1618;color:#ffb4b4}
        .cet-ref{background:rgba(255,255,255,.05)}
        /* segmented journey toggle (built from the <select> via JS below) */
        .cet-seg{display:grid;gap:6px;background:rgba(255,255,255,.05);border:1px solid var(--line);border-radius:14px;padding:5px;margin-bottom:12px}
        .cet-seg button{border:0;background:transparent;padding:11px 6px;border-radius:10px;font:inherit;font-weight:700;font-size:13.5px;color:var(--muted);cursor:pointer}
        .cet-seg button.on{background:linear-gradient(180deg,var(--gold),var(--gold-deep));color:#0b0b0c;box-shadow:0 6px 16px -8px rgba(251,186,42,.6)}
        /* Grouped pickup/drop-off box with the swap as a circle (matches the design). */
        .cet-grp{position:relative;border:1px solid var(--line);border-radius:14px;background:rgba(255,255,255,.025);padding:12px 13px;margin-bottom:12px}
        .cet-grp .cet-field{margin-bottom:8px}
        .cet-grp .cet-field:last-child{margin-bottom:0}
        .cet-grp .cet-pc{max-width:140px}
        .cet-swap-circle{position:absolute;right:12px;top:-14px;width:30px;height:30px;border-radius:50%;border:1px solid var(--line);background:#17171d;color:var(--gold);font-size:14px;font-weight:800;cursor:pointer;z-index:2}
        .cet-swap-circle:hover{background:#20202a}
        .cet-three{display:grid;grid-template-columns:1fr 1fr 1fr;gap:9px}
        @media (max-width:420px){ .cet-three{grid-template-columns:1fr 1fr 1fr} }
        .cet-grp .cet-field.icon .geo{top:25px}
    </style>
</head>
<body>
    @php
        // Clean SVG silhouettes so cards look good before real photos are added.
        $saloon = '<svg viewBox="0 0 120 60" xmlns="http://www.w3.org/2000/svg"><path fill="#0b0b0c" d="M8 44c-3 0-5-2-5-5v-4c0-2 1-3 3-4l10-3 12-11c3-3 7-4 11-4h28c5 0 9 2 13 5l10 9 14 3c4 1 6 3 6 7v3c0 3-2 5-5 5h-6a10 10 0 01-20 0H34a10 10 0 01-20 0H8zm16-6a6 6 0 100 12 6 6 0 000-12zm64 0a6 6 0 100 12 6 6 0 000-12zM40 20l-9 9h26V20H40zm22 0v9h24l-8-7c-2-1-4-2-7-2H62z"/></svg>';
        $van = '<svg viewBox="0 0 120 60" xmlns="http://www.w3.org/2000/svg"><path fill="#0b0b0c" d="M6 46c-2 0-4-2-4-4V22c0-4 3-7 7-7h58c4 0 8 2 11 5l16 15 10 3c4 1 7 4 7 8v0c0 2-2 4-4 4h-7a10 10 0 01-20 0H33a10 10 0 01-20 0H6zm17-7a6 6 0 100 13 6 6 0 000-13zm64 0a6 6 0 100 13 6 6 0 000-13zM14 22v11h20V22H14zm28 0v11h20V22H42zm28 1v10h20l-12-8c-2-1-5-2-8-2z"/></svg>';
    @endphp
    <div class="cet-shell">
        <div class="cet-tagline-top">
            <div class="k">Central Executive Transfers</div>
            <div class="t">Book your executive journey</div>
            <div class="s">Sheffield's premium chauffeur service</div>
        </div>

        <div class="cet-widget" id="cet-widget">
            <div class="cet-hero">
                <div class="cet-lang" translate="no">
                    <span class="ic">🌐</span>
                    <select id="cet-lang-select" aria-label="Choose language">
                        <option value="en">English</option>
                        <option value="pl">Polski</option>
                        <option value="ro">Română</option>
                        <option value="ur">اردو</option>
                        <option value="ar">العربية</option>
                        <option value="fr">Français</option>
                        <option value="es">Español</option>
                        <option value="de">Deutsch</option>
                        <option value="pt">Português</option>
                        <option value="it">Italiano</option>
                        <option value="zh-CN">中文</option>
                        <option value="hi">हिन्दी</option>
                    </select>
                </div>
                <div class="cet-brand">
                    <div class="cet-mark">C</div>
                    <div><div class="name">CENTRAL <span>EXECUTIVE</span></div><div class="sub">TRANSFERS · SHEFFIELD</div></div>
                </div>
                @if($done)
                    <h1>Thank you</h1><p>Your request is with our office.</p>
                @else
                    <h1>Book Now</h1><p>Fixed prices, professional chauffeurs, confirmed by our office.</p>
                @endif
            </div>

        @if($done)
        @if(!empty($payUrl) && !empty($payWanted) && empty($quoteRequest))
            {{-- Card booking: a small ETO-style hand-off box — "taking you to payment",
                 with a plain link to tap if the browser blocks the automatic jump. --}}
            <div class="cet-body">
                <div class="cet-redirect">
                    <div class="cet-spin" id="cet-pay-spin" aria-hidden="true"></div>
                    <p class="cet-redirect-t" id="cet-pay-status">Taking you to secure payment…</p>
                    <a id="cet-pay-btn" href="{{ $payUrl }}" target="_top" rel="noopener" class="cet-redirect-btn">Click here to continue to payment →</a>
                    @if(isset($ref))<p class="cet-redirect-ref">Ref {{ $ref }}{{ $payAmount ? ' · £'.number_format($payAmount, 2) : '' }}</p>@endif
                    @if(($creditUsed ?? 0) > 0)<p class="cet-redirect-ref">£{{ number_format($creditUsed, 2) }} account credit taken off</p>@endif
                </div>
            </div>
        @else
            <div class="cet-body">
                <div class="cet-done">
                    <div class="tick">✓</div>
                    @if(!empty($shortNotice))
                        <h2>Booking request received</h2>
                        <p style="color:var(--muted);margin:0 0 6px">Thank you. As your journey is coming up soon, our office will contact you shortly to confirm your driver, then we’ll send your payment link. No payment has been taken yet.</p>
                    @elseif(!empty($quoteRequest))
                        <h2>Quote request received</h2>
                        <p style="color:var(--muted);margin:0 0 6px">Thank you — we’ll email you a price for your chosen vehicle shortly.</p>
                    @elseif(!empty($payUrl) && !empty($payWanted))
                        <h2>Almost done</h2>
                        <p style="color:var(--muted);margin:0 0 6px">Complete payment to confirm your booking.</p>
                    @else
                        <h2>Booking request received</h2>
                        <p style="color:var(--muted);margin:0 0 6px">Our office will confirm your journey and price shortly.</p>
                    @endif
                    @if(isset($ref))<div class="cet-ref">Ref {{ $ref }}</div>@endif
                    @if(($creditUsed ?? 0) > 0)
                        <p style="margin:10px 0 0;color:#5fd38d;font-weight:600">£{{ number_format($creditUsed, 2) }} credit from your account has been taken off this booking.</p>
                    @endif
                    @if(!empty($shortNotice))
                        <p class="cet-foot" style="margin-top:12px">Need us sooner? Call or WhatsApp +44 7405 172435.</p>
                    @elseif(!empty($quoteRequest))
                        <p class="cet-foot" style="margin-top:12px">No payment has been taken — this vehicle is quoted on request.</p>
                    @elseif(!empty($payUrl))
                        <a href="{{ $payUrl }}" target="_top" rel="noopener" class="cet-btn" style="display:block;margin-top:14px;text-decoration:none;text-align:center">
                            Pay now{{ $payAmount ? ' · £'.number_format($payAmount, 2) : '' }}</a>
                        <p class="cet-foot" style="margin-top:8px">Secure card payment. Prefer to pay later? No problem — we'll be in touch.</p>
                    @else
                        <p class="cet-foot" style="margin-top:12px">No payment has been taken — our office will confirm your journey and price.</p>
                    @endif
                </div>
            </div>
        @endif
            {{-- Tell the PARENT site a booking was placed, so its Google Ads / GA4
                 conversion tag can fire on its own domain (where the ad's gclid
                 cookie lives). The embed snippet listens for this message. --}}
            <script>
            (function () {
                try {
                    var msg = { cetBooking: {
                        event: @json($conversionEvent ?? 'booking_request'),
                        ref: @json($ref ?? null),
                        value: {{ (float) ($conversionValue ?? $payAmount ?? 0) }},
                        currency: 'GBP',
                        quoteRequest: {{ !empty($quoteRequest) ? 'true' : 'false' }},
                        canPay: {{ !empty($payUrl) ? 'true' : 'false' }}
                    } };
                    if (window.parent && window.parent !== window) { window.parent.postMessage(msg, '*'); }
                } catch (e) {}
                @if(!empty($payUrl) && !empty($payWanted))
                // Card booking — take them straight to the Square payment page in the
                // TOP window (the checkout can't live inside the iframe). We wait a beat
                // so the conversion ping above lands first; the on-page button is the
                // fallback if the browser blocks the auto-navigation.
                // NEVER fall back to opening payment INSIDE the iframe: Stripe/Square
                // refuse to load in a frame, so the box went blank and the customer was
                // left on the website ("it skips back to the homepage", Oct 2026). If the
                // browser blocks the jump, we just ask for a tap on the button instead.
                try {
                    var _pay = @json($payUrl);
                    var _framed = window.top !== window.self;
                    setTimeout(function () {
                        if (!_framed) { window.location.href = _pay; return; }
                        var jumped = false;
                        try { window.top.location.href = _pay; jumped = true; } catch (e) {}
                        // A blocked jump doesn't always throw — if we're still here
                        // shortly after, it didn't happen.
                        setTimeout(function () {
                            var st = document.getElementById('cet-pay-status');
                            if (st) st.textContent = 'Your booking is saved.';
                            var sp = document.getElementById('cet-pay-spin');
                            if (sp) sp.hidden = true;
                        }, jumped ? 2500 : 0);
                    }, 700);
                } catch (e) {}
                @endif
            })();
            </script>
        @else
            <div class="cet-steps" id="cet-steps">
                <div class="st active" data-for="1"><span class="num">1</span><span class="lbl">Journey</span></div>
                <div class="bar"></div>
                <div class="st" data-for="4" data-ret hidden><span class="num">2</span><span class="lbl">Return</span></div>
                <div class="bar" data-ret hidden></div>
                <div class="st" data-for="2"><span class="num">2</span><span class="lbl">Vehicle</span></div>
                <div class="bar"></div>
                <div class="st" data-for="3"><span class="num">3</span><span class="lbl">Details</span></div>
            </div>

            <div class="cet-body">
                <form id="cet-book" action="{{ route('widget.book.store') }}" method="POST" autocomplete="off">
                    <input type="hidden" name="submission_token" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                    @csrf
                    {{-- Anti-spam trap. NOT called "company": browsers autofilled that with the customer's company and real bookings were thrown away (JELD-WEN, 4 Dec 2026). --}}<div class="cet-hp" aria-hidden="true"><label>Leave this blank<input type="text" name="cet_hp_note" tabindex="-1" autocomplete="new-password" value=""></label></div>
                    {{-- Google Ads / analytics attribution carried from the landing URL. --}}
                    @foreach(($marketing ?? []) as $mName => $mVal)
                        <input type="hidden" name="{{ $mName }}" value="{{ $mVal }}">
                    @endforeach
                    {{-- Most ad visitors land on another page first, so the gclid isn't in
                         this URL. Google's Conversion Linker keeps it in the _gcl_aw cookie
                         on .centralexecutivetransfers.co.uk, which this same-site iframe can
                         read — so the booking still records which ad won it. --}}
                    <script>
                    (function () {
                        var f = document.getElementById('cet-book');
                        if (!f) return;
                        function cookie(n) {
                            var m = document.cookie.match(new RegExp('(?:^|; )' + n + '=([^;]*)'));
                            return m ? decodeURIComponent(m[1]) : '';
                        }
                        function add(n, v) {
                            if (!v || f.querySelector('input[name="' + n + '"]')) return;
                            var i = document.createElement('input');
                            i.type = 'hidden'; i.name = n; i.value = v.slice(0, 300);
                            f.appendChild(i);
                        }
                        // Cookie format: GCL.<timestamp>.<click id>
                        var aw = cookie('_gcl_aw'); if (aw) add('gclid', aw.split('.').slice(2).join('.'));
                        var gb = cookie('_gcl_gb'); if (gb) add('gbraid', gb.split('.').slice(2).join('.'));
                    })();
                    </script>

                    {{-- STEP 1 — Journey --}}
                    <div class="cet-step" data-step="1">
                        <div class="cet-step-title">📍 Where and when?</div>
                        @if($errors->any())
                            <div class="cet-banner show" id="b-server-errors" role="alert" style="background:#fdecea;color:#8a1c14;border:1px solid #f5c2bd">
                                <strong>We couldn’t complete your booking yet. Please check:</strong>
                                <ul style="margin:6px 0 0 18px;padding:0">@foreach($errors->all() as $msg)<li>{{ $msg }}</li>@endforeach</ul>
                                <div style="margin-top:6px">Your details are kept below. Still stuck? Email <a href="mailto:admin@centralexecutivetransfers.co.uk">admin@centralexecutivetransfers.co.uk</a> or WhatsApp <a href="https://wa.me/447405172435" target="_blank" rel="noopener">+44 7405 172435</a> and we’ll book it for you.</div>
                            </div>
                        @endif
                        <div class="cet-banner" id="b-notice"></div>
                        @php $showHourly = (bool) \App\Models\Setting::get('widget_show_hourly', false); @endphp
                        <div class="cet-field"><label for="b-journey">Journey type</label>
                            {{-- Segmented toggle drives the hidden <select> below (all the
                                 pricing/airport JS reads #b-journey), so nothing else changes.
                                 Hourly only appears when the office enables it in Settings. --}}
                            <div class="cet-seg" id="b-journey-seg" style="grid-template-columns:repeat({{ $showHourly ? 3 : 2 }},1fr)">
                                <button type="button" class="on" data-journey="one_way">One way</button>
                                <button type="button" data-journey="return">Return</button>
                                @if($showHourly)<button type="button" data-journey="hourly">Hourly</button>@endif
                            </div>
                            <select id="b-journey" name="journey_type" style="display:none" aria-hidden="true" tabindex="-1">
                                <option value="one_way">One way</option>
                                <option value="return">Return</option>
                                @if($showHourly)<option value="hourly">Hourly hire (as directed)</option>@endif
                            </select>
                            @if(old('journey_type') && old('journey_type') !== 'one_way')
                                <script>document.addEventListener('DOMContentLoaded', function () { var b = document.querySelector('#b-journey-seg [data-journey="' + @js(old('journey_type')) + '"]'); if (b) b.click(); });</script>
                            @endif
                            @if($errors->any())
                                @php $cetOldInput = collect(session()->getOldInput())->except(['_token', 'password', 'submission_token', 'company'])->all(); @endphp
                                {{-- After a refusal, put back EVERYTHING the customer chose (passengers,
                                     luggage, VAT answer, vehicle, stops, seats, payment, terms...), not
                                     just the text boxes (24 Nov 2026). Never the password. --}}
                                <script>
                                document.addEventListener('DOMContentLoaded', function () {
                                    var old = {!! json_encode($cetOldInput, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) !!};
                                    var form = document.getElementById('cet-book'); if (!form || !old) return;
                                    function fire(el) { el.dispatchEvent(new Event('change', { bubbles: true })); el.dispatchEvent(new Event('input', { bubbles: true })); }
                                    // Choices first (they switch other boxes on), then text.
                                    Object.keys(old).forEach(function (name) {
                                        var v = old[name]; if (Array.isArray(v)) return;
                                        form.querySelectorAll('[name="' + name + '"]').forEach(function (el) {
                                            if (el.type === 'radio') { if (String(el.value) === String(v)) { el.checked = true; fire(el); var l = el.closest('label'); if (l) l.click(); } }
                                            else if (el.type === 'checkbox') { var on = v === '1' || v === 1 || v === true || v === 'on'; if (el.checked !== on) { el.checked = on; fire(el); } }
                                            else if (el.tagName === 'SELECT') { if (v !== null && v !== '') { el.value = String(v); fire(el); } }
                                        });
                                    });
                                    Object.keys(old).forEach(function (name) {
                                        var v = old[name]; if (Array.isArray(v) || v === null) return;
                                        form.querySelectorAll('input[name="' + name + '"]:not([type=radio]):not([type=checkbox]):not([type=hidden]), textarea[name="' + name + '"]').forEach(function (el) {
                                            if (String(el.value) !== String(v)) { el.value = v; fire(el); }
                                        });
                                    });
                                    // Via stops.
                                    var stops = Array.isArray(old.stops) ? old.stops.filter(function (x) { return String(x || '').trim() !== ''; }) : [];
                                    var add = document.getElementById('b-add-stop');
                                    stops.forEach(function (addr, i) {
                                        var ins = form.querySelectorAll('#b-stops input[name="stops[]"]');
                                        if (!ins[i] && add) { add.click(); ins = form.querySelectorAll('#b-stops input[name="stops[]"]'); }
                                        if (ins[i]) { ins[i].value = addr; fire(ins[i]); }
                                    });
                                });
                                </script>
                            @endif
                        </div>
                        {{-- Grouped pickup / drop-off with a swap circle (full-width
                             addresses, compact postcode beneath each). --}}
                        <div class="cet-grp">
                            <button type="button" id="b-swap" class="cet-swap-circle" title="Swap pickup and drop-off">⇅</button>
                            <div class="cet-field icon"><label for="b-pickup">Pickup address</label>
                                <input id="b-pickup" name="pickup_address" value="{{ old('pickup_address') }}" required placeholder="Start typing — or type your full address" data-places data-postcode-target="#b-pickup-pc" autocomplete="off">
                                <button type="button" class="geo" data-geo="#b-pickup" data-geo-pc="#b-pickup-pc" aria-label="Clear address" title="Clear address">✕</button>
                            </div>
                            <div class="cet-field cet-pc">
                                <input id="b-pickup-pc" name="pickup_postcode" value="{{ old('pickup_postcode') }}" placeholder="Postcode" style="text-transform:uppercase" autocomplete="postal-code" inputmode="text">
                            </div>
                            <div id="b-dropoff-row">
                                <div class="cet-field icon" id="b-dropoff-field"><label for="b-dropoff">Drop-off address</label>
                                    <input id="b-dropoff" name="destination_address" value="{{ old('destination_address') }}" required placeholder="Start typing — or type your full address" data-places data-postcode-target="#b-dropoff-pc" autocomplete="off">
                                    <button type="button" class="geo" data-geo="#b-dropoff" data-geo-pc="#b-dropoff-pc" aria-label="Clear address" title="Clear address">✕</button>
                                </div>
                                <div class="cet-field cet-pc" id="b-dropoff-pc-field">
                                    <input id="b-dropoff-pc" name="destination_postcode" value="{{ old('destination_postcode') }}" placeholder="Postcode" style="text-transform:uppercase" autocomplete="postal-code" inputmode="text"></div>
                            </div>
                        </div>
                        <div class="cet-field" id="b-stops-field" data-stop-rate="{{ (float) ($sc['stopover'] ?? 0) }}">
                            <div id="b-stops"></div>
                            <button type="button" id="b-add-stop" class="cet-addstop">＋ Add a stop <span class="opt">(optional)</span></button>
                        </div>
                        <div class="cet-two" id="b-when-row" style="grid-template-columns:1fr">
                            <div class="cet-field"><label for="b-when" id="b-when-label">Pickup date &amp; time</label>
                                <p class="cet-foot" id="b-when-hint" style="text-align:left;margin:-2px 0 6px" hidden>Your driver will be there when you land. We track the flight, so delays are covered.</p>
                                <input id="b-when" name="pickup_at" value="{{ old('pickup_at') }}" type="datetime-local" required></div>
                        </div>
                        {{-- The outbound collects at an AIRPORT → its flight is asked HERE (27 Nov 2026). --}}
                        <div id="b-out-flight" hidden>
                            <div class="cet-mini-title">🛬 Your flight</div>
                            <p class="cet-foot" style="text-align:left;margin:-4px 0 8px">We track it and meet you when it lands.</p>
                            <div class="cet-two">
                                <div class="cet-field" id="b-flight-field"><label for="b-flight">Flight number</label>
                                    <input id="b-flight" name="flight_number" value="{{ old('flight_number') }}" placeholder="e.g. BA1368" autocomplete="off" style="text-transform:uppercase"></div>
                                <div class="cet-field" id="b-flight-landing-field"><label for="b-flight-landing">Landing time</label>
                                    <input id="b-flight-landing" name="flight_landing_at" value="{{ old('flight_landing_at') }}" type="datetime-local"></div>
                            </div>
                        </div>
                        <div class="cet-field" id="b-hours-field" style="display:none">
                            <label for="b-hours">Hours booked</label>
                            <input id="b-hours" name="hours" type="number" min="1" max="24" value="3">
                            <span class="opt" style="font-size:12px">Car &amp; driver by the hour — no fixed destination. We'll confirm the price.</span>
                        </div>
                        <div class="cet-three">
                            <div class="cet-field"><label for="b-pax">Passengers</label>
                                <select id="b-pax" name="passengers" required>
                                    <option value="" selected disabled>—</option>
                                    @for($i = 1; $i <= 8; $i++)<option value="{{ $i }}">{{ $i }}</option>@endfor
                                </select></div>
                            <div class="cet-field"><label for="b-suit">Suitcases</label>
                                <select id="b-suit" name="suitcases" required>
                                    <option value="" selected disabled>—</option>
                                    @for($i = 0; $i <= 8; $i++)<option value="{{ $i }}">{{ $i }}</option>@endfor
                                </select></div>
                            <div class="cet-field"><label for="b-hand">Cabin bags</label>
                                <select id="b-hand" name="hand_luggage" required>
                                    <option value="" selected disabled>—</option>
                                    @for($i = 0; $i <= 8; $i++)<option value="{{ $i }}">{{ $i }}</option>@endfor
                                </select></div>
                        </div>

                        {{-- Business / VAT invoice — a required Yes/No choice. "Yes" adds
                             {{ $vatPercent ?? 20 }}% VAT and provides a VAT invoice to reclaim;
                             "No" is the standard price. Must be chosen before continuing. --}}
                        <div class="cet-field" id="b-vat-field">
                            <label>Do you need a business (VAT) invoice?</label>
                            <label class="cet-pay" id="b-vat-no-wrap">
                                <input type="radio" name="vat_invoice" id="b-vat-no" value="0">
                                <span class="t"><b>No</b><span class="opt"> — standard price, no VAT reclaim needed</span></span>
                            </label>
                            <label class="cet-pay" id="b-vat-yes-wrap">
                                <input type="radio" name="vat_invoice" id="b-vat-yes" value="1">
                                <span class="t"><b>Yes</b><span class="opt"> — I’ll reclaim VAT ({{ $vatPercent ?? 20 }}% VAT added, VAT invoice provided)</span></span>
                            </label>
                        </div>

                        <div class="cet-err" data-err="1"></div>
                        <div class="cet-actions">
                            <button type="button" class="cet-btn" data-next="2">Continue →</button>
                        </div>
                    </div>

                    {{-- RETURN STEP (returns only) — its own page: date/time + where from/to (27 Nov 2026). --}}
                    <div class="cet-step" data-step="4" hidden>
                        <div class="cet-step-title">↩️ Your return journey</div>
                        <div class="cet-field" id="b-return-field">
                            <label for="b-return" id="b-return-label">Return date &amp; time</label>
                            <p class="cet-foot" id="b-return-hint" style="text-align:left;margin:-2px 0 6px" hidden>Your driver will be there when you land. We track the flight, so delays are covered.</p>
                            <input id="b-return" name="return_pickup_at" value="{{ old('return_pickup_at') }}" type="datetime-local">
                        </div>
                        <div class="cet-field" id="b-return-pickup-field"><label for="b-return-pickup">Return pickup address</label>
                            <input id="b-return-pickup" name="return_pickup_address" value="{{ old('return_pickup_address') }}" placeholder="Where we collect you for the return" data-places autocomplete="off"></div>
                        <div class="cet-field" id="b-return-dropoff-field"><label for="b-return-dropoff">Return drop-off address</label>
                            <input id="b-return-dropoff" name="return_destination_address" value="{{ old('return_destination_address') }}" placeholder="Where the return ends" data-places autocomplete="off"></div>
                        {{-- The return's OWN stops (27 Nov 2026): pre-filled with the outbound's stops
                             reversed; remove or change them. Each leg is charged for its own stops. --}}
                        <input type="hidden" name="return_stops_set" value="1">
                        <div class="cet-field" id="b-ret-stops-field" style="margin-bottom:6px">
                            <div id="b-ret-stops"></div>
                            <button type="button" id="b-ret-add-stop" class="cet-addstop">＋ Add a stop <span class="opt">(optional)</span></button>
                        </div>
                        {{-- The return collects at an AIRPORT → its flight is asked HERE. --}}
                        <div id="b-ret-flight" hidden>
                            <div class="cet-mini-title">🛬 Your return flight</div>
                            <p class="cet-foot" style="text-align:left;margin:-4px 0 8px">We track it and meet you when it lands.</p>
                            <div class="cet-two">
                                <div class="cet-field" id="b-ret-flight-field"><label for="b-ret-flight-no">Flight number</label>
                                    <input id="b-ret-flight-no" name="return_flight_number" value="{{ old('return_flight_number') }}" placeholder="e.g. BA1369" autocomplete="off" style="text-transform:uppercase"></div>
                                <div class="cet-field" id="b-ret-flight-landing-field"><label for="b-ret-flight-landing">Landing time</label>
                                    <input id="b-ret-flight-landing" name="return_flight_landing_at" value="{{ old('return_flight_landing_at') }}" type="datetime-local"></div>
                            </div>
                        </div>
                        <div class="cet-three">
                            <div class="cet-field" id="b-ret-pax-field"><label for="b-ret-pax">Passengers</label>
                                <select id="b-ret-pax" name="return_passengers">
                                    <option value="" selected disabled>—</option>
                                    @for($i = 1; $i <= 8; $i++)<option value="{{ $i }}" @selected(old('return_passengers') == $i)>{{ $i }}</option>@endfor
                                </select></div>
                            <div class="cet-field" id="b-ret-suit-field"><label for="b-ret-suit">Suitcases</label>
                                <select id="b-ret-suit" name="return_suitcases">
                                    <option value="" selected disabled>—</option>
                                    @for($i = 0; $i <= 8; $i++)<option value="{{ $i }}" @selected(old('return_suitcases') !== null && old('return_suitcases') == $i)>{{ $i }}</option>@endfor
                                </select></div>
                            <div class="cet-field" id="b-ret-hand-field"><label for="b-ret-hand">Cabin bags</label>
                                <select id="b-ret-hand" name="return_hand_luggage">
                                    <option value="" selected disabled>—</option>
                                    @for($i = 0; $i <= 8; $i++)<option value="{{ $i }}" @selected(old('return_hand_luggage') !== null && old('return_hand_luggage') == $i)>{{ $i }}</option>@endfor
                                </select></div>
                        </div>
                        <p class="cet-foot" style="margin-top:0">We’ve filled this in from your outbound journey (addresses reversed). Change anything that’s different on the way back.</p>
                        <div class="cet-err" data-err="4"></div>
                        <div class="cet-actions">
                            <button type="button" class="cet-back" data-back="1">← Back</button>
                            <button type="button" class="cet-btn" data-next="2">Continue →</button>
                        </div>
                    </div>

                    {{-- STEP 2 — Vehicle --}}
                    <div class="cet-step" data-step="2" hidden>
                        <div class="cet-step-title">🚘 Choose your vehicle</div>
                        <div class="cet-vehs">
                            @foreach($vehicleTypes as $vt)
                                {{-- The standard 8-Seater and the XL are a swap-pair: only the
                                     one that fits the party/luggage is shown (see minibusToggle). --}}
                                <label class="cet-veh {{ $loop->first ? 'sel' : '' }}"
                                       data-id="{{ $vt->id }}" data-slug="{{ $vt->slug }}"
                                       data-cap-pax="{{ $vt->passenger_capacity }}" data-cap-lug="{{ $vt->luggage_capacity }}"
                                       data-cap-hand="{{ $vt->handLuggageCapacity() }}" data-cap-space="{{ $vt->luggageSpace() }}"
                                       @if($vt->slug === 'minibus-8-xl') hidden @endif>
                                    <input type="radio" name="vehicle_type_id" value="{{ $vt->id }}" {{ $loop->first ? 'checked' : '' }}>
                                    <div class="cet-veh-img">
                                        @if($vt->photoUrl())
                                            <img src="{{ $vt->photoUrl() }}" alt="{{ $vt->name }}" loading="lazy">
                                        @else
                                            {!! $vt->isLargeVehicle() ? $van : $saloon !!}
                                        @endif
                                    </div>
                                    <div class="cet-veh-meta">
                                        <div class="cet-veh-name">{{ $vt->name }}</div>
                                        @if($vt->tagline())<div class="cet-veh-tag">{{ $vt->tagline() }}</div>@endif
                                        <div class="cet-veh-cap">
                                            <span>👤 {{ $vt->passenger_capacity }} passengers</span>
                                            <span>🧳 {{ $vt->luggage_capacity }} suitcases</span>
                                            <span>👜 {{ $vt->handLuggageCapacity() }} hand luggage</span>
                                        </div>
                                        <div class="cet-veh-price"><span class="amt" data-price>—</span></div>
                                        <div class="cet-veh-warn">Too small for your group</div>
                                    </div>
                                    <div class="cet-veh-tick">✓</div>
                                </label>
                            @endforeach
                        </div>
                        <p class="cet-foot" style="margin-top:10px">Prices confirmed by our office before your journey.</p>
                        <div class="cet-actions">
                            <button type="button" class="cet-back" data-back="1">← Back</button>
                            <button type="button" class="cet-btn" data-next="3">Continue →</button>
                        </div>
                    </div>

                    {{-- STEP 3 — Details --}}
                    <div class="cet-step" data-step="3" hidden>
                        <div class="cet-step-title">👤 Your details</div>
                        {{-- Full journey summary (like ETO's confirmation) so the customer
                             sees everything — incl. luggage — before they book. --}}
                        <div class="cet-summary" id="cet-summary"></div>

                        @php $sc = $surcharges ?? []; $pw = $passwordLogin ?? false; @endphp
                        <input type="hidden" name="create_account" id="b-create" value="">

                        {{-- Book as guest / Sign in / Register (ETO-style tabs). --}}
                        @if($pw)
                        <div class="cet-authtabs" id="b-authtabs" role="tablist">
                            <button type="button" class="on" data-auth="guest">Book as guest</button>
                            <button type="button" data-auth="login">Sign in</button>
                            <button type="button" data-auth="register">Register</button>
                        </div>
                        <div id="b-signedin" class="cet-signedin" hidden>✓ Signed in as <strong id="b-me-name"></strong><span id="b-me-acct"></span></div>
                        @endif

                        {{-- SIGN IN panel --}}
                        <div id="b-login-panel" hidden>
                            <div class="cet-two">
                                <div class="cet-field"><label for="b-login-email">Email</label>
                                    <input id="b-login-email" type="email" autocomplete="email"></div>
                                <div class="cet-field"><label for="b-login-pass">Password</label>
                                    <input id="b-login-pass" type="password" autocomplete="current-password"></div>
                            </div>
                            <div style="display:flex;align-items:center;gap:16px;flex-wrap:wrap">
                                <button type="button" id="b-login-btn" class="cet-btn cet-btn-sm">Sign in</button>
                                <a class="cet-linkbtn" href="{{ route('widget.account.forgot') }}" target="_top">Forgot password?</a>
                            </div>
                            <div id="b-login-err" class="cet-bad-note" hidden style="margin-top:8px"></div>
                        </div>

                        {{-- GUEST / REGISTER — the actual booking contact details. --}}
                        <div id="b-guest-panel">
                            {{-- First name + surname, both required (directors, 24 Nov 2026). The
                                 server joins them; b-name mirrors the full name for the summary. --}}
                            <div class="cet-two cet-names">
                                <div class="cet-field"><label for="b-first">First name</label>
                                    <input id="b-first" name="customer_first_name" value="{{ old('customer_first_name') }}" autocomplete="given-name" data-name-required="Please enter your first name." required></div>
                                <div class="cet-field"><label for="b-last">Surname</label>
                                    <input id="b-last" name="customer_surname" value="{{ old('customer_surname') }}" autocomplete="family-name" data-name-required="Please enter your surname." required></div>
                            </div>
                            <input type="hidden" id="b-name" name="customer_name">
                            <div class="cet-two">
                                <div class="cet-field"><label for="b-phone">Mobile number</label>
                                    <input id="b-phone" name="customer_phone" value="{{ old('customer_phone') }}" type="tel" inputmode="tel" data-phone-check="block" placeholder="07…"></div>
                                <div class="cet-field"><label for="b-email">Email <span style="opacity:.7;font-weight:400">(for your confirmation)</span></label>
                                    <input id="b-email" name="customer_email" value="{{ old('customer_email') }}" type="email" autocomplete="email" required></div>
                            </div>
                            <div class="cet-field" id="b-reg-pass-field" hidden>
                                <label for="b-reg-pass">Choose a password</label>
                                <input id="b-reg-pass" name="password" type="password" minlength="8" placeholder="At least 8 characters" autocomplete="new-password" disabled>
                                <p class="opt" style="font-size:12px;margin:5px 0 0;color:var(--muted)">Save your details, track &amp; manage bookings and rebook in seconds.</p>
                            </div>

                            <label class="cet-check cet-check-sm" id="b-else-wrap" style="margin-top:10px">
                                <input type="checkbox" id="b-else" name="booking_for_other" value="1">
                                <span>I’m booking for someone else</span>
                            </label>
                            <div id="b-lead-block" hidden>
                                <div class="cet-two">
                                    <div class="cet-field"><label for="b-lead-first">Passenger’s first name</label>
                                        <input id="b-lead-first" name="lead_passenger_first_name" value="{{ old('lead_passenger_first_name') }}" autocomplete="off" data-name-required="Please enter the passenger’s first name."></div>
                                    <div class="cet-field"><label for="b-lead-last">Passenger’s surname</label>
                                        <input id="b-lead-last" name="lead_passenger_surname" value="{{ old('lead_passenger_surname') }}" autocomplete="off" data-name-required="Please enter the passenger’s surname."></div>
                                </div>
                                <input type="hidden" id="b-lead-name" name="lead_passenger_name">
                                <div class="cet-two">
                                    <div class="cet-field"><label for="b-lead-phone">Passenger’s mobile</label>
                                        <input id="b-lead-phone" name="lead_passenger_phone" value="{{ old('lead_passenger_phone') }}" type="tel" inputmode="tel" data-phone-check="block" placeholder="07…" autocomplete="off"></div>
                                </div>
                                <p class="opt" style="font-size:12px;margin:2px 0 0;color:var(--muted)">This is the <strong>lead passenger</strong> — who the <strong>driver contacts</strong> on the day.</p>
                            </div>
                        </div>

                        {{-- Business details — shown only when a VAT invoice was
                             chosen on step 1, so the invoice can be made out to the business. --}}
                        <div id="b-vat-details" hidden>
                            <div class="cet-mini-title">🧾 Business details <span class="opt">— for your VAT invoice</span></div>
                            <div class="cet-field"><label for="b-biz-name">Business name</label>
                                <input id="b-biz-name" name="business_name" autocomplete="organization" disabled></div>
                            <div class="cet-field"><label for="b-biz-address">Business address</label>
                                <textarea id="b-biz-address" name="business_address" rows="2" autocomplete="off" disabled placeholder="Registered / billing address"></textarea></div>
                            <div class="cet-field"><label for="b-biz-vat">VAT number <span class="opt">(optional)</span></label>
                                <input id="b-biz-vat" name="business_vat_number" autocomplete="off" disabled placeholder="e.g. GB123456789" style="text-transform:uppercase"></div>
                            <div class="cet-field"><label for="b-biz-po">PO number / cost code <span class="opt">(optional)</span></label>
                                <input id="b-biz-po" name="po_number" autocomplete="off" disabled placeholder="If your company needs one on the invoice"></div>
                        </div>

                        {{-- Exact pickup / drop-off point (directors, 10 Dec 2026): a postcode or a road
                             without a number (farms, new builds) doesn't tell the driver which door.
                             Shown only when the chosen address has no house number; added to the front
                             of the address so the driver sheet, calendar and email all carry it.
                             Never affects the price (that stays on the postcode). --}}
                        <div id="b-exact-section" hidden>
                            <div class="cet-mini-title">📍 Exact address <span class="opt">(optional)</span></div>
                            <div class="cet-field" id="b-pickup-detail-field" hidden>
                                <label for="b-pickup-detail">Pickup: <span id="b-pickup-detail-for" style="font-weight:500"></span></label>
                                <textarea id="b-pickup-detail" name="pickup_detail" maxlength="200" rows="1" autocomplete="off" placeholder="House name or number" data-autogrow style="resize:none;overflow:hidden;min-height:46px;line-height:1.4"></textarea>
                                <div class="cet-hint" style="font-size:12px;color:var(--muted);margin-top:4px">Add any directions too, e.g. “Rose Cottage, second gate on the left”, or paste your <strong>what3words</strong> (///three.word.address).</div>
                            </div>
                            <div class="cet-field" id="b-dropoff-detail-field" hidden>
                                <label for="b-dropoff-detail">Drop-off: <span id="b-dropoff-detail-for" style="font-weight:500"></span></label>
                                <textarea id="b-dropoff-detail" name="destination_detail" maxlength="200" rows="1" autocomplete="off" placeholder="House name or number" data-autogrow style="resize:none;overflow:hidden;min-height:46px;line-height:1.4"></textarea>
                            </div>
                        </div>
                        <script>
                        (function () {
                            function vague(a) {
                                a = String(a || '').trim();
                                if (!a) return false;
                                if (/airport|terminal|railway station|\(LHR\)|\(MAN\)/i.test(a)) return false; // the driver meets them inside
                                return !/^\s*(flat|apt|apartment|unit|suite)?\s*\d/i.test(a);           // no house number up front
                            }
                            function sync() {
                                var sec = document.getElementById('b-exact-section'); if (!sec) return;
                                var any = false;
                                [['b-pickup', 'b-pickup-detail'], ['b-dropoff', 'b-dropoff-detail']].forEach(function (p) {
                                    var src = document.getElementById(p[0]), fld = document.getElementById(p[1] + '-field'), lab = document.getElementById(p[1] + '-for');
                                    if (!src || !fld) return;
                                    var show = vague(src.value);
                                    fld.hidden = !show; if (lab) lab.textContent = src.value;
                                    if (!show) { var i = document.getElementById(p[1]); if (i) i.value = ''; }
                                    any = any || show;
                                });
                                sec.hidden = !any;
                            }
                            // Grows to fit as they type (directors: "one of those expandable boxes").
                            document.querySelectorAll('textarea[data-autogrow]').forEach(function (t) {
                                var fit = function () { if (!t.offsetParent) return; t.style.height = 'auto'; t.style.height = Math.max(46, t.scrollHeight + 2) + 'px'; };
                                t.addEventListener('input', fit); setTimeout(fit, 0);
                            });
                            document.addEventListener('change', sync, true);
                            document.addEventListener('click', function () { setTimeout(sync, 0); });
                            setInterval(sync, 1200);
                            sync();
                        })();
                        </script>

                        {{-- Flight details — a PROMINENT section of its own (not an "extra"),
                             because it's important: for an airport journey we track the
                             flight and set the pickup to the landing time. Shown only when
                             the journey touches an airport (toggled in applyAirportMeetGreet). --}}
                        <div id="b-flight-section" hidden>
                            <div class="cet-mini-title">🛫 Departure flight <span class="opt">— optional</span></div>
                            <div class="cet-field" id="b-flight-other-field" hidden>
                                <label for="b-flight-other"><span id="b-flight-other-label">🛫 Departure flight number</span> <span class="opt" id="b-flight-other-opt">— optional (the flight you fly out on)</span></label>
                                <input id="b-flight-other" name="other_flight_number" placeholder="e.g. EZY707" autocomplete="off" style="text-transform:uppercase">
                            </div>
                        </div>

                        {{-- Extras — just the real add-ons (child seats, wedding ribbons). Meet
                             & greet is applied automatically for airport arrivals, not here. --}}
                        {{-- Folded behind one line (directors, 10 Dec 2026: keep the last page short). --}}
                        <button type="button" id="b-xtras-toggle" class="cet-xtras-toggle" aria-expanded="false" aria-controls="b-xtras"
                                style="display:flex;align-items:center;gap:12px;width:100%;margin:16px 0 6px;padding:14px 16px;background:#fff;color:#111;border:1px solid #e6e3da;border-radius:14px;cursor:pointer;text-align:left;box-shadow:0 6px 18px rgba(0,0,0,.18)">
                            <span style="flex:0 0 32px;height:32px;border-radius:50%;background:#FBBA2A;color:#111;font-weight:800;font-size:20px;line-height:32px;text-align:center">+</span>
                            <span style="flex:1"><span style="display:block;font-weight:800;font-size:15px">Extras</span><span style="display:block;font-size:13px;color:#555">Child, booster or infant seat · wedding ribbons</span></span>
                            <span aria-hidden="true" style="font-size:18px;color:#888">›</span>
                        </button>
                        <div class="cet-xtras" id="b-xtras" hidden>
                            <div class="cet-mini-title" style="margin-top:14px">Extras <span class="opt">(optional)</span></div>
                            <label class="cet-check cet-check-sm" id="b-mg-wrap" hidden>
                                <input type="checkbox" id="b-meet-greet" name="meet_greet" value="1" data-extra="{{ (float) ($sc['meet_greet'] ?? 0) }}">
                                <span>Meet &amp; greet <span class="opt">— driver waits in arrivals with a name board</span></span>
                                @if(($sc['meet_greet'] ?? 0) > 0)<span class="px">+£{{ (int) ($sc['meet_greet']) }}</span>@endif
                            </label>
                            <label class="cet-check cet-check-sm" id="b-need-seats-wrap">
                                <input type="checkbox" id="b-need-seats" name="need_child_seat" value="1">
                                <span>Child / booster / infant seat</span>
                            </label>
                            <div id="b-seats-block" hidden>
                                <div class="cet-steppers">
                                    @foreach ([
                                        'child_seats'   => ['Child',   $sc['child_seat']   ?? 0],
                                        'booster_seats' => ['Booster', $sc['booster_seat'] ?? 0],
                                        'infant_seats'  => ['Infant',  $sc['infant_seat']  ?? 0],
                                    ] as $field => [$label, $unit])
                                        <div class="cet-stepper">
                                            <label for="b-{{ $field }}">{{ $label }}</label>
                                            <div class="ctrl">
                                                <button type="button" data-step-btn="-" aria-label="Less">−</button>
                                                <input id="b-{{ $field }}" name="{{ $field }}" type="number" min="0" max="2" value="0"
                                                       inputmode="numeric" data-extra="{{ (float) $unit }}" data-seat="1" readonly>
                                                <button type="button" data-step-btn="+" aria-label="More">+</button>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                                <p class="cet-foot" style="text-align:left;margin:8px 0 2px">Up to 2 seats in total (any mix).</p>
                            </div>
                            <label class="cet-check cet-check-sm" id="b-ribbons-wrap">
                                <input type="checkbox" id="b-ribbons" name="ribbons" value="1" data-extra="{{ (float) ($sc['ribbons_car'] ?? 0) }}">
                                <span>Wedding ribbons</span>
                                {{-- Priced by vehicle class (car vs minibus/V Class), per leg, on the server. --}}
                                @if(($sc['ribbons_car'] ?? 0) > 0)<span class="px" id="b-ribbon-px" data-car="{{ (int) ($sc['ribbons_car']) }}" data-big="{{ (int) ($sc['ribbons_minibus'] ?? $sc['ribbons_car']) }}">+£{{ (int) ($sc['ribbons_car']) }}</span>@endif
                                {{-- Only the price for THEIR vehicle (directors, 10 Dec 2026): minibus / V-Class
                                     £50, a car £30 — the same rule as FareCalculator. --}}
                                <script>
                                (function () {
                                    var px = document.getElementById('b-ribbon-px'); if (!px) return;
                                    function sync() {
                                        var r = document.querySelector('input[name="vehicle_type_id"]:checked');
                                        var card = r && r.closest('[data-slug]');
                                        var slug = card ? String(card.getAttribute('data-slug') || '') : '';
                                        var big = slug.indexOf('minibus') === 0 || slug === 'v-class';
                                        px.textContent = '+£' + (big ? px.getAttribute('data-big') : px.getAttribute('data-car'));
                                        // No ribbons on the Rolls-Royce (directors, 10 Dec 2026).
                                        var wrap = document.getElementById('b-ribbons-wrap'), rb = document.getElementById('b-ribbons');
                                        var rolls = slug.indexOf('rolls') !== -1;
                                        if (wrap) wrap.hidden = rolls;
                                        if (rolls && rb && rb.checked) { rb.checked = false; rb.dispatchEvent(new Event('change', {bubbles:true})); }
                                    }
                                    document.addEventListener('change', function (e) { if (e.target && e.target.name === 'vehicle_type_id') sync(); }, true);
                                    document.addEventListener('click', function () { setTimeout(sync, 0); });
                                    sync();
                                })();
                                </script>
                            </label>
                        </div>

                        <script>
                        (function () {
                            var btn = document.getElementById('b-xtras-toggle'), box = document.getElementById('b-xtras');
                            if (!btn || !box) return;
                            function open() { box.hidden = false; btn.hidden = true; btn.setAttribute('aria-expanded', 'true'); }
                            btn.addEventListener('click', open);
                            // Already chosen (back from an error, or meet & greet shown) → keep it open.
                            if (box.querySelector('input[type=checkbox]:checked:not(#b-meet-greet)') || [].some.call(box.querySelectorAll('input[data-seat]'), function (i) { return +i.value > 0; })) open();
                        })();
                        </script>

                        <div class="cet-field" style="margin-top:14px"><label for="b-notes">Extra details <span class="opt">(optional)</span></label>
                            <textarea id="b-notes" name="notes" rows="2" maxlength="1000" placeholder="Anything else we should know, e.g. buzzer, wheelchair, terminal…">{{ old('notes') }}</textarea></div>

                        <div class="cet-field" style="margin-top:14px"><label for="b-heard">How did you hear about us? <span class="opt">(optional)</span></label>
                            <select id="b-heard" name="heard_about">
                                <option value="">Choose…</option>
                                @foreach(\App\Models\Booking::HEARD_ABOUT as $hk => $hl)<option value="{{ $hk }}">{{ $hl }}</option>@endforeach
                            </select></div>

                        {{-- Payment method (like ETO): pay by card online, or cash to the
                             driver on the day. Hidden entirely for a quote-only vehicle
                             (Rolls Royce / on request) — then it's a request-a-quote. --}}
                        <div id="b-payment-section">
                        <div class="cet-mini-title">💳 Payment method</div>
                        <label class="cet-pay" id="b-pay-card-wrap">
                            <input type="radio" name="payment_method" id="b-pay-card" value="card" checked>
                            <span class="t"><b>Credit or debit card</b><span class="opt"> — pay online to secure your booking</span></span>
                        </label>
                        <label class="cet-pay" id="b-pay-cash-wrap">
                            <input type="radio" name="payment_method" id="b-pay-cash" value="cash">
                            <span class="t"><b>Cash</b><span class="opt"> — pay the driver on the day</span></span>
                        </label>
                        {{-- Account (monthly invoice) — revealed ONLY after signing in as a
                             recognised business account (see signIn() below); a guest or a
                             personal customer never sees it, and the server refuses an
                             "account" choice that isn't a signed-in business account. No
                             payment is taken; the job is stored pending and billed on the account. --}}
                        <label class="cet-pay" id="b-pay-account-wrap" hidden>
                            <input type="radio" name="payment_method" id="b-pay-account" value="account">
                            <span class="t"><b>Account</b> <span class="opt">— <span id="b-account-name">on account</span>, invoiced monthly (no payment now)</span></span>
                        </label>
                        </div>{{-- /#b-payment-section --}}
                        <p class="cet-foot" id="b-quote-note" hidden style="margin:6px 0 0;text-align:left">This vehicle is quoted on request — no payment now. Give us your details and we’ll email you a price.</p>

                        <div class="cet-field" style="margin-top:14px"><label for="b-voucher">Discount code <span class="opt">(optional)</span></label>
                            <input id="b-voucher" name="voucher" placeholder="" autocomplete="off" style="text-transform:uppercase;max-width:260px">
                            <div id="b-voucher-note" style="font-size:12.5px;font-weight:600;margin-top:6px" hidden></div></div>

                        <div class="cet-total" id="b-total">
                            <span class="lbl">Total price</span>
                            <span class="amt" id="b-total-amt">—</span>
                        </div>

                        <label class="cet-agree"><input type="checkbox" id="b-terms" name="accept_terms" value="1">
                            <span>I accept the <a href="{{ config('cet.links.terms') }}" target="_blank" rel="noopener">Terms &amp; Conditions</a>
                            and <a href="{{ config('cet.links.cancellation') }}" target="_blank" rel="noopener">Cancellation Policy</a></span></label>
                        <label class="cet-agree"><input type="checkbox" id="b-privacy" name="accept_privacy" value="1">
                            <span>I accept the <a href="{{ config('cet.links.privacy') }}" target="_blank" rel="noopener">Privacy Policy</a></span></label>

                        <div class="cet-err" data-err="3"></div>
                        <div class="cet-actions">
                            <button type="button" class="cet-back" data-back="2">← Back</button>
                            <button class="cet-btn" type="submit" id="cet-submit">Book now</button>
                        </div>
                        <p class="cet-foot" id="b-pay-note">Pay securely by card to confirm — or choose cash and our office will confirm your journey.</p>
                        <p class="cet-foot cet-help">Having trouble booking? Email <a href="mailto:admin@centralexecutivetransfers.co.uk">admin@centralexecutivetransfers.co.uk</a> or WhatsApp <a href="https://wa.me/447405172435" target="_blank" rel="noopener">+44 7405 172435</a> with your journey and we’ll book it for you.</p>
                    </div>
                </form>
            </div>
        @endif
        </div>
    </div>

    {{-- "Add a return?" prompt — offered once when a one-way booking moves on. --}}
    <div class="cet-modal" id="b-return-modal" hidden>
        <div class="cet-modal-card">
            <div class="cet-modal-emoji">↩️</div>
            <h3>Travelling back too?</h3>
            <p>Would you like to add a return journey? Booking both legs together means one confirmed price and driver for your whole trip.</p>
            <div class="cet-modal-actions">
                <button type="button" class="cet-btn" id="b-return-yes">Yes, add a return</button>
                <button type="button" class="cet-back" id="b-return-no">No, one way only</button>
            </div>
        </div>
    </div>

    {{-- Free Google website translation, driven by the styled switcher in the hero.
         Google's own widget is hidden; our <select> sets the language. --}}
    <div id="google_translate_element" translate="no"></div>
    <script src="{{ asset('js/cet-phone-check.js') }}?v=4"></script>
    <script>
        window.googleTranslateElementInit = function () {
            try { new google.translate.TranslateElement({ pageLanguage: 'en', autoDisplay: false }, 'google_translate_element'); } catch (e) {}
        };
        (function () {
            var sel = document.getElementById('cet-lang-select');
            if (!sel) return;
            // Reflect the current language (from Google's googtrans cookie) in the switcher.
            try {
                var m = document.cookie.match(/googtrans=\/[^/]*\/([^;]+)/);
                if (m && m[1]) sel.value = decodeURIComponent(m[1]);
            } catch (e) {}
            function apply(code, tries) {
                var combo = document.querySelector('.goog-te-combo');
                if (!combo) { if ((tries || 0) < 40) return setTimeout(function () { apply(code, (tries || 0) + 1); }, 150); return; }
                combo.value = code;
                combo.dispatchEvent(new Event('change'));
                setTimeout(function () { try { parent.postMessage({ cetWidgetHeight: document.getElementById('cet-widget').offsetHeight + 24 }, '*'); } catch (e) {} }, 400);
            }
            sel.addEventListener('change', function () { apply(sel.value, 0); });
        })();
    </script>
    <script src="https://translate.google.com/translate_a/element.js?cb=googleTranslateElementInit" defer></script>

    {{-- Google address autocomplete via the server proxy (key stays server-side). --}}
    <script>window.CET_PLACES_URL = "{{ route('public.book.places') }}";
        window.CET_ADDRESSES_URL = "{{ route('public.book.addresses') }}";
        window.CET_RESOLVE_URL = "{{ route('public.book.resolve') }}";
        window.CET_REVERSE_URL = "{{ route('public.book.reverse') }}";
        window.CET_ACCOUNT_CHECK_URL = "{{ route('widget.account-check') }}";
        window.CET_LOGIN_URL = "{{ route('widget.login') }}";
        window.CET_ME = {!! json_encode($me ?? null) !!};
        window.CET_ME_ACCOUNT = {!! json_encode($meAccount ?? null) !!};</script>
    <script src="{{ asset('js/cet-forms.js') }}?v=39" defer></script>

    <script>
        (function () {
            try { if (window.self === window.top) document.documentElement.classList.add('standalone'); }
            catch (e) { document.documentElement.classList.add('standalone'); }

            function reportHeight() {
                try {
                    var h = document.getElementById('cet-widget').offsetHeight + 24;
                    // An open calendar is absolutely positioned (out of flow), so it isn't in
                    // offsetHeight — include its extent so resize events never clip it.
                    var openCal = document.querySelector('.cet-cal.show');
                    if (openCal) { var r = openCal.getBoundingClientRect(); h = Math.max(h, Math.ceil(r.bottom + (window.pageYOffset || 0)) + 20); }
                    parent.postMessage({ cetWidgetHeight: h }, '*');
                } catch (e) {}
            }
            window.addEventListener('load', reportHeight);
            window.addEventListener('resize', reportHeight);

            var form = document.getElementById('cet-book');
            if (!form) return;

            // The pickup postcode is now a live Google type-ahead (see
            // data-postcode-fill in cet-forms.js): as the customer types their
            // postcode, Google suggests matching addresses and picking one fills
            // the pickup address + back-fills the postcode. No button needed.

            // Minimum notice for online bookings — the date shown starts at now + N
            // hours, and anything sooner is rejected with the same message as ETO.
            var MIN_LEAD_H = {{ (int) config('cet.public_min_lead_hours', 8) }};
            // Short notice no longer stops the booking (directors, 18 Dec 2026): it's sent as a
            // request and the office contacts them. Only a time that's already passed is refused.
            var NOTICE_MSG = 'Your journey is less than ' + MIN_LEAD_H + ' hours away. You can still send it: we’ll take your details and our office will contact you shortly to confirm. '
                + 'For anything very urgent, call or WhatsApp +44 7405 172435.';
            var PAST_MSG = 'That pickup time has already passed. Please check the date and the time (hour and minutes).';
            function pad2(n){ return (n < 10 ? '0' : '') + n; }
            // Every time on this form is UK time (Europe/London), whatever the customer's own
            // computer is set to — a customer in New York or Tokyo was told the wrong notice
            // window (24 Nov 2026). These helpers turn instants into UK wall-clock text and back.
            function ukParts(d){ var p = {}; try { new Intl.DateTimeFormat('en-GB', { timeZone: 'Europe/London', year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).formatToParts(d).forEach(function (x) { p[x.type] = x.value; }); } catch (e) { p = { year: d.getFullYear(), month: pad2(d.getMonth()+1), day: pad2(d.getDate()), hour: pad2(d.getHours()), minute: pad2(d.getMinutes()) }; } if (p.hour === '24') p.hour = '00'; return p; }
            function fmtLocal(d){ var p = ukParts(d); return p.year+'-'+p.month+'-'+p.day+'T'+p.hour+':'+p.minute; }
            function ukMs(str){ var m = /^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})/.exec(String(str || '')); if (!m) return NaN;
                var guess = Date.UTC(+m[1], +m[2]-1, +m[3], +m[4], +m[5]); var p = ukParts(new Date(guess));
                var shown = Date.UTC(+p.year, +p.month-1, +p.day, +p.hour, +p.minute); return guess - (shown - guess); }
            function earliestAllowed(){ var q = 15*60*1000; return new Date(Math.ceil((Date.now() + MIN_LEAD_H*3600*1000) / q) * q); }
            var whenEl = document.getElementById('b-when');
            var retEl = document.getElementById('b-return');
            (function () {
                // The picker only stops times that have passed: short notice is allowed (a request).
                var earliest = new Date(Math.ceil(Date.now() / (15*60*1000)) * 15*60*1000);
                // No pre-filled time (27 Nov 2026): a pre-filled "earliest allowed" time (often
                // 00:00/01:00) was easy to leave by mistake. The customer always chooses.
                if (whenEl) { whenEl.min = fmtLocal(earliest); }
                if (retEl) { retEl.min = fmtLocal(earliest); }
            })();
            var noticeEl = document.getElementById('b-notice');
            function showNotice(on){ if (noticeEl) { noticeEl.textContent = on ? NOTICE_MSG : ''; noticeEl.classList.toggle('show', !!on); } }
            // True when the chosen pickup is too soon (inside the notice window).
            function tooSoon(){
                if (!whenEl || !whenEl.value) return false;
                var picked = ukMs(whenEl.value);
                return !isNaN(picked) && picked < earliestAllowed().getTime();
            }
            function inPast(){
                if (!whenEl || !whenEl.value) return false;
                var picked = ukMs(whenEl.value);
                return !isNaN(picked) && picked <= Date.now();
            }
            if (whenEl) { whenEl.addEventListener('change', function () { showNotice(tooSoon() && !inPast()); }); }

            var tokenEl = document.querySelector('meta[name="csrf-token"]');
            var token = tokenEl ? tokenEl.getAttribute('content') : '';
            var steps = Array.prototype.slice.call(form.querySelectorAll('.cet-step'));
            var stepEls = Array.prototype.slice.call(document.querySelectorAll('#cet-steps .st'));
            var bars = Array.prototype.slice.call(document.querySelectorAll('#cet-steps .bar'));

            function showErr(step, msg) {
                var box = form.querySelector('[data-err="' + step + '"]');
                if (box) { box.textContent = msg; box.style.display = msg ? 'block' : 'none'; }
                if (msg) cetBeacon('blocked', msg, step);
            }
            // Silent log for the office (27 Nov 2026): a red message that stopped a press,
            // and a form filled in but left without booking — with what was typed (never
            // the password), so the office can follow up. Each distinct event sent once.
            var cetBeaconSent = {};
            function cetBeacon(kind, msg, step) {
                try {
                    var key = kind + '|' + (msg || '');
                    if (cetBeaconSent[key] || !navigator.sendBeacon) return;
                    cetBeaconSent[key] = 1;
                    var fd = new FormData(form);
                    ['password', '_token', 'submission_token', 'company'].forEach(function (k) { fd.delete(k); });
                    fd.append('beacon_kind', kind); fd.append('beacon_message', msg || ''); fd.append('beacon_step', step || '');
                    navigator.sendBeacon(@json(route('widget.beacon')), fd);
                } catch (e) {}
            }
            function cetLeftWithoutBooking() {
                if (form.dataset.sent === '1') return;
                var em = form.querySelector('[name="customer_email"]'), ph = form.querySelector('[name="customer_phone"]');
                if ((em && em.value.trim()) || (ph && ph.value.trim())) cetBeacon('abandoned', '', '');
            }
            window.addEventListener('pagehide', cetLeftWithoutBooking);
            document.addEventListener('visibilitychange', function () { if (document.visibilityState === 'hidden') cetLeftWithoutBooking(); });

            // Step order: a return gets its own Return page between Journey and Vehicle.
            function stepOrder() {
                var j = document.getElementById('b-journey');
                return (j && j.value === 'return') ? [1, 4, 2, 3] : [1, 2, 3];
            }
            function goTo(n) {
                renderSteps(n);
                try { document.getElementById('cet-widget').scrollIntoView({ behavior:'smooth', block:'start' }); } catch (e) {}
                reportHeight();
            }
            function renderSteps(n) {
                var order = stepOrder(), at = order.indexOf(n);
                var isRet = order.length === 4;
                document.querySelectorAll('#cet-steps [data-ret]').forEach(function (el) { el.hidden = !isRet; });
                steps.forEach(function (s) { s.hidden = (+s.dataset.step !== n); });
                stepEls.forEach(function (s) {
                    var f = +s.dataset.for, idx = order.indexOf(f);
                    var num = s.querySelector('.num'); if (num && idx > -1) num.textContent = idx + 1;
                    s.classList.toggle('active', f === n);
                    s.classList.toggle('done', idx > -1 && idx < at);
                });
                bars.forEach(function (b) {
                    var prev = b.previousElementSibling;
                    while (prev && prev.hidden) prev = prev.previousElementSibling;
                    b.classList.toggle('fill', !!(prev && prev.classList.contains('done')));
                });
            }

            function nonEmpty(el) { return el && String(el.value || '').trim() !== ''; }

            // Journey type toggles: return date, hours, and whether drop-off is needed.
            var journeyEl = document.getElementById('b-journey');
            // Segmented toggle → the hidden <select> (all other JS reads #b-journey).
            (function () {
                var seg = document.getElementById('b-journey-seg');
                if (!seg || !journeyEl) return;
                seg.querySelectorAll('button[data-journey]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        seg.querySelectorAll('button').forEach(function (b) { b.classList.remove('on'); });
                        btn.classList.add('on');
                        journeyEl.value = btn.dataset.journey;
                        journeyEl.dispatchEvent(new Event('change'));
                    });
                });
            })();
            var returnField = document.getElementById('b-return-field');
            var hoursField = document.getElementById('b-hours-field');
            var dropRow = document.getElementById('b-dropoff-row');
            function toggleJourney() {
                var v = journeyEl ? journeyEl.value : 'one_way';
                // The return date/time and addresses live on their own Return page now.
                var whenRow = document.getElementById('b-when-row');
                if (whenRow) whenRow.style.gridTemplateColumns = '1fr';
                var shown = form.querySelector('.cet-step:not([hidden])');
                renderSteps(shown ? +shown.dataset.step : 1);
                // Deferred: the airport word-list is set up further down this script.
                if (typeof syncFlights === 'function') setTimeout(syncFlights, 0);
                if (hoursField) hoursField.style.display = v === 'hourly' ? '' : 'none';
                if (dropRow) dropRow.style.display = v === 'hourly' ? 'none' : '';
                // Hourly hire has no drop-off: the hidden box must not be required, or the
                // browser silently refuses to send the form (24 Nov 2026).
                var dropIn = document.getElementById('b-dropoff');
                if (dropIn) dropIn.required = v !== 'hourly';
                var stopsField = document.getElementById('b-stops-field');
                if (stopsField) stopsField.style.display = v === 'hourly' ? 'none' : '';
                // No cash bookings on return journeys — hide Cash, force card (or account).
                applyReturnPaymentRule();
                // A return doubles the fare — refresh the card prices, live total and
                // summary so the round-trip price shows the moment the journey changes.
                if (typeof renderPrices === 'function') renderPrices();
                if (typeof fillSummary === 'function') fillSummary();
                if (typeof updateTotal === 'function') updateTotal();
            }
            if (journeyEl) { journeyEl.addEventListener('change', toggleJourney); }

            // Cash is not offered on return journeys OR on VAT-invoice bookings (both
            // must pay by card, or on account if signed in — VAT bookings are always
            // card). Hide the Cash option and move any cash selection to Card. Called
            // on journey-type / VAT change and after payment wiring is ready.
            function applyReturnPaymentRule() {
                var isReturn = journeyEl && journeyEl.value === 'return';
                var vatYesEl = document.getElementById('b-vat-yes');
                var vatOn = !!(vatYesEl && vatYesEl.checked);
                var noCash = isReturn || vatOn;
                var cashWrap = document.getElementById('b-pay-cash-wrap');
                var cashRadio = document.getElementById('b-pay-cash');
                var cardRadio = document.getElementById('b-pay-card');
                if (cashWrap) cashWrap.hidden = noCash;
                if (cashRadio) cashRadio.disabled = noCash;
                if (noCash && cashRadio && cashRadio.checked && cardRadio) {
                    cardRadio.checked = true;
                    if (typeof syncPay === 'function') syncPay();
                }
            }
            toggleJourney();

            // ↑ ↓ to put the stops in the order they're driven (directors, 4 Dec 2026).
            function cetStopArrows(row, after) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'cet-stop-x cet-stop-mv';
                b.textContent = '⇅'; b.setAttribute('aria-label', 'Change the order of this stop'); b.title = 'Change the order';
                b.addEventListener('click', function () {
                    var prev = row.previousElementSibling, next = row.nextElementSibling;
                    if (prev) row.parentNode.insertBefore(row, prev); else if (next) row.parentNode.insertBefore(next, row);
                    else {
                        // One stop: swap it with the drop-off (stop first, or drop-off first).
                        var d = document.getElementById(row.closest('#b-ret-stops') ? 'b-return-dropoff' : 'b-dropoff'), i = row.querySelector('input');
                        var dpc = row.closest('#b-ret-stops') ? null : document.getElementById('b-dropoff-pc');
                        if (d && i && dpc) { var pm = i.value.match(/\b([A-Z]{1,2}\d[A-Z\d]?\s*\d[A-Z]{2})\b/i); dpc.value = pm ? pm[1].toUpperCase() : ''; }
                        if (d && i) { var v = d.value; d.value = i.value; i.value = v; [d, i].forEach(function (el) { el.dispatchEvent(new Event('change', { bubbles: true })); }); if (document.activeElement && document.activeElement.blur) document.activeElement.blur(); }
                    }
                    if (after) after();
                });
                row.appendChild(b);
            }

            // "Add a stop" — via points on the main page. Each is a Google-autocomplete
            // address the driver must call at between pickup and drop-off; the count
            // drives the per-stop surcharge in the live total.
            (function () {
                var wrap = document.getElementById('b-stops');
                var addBtn = document.getElementById('b-add-stop');
                if (!wrap || !addBtn) return;
                var MAX_STOPS = 6;
                function refresh() { if (typeof fillSummary === 'function') fillSummary(); addBtn.disabled = wrap.children.length >= MAX_STOPS; }
                window.__cetCountStops = function () {
                    var n = 0;
                    wrap.querySelectorAll('input[name="stops[]"]').forEach(function (i) { if (String(i.value || '').trim() !== '') n++; });
                    return n;
                };
                addBtn.addEventListener('click', function () {
                    if (wrap.children.length >= MAX_STOPS) return;
                    var row = document.createElement('div'); row.className = 'cet-stop-row';
                    var pin = document.createElement('span'); pin.className = 'pin'; pin.textContent = '➕';
                    var input = document.createElement('input');
                    input.name = 'stops[]'; input.placeholder = 'Stop address…'; input.autocomplete = 'off';
                    input.setAttribute('data-places', '');
                    input.setAttribute('data-postcode-target', ''); // no linked postcode box for stops
                    var x = document.createElement('button'); x.type = 'button'; x.className = 'cet-stop-x'; x.textContent = '✕'; x.setAttribute('aria-label', 'Remove stop');
                    x.addEventListener('click', function () { row.remove(); refresh(); reportHeight(); });
                    input.addEventListener('input', refresh);
                    input.addEventListener('change', refresh);
                    row.appendChild(pin); row.appendChild(input); cetStopArrows(row, refresh); row.appendChild(x);
                    wrap.appendChild(row);
                    if (window.CETattachPlaces) window.CETattachPlaces(input);
                    input.focus(); refresh(); reportHeight();
                });
            })();

            // The Return page's own stops (same rows as the outbound's; name return_stops[]).
            (function () {
                var wrap = document.getElementById('b-ret-stops');
                var addBtn = document.getElementById('b-ret-add-stop');
                if (!wrap || !addBtn) return;
                var MAX = 6;
                function refresh() { if (typeof fillSummary === 'function') fillSummary(); addBtn.disabled = wrap.children.length >= MAX; }
                function addRow(value, focus) {
                    if (wrap.children.length >= MAX) return;
                    var row = document.createElement('div'); row.className = 'cet-stop-row';
                    var pin = document.createElement('span'); pin.className = 'pin'; pin.textContent = '➕';
                    var input = document.createElement('input');
                    input.name = 'return_stops[]'; input.placeholder = 'Stop address…'; input.autocomplete = 'off'; input.value = value || '';
                    input.setAttribute('data-places', ''); input.setAttribute('data-postcode-target', '');
                    var x = document.createElement('button'); x.type = 'button'; x.className = 'cet-stop-x'; x.textContent = '✕'; x.setAttribute('aria-label', 'Remove stop');
                    x.addEventListener('click', function () { row.remove(); refresh(); reportHeight(); });
                    input.addEventListener('input', refresh); input.addEventListener('change', refresh);
                    row.appendChild(pin); row.appendChild(input); cetStopArrows(row, refresh); row.appendChild(x);
                    wrap.appendChild(row);
                    if (window.CETattachPlaces) window.CETattachPlaces(input);
                    if (focus) input.focus();
                    refresh(); reportHeight();
                }
                addBtn.addEventListener('click', function () { addRow('', true); });
                window.__cetCountRetStops = function () {
                    var n = 0; wrap.querySelectorAll('input[name="return_stops[]"]').forEach(function (i) { if (String(i.value || '').trim() !== '') n++; }); return n;
                };
                window.__cetRetStops = function () {
                    var v = []; wrap.querySelectorAll('input[name="return_stops[]"]').forEach(function (i) { var t = String(i.value || '').trim(); if (t) v.push(t); }); return v;
                };
                // First time on the Return page: copy the outbound stops, reversed.
                var seeded = false;
                window.__cetSeedRetStops = function () {
                    if (seeded) return; seeded = true;
                    var out = []; document.querySelectorAll('#b-stops input[name="stops[]"]').forEach(function (i) { var t = String(i.value || '').trim(); if (t) out.push(t); });
                    out.reverse().forEach(function (v) { addRow(v, false); });
                };
            })();

            // "Use my current location" buttons on the pickup / drop-off fields —
            // like ETO's crosshair. Uses the browser's geolocation, then reverse-
            // geocodes the coordinates on the server (Google key stays server-side).
            // Clear (✕) button inside each address field: shown only when the field
            // has text, taps to clear the address (and its postcode). No location dot.
            form.querySelectorAll('.geo[data-geo]').forEach(function (btn) {
                var addr = document.querySelector(btn.dataset.geo);
                var pc = btn.dataset.geoPc ? document.querySelector(btn.dataset.geoPc) : null;
                if (!addr) return;
                btn.textContent = '✕';
                btn.classList.add('is-clear');
                function sync() { btn.style.display = String(addr.value || '').trim() !== '' ? '' : 'none'; }
                addr.addEventListener('input', sync);
                addr.addEventListener('change', sync);
                sync();
                btn.addEventListener('click', function () {
                    addr.value = ''; addr.dispatchEvent(new Event('change'));
                    if (pc) { pc.value = ''; pc.dispatchEvent(new Event('change')); }
                    sync(); addr.focus();
                });
            });

            // Swap pickup <-> drop-off — for when they've been typed into the wrong
            // boxes. Swaps the address, its postcode, and the places-resolved flags
            // (residential/postcode) so zone pricing and the "need a postcode" check
            // still apply to the right end. Fires change/input so the ✕ buttons and
            // any listeners update; prices recompute on the next step as usual.
            (function () {
                var swap = document.getElementById('b-swap');
                if (!swap) return;
                function swapVal(a, b) { var t = a.value; a.value = b.value; b.value = t; }
                function swapData(a, b, key) { var t = a.dataset[key]; if (b.dataset[key] === undefined) delete a.dataset[key]; else a.dataset[key] = b.dataset[key]; if (t === undefined) delete b.dataset[key]; else b.dataset[key] = t; }
                swap.addEventListener('click', function () {
                    var pu = document.getElementById('b-pickup'), dp = document.getElementById('b-dropoff');
                    var puPc = document.getElementById('b-pickup-pc'), dpPc = document.getElementById('b-dropoff-pc');
                    if (!pu || !dp) return;
                    swapVal(pu, dp);
                    if (puPc && dpPc) swapVal(puPc, dpPc);
                    ['residential', 'postcode', 'lat', 'lng'].forEach(function (k) { swapData(pu, dp, k); });
                    [pu, dp, puPc, dpPc].forEach(function (el) {
                        if (!el) return;
                        el.dispatchEvent(new Event('input'));
                        el.dispatchEvent(new Event('change'));
                    });
                });
            })();

            function validateStep(n) {
                showErr(n, '');
                if (n === 4) {
                    var okR = true, firstR = null;
                    var missR = [];
                    [['b-return', 'b-return-field', 'return date & time (day, hour and minutes, then Done)'], ['b-return-pickup', 'b-return-pickup-field', 'return pickup address'], ['b-return-dropoff', 'b-return-dropoff-field', 'return drop-off address'],
                     ['b-ret-pax', 'b-ret-pax-field', 'passengers'], ['b-ret-suit', 'b-ret-suit-field', 'suitcases'], ['b-ret-hand', 'b-ret-hand-field', 'cabin bags']].forEach(function (p) {
                        var el = document.getElementById(p[0]), wrap = document.getElementById(p[1]);
                        var bad = !nonEmpty(el);
                        if (wrap) wrap.classList.toggle('bad', bad);
                        if (bad) { okR = false; missR.push(p[2]); if (!firstR) firstR = el; }
                    });
                    if (!okR) { showErr(4, 'Please fill in: ' + missR.join(', ') + '.'); if (firstR) firstR.focus(); return false; }
                    if (airportIn(retPickupVal())) {
                        var rfIn = document.getElementById('b-ret-flight-no'), rlIn = document.getElementById('b-ret-flight-landing');
                        var rwIn = document.getElementById('b-return'); if (rlIn && rwIn && rwIn.value) rlIn.value = rwIn.value;
                        if (!nonEmpty(rfIn)) { document.getElementById('b-ret-flight-field').classList.add('bad'); showErr(4, 'Please enter the flight number for your return airport pickup.'); rfIn.focus(); return false; }
                        if (!nonEmpty(rlIn)) { document.getElementById('b-ret-flight-landing-field').classList.add('bad'); showErr(4, 'Please enter the landing time of your return flight.'); return false; }
                    }
                    var rv = document.getElementById('b-return'), wv = document.getElementById('b-when');
                    if (rv && wv && ukMs(rv.value) <= ukMs(wv.value)) {
                        var rf = document.getElementById('b-return-field'); if (rf) rf.classList.add('bad');
                        showErr(4, 'Your return pickup must be after your outbound pickup. Please check the return date and time.');
                        return false;
                    }
                    return true;
                }
                if (n === 1) {
                    var jt = journeyEl ? journeyEl.value : 'one_way';
                    var ok = true, first = null;
                    var miss = [];
                    var required = [['b-pickup','pickup address'],['b-when','pickup date & time (day, hour and minutes, then Done)'],['b-pax','passengers'],['b-suit','suitcases (choose 0 if none)'],['b-hand','cabin bags (choose 0 if none)']];
                    if (jt !== 'hourly') required.splice(1, 0, ['b-dropoff','drop-off address']);
                    if (jt === 'hourly') required.push(['b-hours','hours']);
                    required.forEach(function (p) {
                        var el = document.getElementById(p[0]);
                        var bad = !nonEmpty(el);
                        if (el) el.closest('.cet-field').classList.toggle('bad', bad);
                        if (bad && !first) first = el;
                        if (bad) { ok = false; miss.push(p[1]); }
                    });
                    if (!ok) { showErr(1, 'Please fill in: ' + miss.join(', ') + '.'); if (first) first.focus(); }
                    if (ok && isAirportPickup()) {
                        var fIn = document.getElementById('b-flight'), lIn = document.getElementById('b-flight-landing');
                        var wIn = document.getElementById('b-when'); if (lIn && wIn && wIn.value) lIn.value = wIn.value;
                        if (!nonEmpty(fIn)) { document.getElementById('b-flight-field').classList.add('bad'); showErr(1, 'Please enter the flight number for your airport pickup.'); fIn.focus(); return false; }
                        if (!nonEmpty(lIn)) { document.getElementById('b-flight-landing-field').classList.add('bad'); showErr(1, 'Please enter your flight’s landing time so we can track it.'); return false; }
                    }
                    // Postcode is required only for a HOME/street pickup that's missing
                    // one — a driver needs it. Airports/venues (residential !== '1') and
                    // addresses that already resolved a postcode are never blocked.
                    if (ok) {
                        var puEl = document.getElementById('b-pickup');
                        var puPc = document.getElementById('b-pickup-pc');
                        // Never blocks (directors, 3 Dec 2026): the server looks the postcode up,
                        // or saves the booking and flags it for the office.
                        if (puEl && puPc && puEl.dataset.residential === '1' && !nonEmpty(puPc)) {
                            puPc.closest('.cet-field').classList.remove('bad');
                        }
                    }
                    // Business (VAT) invoice — a Yes/No answer is required before moving on.
                    var vatYesEl = document.getElementById('b-vat-yes'), vatNoEl = document.getElementById('b-vat-no');
                    var vatChosen = (vatYesEl && vatYesEl.checked) || (vatNoEl && vatNoEl.checked);
                    var vatField = document.getElementById('b-vat-field');
                    if (vatField) vatField.classList.toggle('bad', !vatChosen);
                    if (ok && !vatChosen) {
                        showErr(1, 'Please choose Yes or No for a business (VAT) invoice.');
                        if (vatField) vatField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                    // Minimum-notice guard — same message as ETO. Show it BOTH at the top
                    // banner AND right by the Continue button so it's always on screen.
                    if (ok && inPast()) {
                        showNotice(false);
                        showErr(1, PAST_MSG);
                        var w = document.getElementById('b-when'); if (w) { w.closest('.cet-field').classList.add('bad'); }
                        var eb = form.querySelector('[data-err="1"]'); if (eb) eb.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                    // Short notice: say so, but let them carry on (it's sent as a request).
                    showNotice(ok && tooSoon());
                    return ok;
                }
                if (n === 3) {
                    // On the "Sign in" tab without signing in? Nudge them.
                    var auth = window.__cetAuthState ? window.__cetAuthState() : { onLogin: false };
                    if (auth.onLogin) { showErr(3, 'Please sign in, or choose “Book as guest”.'); return false; }
                    var nameEl = document.getElementById('b-name');
                    var firstEl = document.getElementById('b-first'), lastEl = document.getElementById('b-last');
                    var phone = document.getElementById('b-phone'), email = document.getElementById('b-email');
                    var okFirst = nonEmpty(firstEl), okLast = nonEmpty(lastEl);
                    firstEl.closest('.cet-field').classList.toggle('bad', !okFirst);
                    lastEl.closest('.cet-field').classList.toggle('bad', !okLast);
                    var okName = okFirst && okLast;
                    if (okName) nameEl.value = (firstEl.value.trim() + ' ' + lastEl.value.trim()).replace(/\s+/g, ' ');
                    // BOTH a mobile number and an email are required.
                    var okPhone = nonEmpty(phone), okEmail = nonEmpty(email);
                    phone.closest('.cet-field').classList.toggle('bad', !okPhone);
                    email.closest('.cet-field').classList.toggle('bad', !okEmail);
                    if (!okFirst) { showErr(3, 'Please enter your first name.'); firstEl.focus(); return false; }
                    if (!okLast) { showErr(3, 'Please enter your surname.'); lastEl.focus(); return false; }
                    if (!okPhone) { showErr(3, 'Please enter your mobile number.'); phone.focus(); return false; }
                    // A digit missing / wrong number: stop and ask them to recheck (ETO did this).
                    var phoneMsg = window.cetPhoneCheck ? window.cetPhoneCheck(phone) : '';
                    // A phone number NEVER blocks a booking (directors, 27 Nov 2026): it's
                    // highlighted for the customer and flagged for the office, but they can book.
                    if (phoneMsg) { phone.closest('.cet-field').classList.add('bad'); }
                    var leadPh = document.getElementById('b-lead-phone');
                    var leadMsg = (leadPh && leadPh.offsetParent !== null && window.cetPhoneCheck) ? window.cetPhoneCheck(leadPh) : '';
                    if (leadMsg) { leadPh.closest('.cet-field').classList.add('bad'); }
                    if (!okEmail) { showErr(3, 'Please enter your email address.'); email.focus(); return false; }
                    // Business details are required when a VAT invoice was chosen.
                    if (typeof vatOn === 'function' && vatOn()) {
                        var biz = [['b-biz-name', 'your business name'], ['b-biz-address', 'your business address']];
                        for (var bi = 0; bi < biz.length; bi++) {
                            var bEl = document.getElementById(biz[bi][0]);
                            if (bEl && !nonEmpty(bEl)) {
                                bEl.closest('.cet-field').classList.add('bad');
                                showErr(3, 'Please enter ' + biz[bi][1] + ' for your VAT invoice.'); bEl.focus(); return false;
                            }
                        }
                    }
                    // Registering — need a password of at least 8 characters.
                    var regPass = document.getElementById('b-reg-pass');
                    if (regPass && !regPass.disabled && (regPass.value || '').length < 8) {
                        regPass.closest('.cet-field').classList.add('bad');
                        showErr(3, 'Please choose a password of at least 8 characters, or switch to “Book as guest”.'); regPass.focus(); return false;
                    }
                    var elseBox = document.getElementById('b-else'), leadName = document.getElementById('b-lead-name');
                    var leadFirst = document.getElementById('b-lead-first'), leadLast = document.getElementById('b-lead-last');
                    if (elseBox && elseBox.checked && leadFirst && leadLast) {
                        if (!nonEmpty(leadFirst)) { leadFirst.closest('.cet-field').classList.add('bad'); showErr(3, 'Please enter the passenger’s first name.'); leadFirst.focus(); return false; }
                        if (!nonEmpty(leadLast)) { leadLast.closest('.cet-field').classList.add('bad'); showErr(3, 'Please enter the passenger’s surname.'); leadLast.focus(); return false; }
                        leadName.value = (leadFirst.value.trim() + ' ' + leadLast.value.trim()).replace(/\s+/g, ' ');
                    }
                    var terms = document.getElementById('b-terms'), privacy = document.getElementById('b-privacy');
                    if ((terms && !terms.checked) || (privacy && !privacy.checked)) {
                        showErr(3, 'Please accept the Terms & Conditions and Privacy Policy to continue.');
                        return false;
                    }
                    return true;
                }
                return true;
            }

            // Advance to a step, running that step's setup.
            function proceedTo(next) {
                if (typeof syncFlights === 'function') setTimeout(syncFlights, 0);
                if (next === 4) {
                    // Pre-fill the return as the outbound reversed; the customer can change it.
                    function full(addrId, pcId) {
                        var a = ((document.getElementById(addrId) || {}).value || '').trim(), pc = ((document.getElementById(pcId) || {}).value || '').trim();
                        return (pc && a.toUpperCase().indexOf(pc.toUpperCase()) === -1) ? (a ? a + ', ' + pc : pc) : a;
                    }
                    var rp = document.getElementById('b-return-pickup'), rd = document.getElementById('b-return-dropoff');
                    if (rp && !rp.value.trim()) rp.value = full('b-dropoff', 'b-dropoff-pc');
                    if (rd && !rd.value.trim()) rd.value = full('b-pickup', 'b-pickup-pc');
                    if (window.__cetSeedRetStops) window.__cetSeedRetStops();
                    [['b-ret-pax', 'b-pax'], ['b-ret-suit', 'b-suit'], ['b-ret-hand', 'b-hand']].forEach(function (p) {
                        var r = document.getElementById(p[0]), o = document.getElementById(p[1]);
                        if (r && o && !r.value && o.value !== '') r.value = o.value;
                    });
                }
                goTo(next);
                if (next === 2) { minibusToggle(); fitVehicles(); loadPrices(); }
                if (next === 3) { applyAirportMeetGreet(); syncQuoteMode(); fillSummary(); }
            }

            // One-way "are you sure you don't want a return?" prompt — offered once.
            var returnPrompted = false;
            var returnModal = document.getElementById('b-return-modal');
            function closeReturnModal() { if (returnModal) returnModal.hidden = true; }
            (function () {
                var yes = document.getElementById('b-return-yes');
                var no = document.getElementById('b-return-no');
                if (yes) yes.addEventListener('click', function () {
                    // Switch to a return booking and let them fill the return date/time
                    // (the return uses the same addresses, reversed) before moving on.
                    if (journeyEl) { journeyEl.value = 'return'; toggleJourney(); }
                    closeReturnModal();
                    proceedTo(4);
                });
                if (no) no.addEventListener('click', function () { closeReturnModal(); proceedTo(2); });
            })();

            form.querySelectorAll('[data-next]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var cur = +btn.closest('.cet-step').dataset.step;
                    if (!validateStep(cur)) return;
                    var next = +btn.dataset.next;
                    // On a return, Journey → Return page → Vehicle.
                    if (cur === 1 && next === 2 && journeyEl && journeyEl.value === 'return') next = 4;
                    // Leaving the journey step on a one-way trip? Offer a return once.
                    if (cur === 1 && next === 2 && journeyEl && journeyEl.value === 'one_way' && !returnPrompted) {
                        returnPrompted = true;
                        if (returnModal) { returnModal.hidden = false; return; }
                    }
                    proceedTo(next);
                });
            });
            form.querySelectorAll('[data-back]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var back = +btn.dataset.back;
                    var cur = +btn.closest('.cet-step').dataset.step;
                    if (cur === 2 && back === 1 && journeyEl && journeyEl.value === 'return') back = 4;
                    goTo(back);
                });
            });

            // Vehicle card selection + per-card pricing.
            var priceById = {};   // vehicle id -> { formatted, price, poa }
            var pricesFor = '';   // the exact request we last priced, to avoid refetch
            var pricesInFlight = '';
            var requoteTimer = null;
            // Re-price on the server shortly after any change (debounced). A no-op when
            // nothing that affects the price has changed (loadPrices short-circuits).
            function requote() {
                clearTimeout(requoteTimer);
                requoteTimer = setTimeout(function () { if (typeof loadPrices === 'function') loadPrices(); }, 250);
            }
            var lastQuote = null; // the selected vehicle's quote (for the summary)

            // Fill the booking summary shown on the details step (all info + luggage).
            function fillSummary() {
                var box = document.getElementById('cet-summary');
                if (!box) return;
                function val(id){ var el=document.getElementById(id); return el ? String(el.value||'').trim() : ''; }
                function when(){ var v=val('b-when'); if(!v) return '—'; var d=new Date(v); if(isNaN(d)) return v;
                    return d.toLocaleDateString('en-GB',{weekday:'short',day:'2-digit',month:'short',year:'numeric'})+' · '+
                           d.toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit'}); }
                var vehCard = form.querySelector('input[name="vehicle_type_id"]:checked');
                var vehName = vehCard ? (vehCard.closest('.cet-veh').querySelector('.cet-veh-name')||{}).textContent : '';
                var jt = journeyEl ? journeyEl.value : 'one_way';
                var dropoff = jt === 'hourly' ? 'As directed (hourly hire)' : (val('b-dropoff') || '—');
                function row(k,v){ return '<div class="row"><span class="k">'+k+'</span><span class="v">'+(v||'—')+'</span></div>'; }
                var stopVals = [];
                document.querySelectorAll('#b-stops input[name="stops[]"]').forEach(function (i) {
                    var v = String(i.value || '').trim(); if (v) stopVals.push(v);
                });
                var html = '<h4>Your journey</h4>'
                    + row('Date &amp; time', when())
                    + row('Vehicle', vehName || '—')
                    + row('Pick-up', val('b-pickup'))
                    + (stopVals.length ? row(stopVals.length > 1 ? 'Stops' : 'Stop', stopVals.join(' · ')) : '')
                    + row('Drop-off', dropoff)
                    + row('Passengers', val('b-pax') || '—')
                    + row('Suitcases', val('b-suit') || '0')
                    + row('Hand luggage', val('b-hand') || '0');
                if (jt === 'return') {
                    var rv = val('b-return'), rd = rv ? new Date(rv) : null;
                    html += row('Return date &amp; time', !rv ? '—' : (isNaN(rd) ? rv : rd.toLocaleDateString('en-GB',{weekday:'short',day:'2-digit',month:'short',year:'numeric'})+' · '+rd.toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit'})));
                    html += row('Return pick-up', val('b-return-pickup') || val('b-dropoff') || '—');
                    var rs = window.__cetRetStops ? window.__cetRetStops() : [];
                    if (rs.length) html += row(rs.length > 1 ? 'Return stops' : 'Return stop', rs.join(' · '));
                    html += row('Return drop-off', val('b-return-dropoff') || val('b-pickup') || '—');
                    html += row('Return passengers', val('b-ret-pax') || val('b-pax') || '—');
                    html += row('Return suitcases', val('b-ret-suit') || val('b-suit') || '0');
                    html += row('Return hand luggage', val('b-ret-hand') || val('b-hand') || '0');
                }
                var elseBox2 = document.getElementById('b-else');
                if (elseBox2 && elseBox2.checked && val('b-lead-name')) html += row('Passenger', val('b-lead-name'));
                function lands(id){ var v=val(id), d=new Date(v); return isNaN(d) ? v : d.toLocaleDateString('en-GB',{day:'2-digit',month:'short'})+' · '+d.toLocaleTimeString('en-GB',{hour:'2-digit',minute:'2-digit'}); }
                if (isAirportPickup() && val('b-flight')) html += row('Flight (outbound)', val('b-flight').toUpperCase() + (val('b-flight-landing') ? ' · lands ' + lands('b-flight-landing') : ''));
                if (jt === 'return' && airportIn(retPickupVal()) && val('b-ret-flight-no')) html += row('Flight (return)', val('b-ret-flight-no').toUpperCase() + (val('b-ret-flight-landing') ? ' · lands ' + lands('b-ret-flight-landing') : ''));
                if (val('b-flight-other')) html += row('Departure flight', val('b-flight-other').toUpperCase());
                var vat = priceVatOn();
                requote(); // any change to the journey/extras/VAT/code re-prices on the server
                var priced = lastQuote && !lastQuote.poa && lastQuote.total != null;
                if (priced) {
                    // Every figure below comes from the server (TripPricer) — the same
                    // numbers store() charges — so the screen can never drift from the bill:
                    // fare(s) + extras − discount + VAT = Total.
                    if (legs() === 2 && lastQuote.retFare != null) {
                        html += row('Outbound journey', money(lastQuote.outFare));
                        html += row('Return journey', money(lastQuote.retFare));
                    } else {
                        html += row('Journey', money(lastQuote.outFare));
                    }
                    (lastQuote.extrasItems || []).forEach(function (i) {
                        html += row(i.label + (i.legs > 1 ? ' (both legs)' : ''), i.amount > 0 ? money(i.amount) : 'included');
                    });
                } else {
                    extrasList().forEach(function (i) { html += row(i.label, 'requested'); });
                }
                if (priced) {
                    if (lastQuote.discount > 0) html += row('Discount code', '−' + money(lastQuote.discount));
                    if (vat && lastQuote.vat > 0) html += row('VAT (' + vatPercent + '%)', money(lastQuote.vat));
                    var totNotes = [];
                    if (legs() === 2) totNotes.push('return — both legs');
                    if (vat) totNotes.push('inc. VAT');
                    if (mgFee() > 0) totNotes.push('including meet &amp; greet');
                    if (lastQuote.surchargeLabel) totNotes.push('includes ' + lastQuote.surchargeLabel);
                    html += '<div class="row tot"><span class="k">Total</span><span class="v">' + money(currentTotal())
                        + (totNotes.length ? ' <span style="font-size:11px;color:var(--muted-2)">' + totNotes.join(' · ') + '</span>' : '') + '</span></div>';
                } else if (lastQuote && lastQuote.formatted) {
                    html += '<div class="row tot"><span class="k">Total</span><span class="v">' + lastQuote.formatted + '</span></div>';
                }
                box.innerHTML = html;
                updateTotal();
            }
            form.querySelectorAll('.cet-veh').forEach(function (card) {
                card.addEventListener('click', function () {
                    if (card.hidden || card.classList.contains('unfit')) return;
                    selectCard(card);
                });
            });

            // Grey out any vehicle too small for the party/luggage and make sure the
            // selected one always fits — auto-picking the first that does.
            function fitVehicles() {
                function num(id){ var el=document.getElementById(id); return el ? (parseInt(el.value,10)||0) : 0; }
                var pax = num('b-pax'), suit = num('b-suit'), hand = num('b-hand');
                // A return: the car must fit the bigger of the two legs.
                var jEl = document.getElementById('b-journey');
                if (jEl && jEl.value === 'return') {
                    pax = Math.max(pax, num('b-ret-pax')); suit = Math.max(suit, num('b-ret-suit')); hand = Math.max(hand, num('b-ret-hand'));
                }
                var firstFit = null;
                form.querySelectorAll('.cet-veh').forEach(function (card) {
                    if (card.hidden) return;
                    var capPax = parseInt(card.dataset.capPax, 10) || 0;
                    var capLug = parseInt(card.dataset.capLug, 10) || 0;
                    var capHand = parseInt(card.dataset.capHand, 10) || 0;
                    // A suitcase counts as 1.5 carry-ons, so spare suitcase room takes
                    // carry-ons (E-Class: 0 cases + 5 carry-ons fits). Same rule as
                    // VehicleType::fitsLuggage().
                    var capSpace = parseFloat(card.dataset.capSpace) || (capLug * 1.5 + capHand);
                    var fits = pax <= capPax && suit <= capLug && (suit * 1.5 + hand) <= capSpace + 1e-9;
                    card.classList.toggle('unfit', !fits);
                    var input = card.querySelector('input'); if (input) input.disabled = !fits;
                    if (fits && !firstFit) firstFit = card;
                });
                if (!firstFit) {
                    // Nothing fits (rare) — don't lock the customer out; allow all and
                    // pick the biggest, the office will sort the details.
                    var big = null, bigCap = -1;
                    form.querySelectorAll('.cet-veh').forEach(function (card) {
                        card.classList.remove('unfit');
                        var i = card.querySelector('input'); if (i) i.disabled = false;
                        if (card.hidden) return;
                        var c = parseInt(card.dataset.capPax, 10) || 0;
                        if (c > bigCap) { bigCap = c; big = card; }
                    });
                    if (big) selectCard(big);
                    return;
                }
                var sel = form.querySelector('.cet-veh.sel');
                if (!sel || sel.hidden || sel.classList.contains('unfit')) selectCard(firstFit);
            }

            function selectCard(card) {
                form.querySelectorAll('.cet-veh').forEach(function (c) { c.classList.remove('sel'); });
                card.classList.add('sel');
                var input = card.querySelector('input'); if (input) input.checked = true;
                var q = priceById[card.dataset.id];
                lastQuote = q ? {
                    formatted: q.poa ? 'On request' : q.formatted, price: q.price, poa: !!q.poa,
                    total: q.total, out: q.out, ret: q.ret, extras: q.extras,
                    outFare: q.out_fare, retFare: q.ret_fare, extrasItems: q.extras_items || [],
                    discount: Number(q.discount || 0), vat: Number(q.vat || 0),
                    surchargeLabel: q.surcharge_label || null
                } : null;
                // Tell the customer straight away if their discount code didn't apply
                // (it used to be noted for the office only, 24 Nov 2026).
                var vIn = document.getElementById('b-voucher'), vNote = document.getElementById('b-voucher-note');
                if (vIn && vNote) {
                    var typed = String(vIn.value || '').trim() !== '';
                    var bad = typed && q && !q.poa && q.voucher_valid === false;
                    vNote.hidden = !typed || !q || q.poa;
                    vNote.textContent = bad ? 'That code isn’t valid, so no discount has been applied.' : 'Code applied.';
                    vNote.style.color = bad ? '#b3261e' : '#1f7a44';
                }
            }

            // ETO-style extras: +/- steppers, the meet & greet toggle, and a live
            // total (vehicle + extras + VAT when a business invoice is wanted).
            // Whole pounds as "£330"; anything with pence as "£157.50" — never rounded, so
            // the screen shows exactly what the card is charged.
            function money(n){
                n = Math.round(Number(n) * 100) / 100;
                var pence = Math.abs(n - Math.round(n)) > 0.004;
                return '£' + n.toLocaleString('en-GB',{minimumFractionDigits: pence ? 2 : 0, maximumFractionDigits: pence ? 2 : 0});
            }
            function vatOn(){ var y = document.getElementById('b-vat-yes'); return !!(y && y.checked); }
            // The PRICE includes VAT on a VAT invoice AND on an account booking (accounts are
            // always invoiced with VAT) — the screen said £105 while the account was billed
            // £126 (24 Nov 2026). Business details are only asked for on a VAT invoice.
            function priceVatOn(){ var a = document.getElementById('b-pay-account'); return vatOn() || !!(a && a.checked); }
            // Meet & greet is MANDATORY on an airport arrival (a one-way airport pickup,
            // or any return touching an airport) — the driver waits in arrivals with a
            // name board. It's baked into the price (shown on the vehicle cards and the
            // total), never offered as a removable tick, so it can't be dropped.
            function mgApplies() {
                var jt = journeyEl ? journeyEl.value : 'one_way';
                var isReturn = jt === 'return';
                return isAirportPickup() || (isReturn && (isAirportPickup() || isAirportDropoff()));
            }
            function mgFee() {
                return (mgApplies() && mg) ? (parseFloat(mg.dataset.extra) || 0) : 0;
            }
            // A return is two journeys, each priced on its OWN route, drag and time by
            // the server (the return is not a copy of the outbound).
            function legs() { return (journeyEl && journeyEl.value === 'return') ? 2 : 1; }
            // The all-in total for the selected vehicle (server-computed: both legs,
            // extras on each leg, voucher off the whole trip, VAT per leg), or null.
            function currentTotal() {
                if (!lastQuote || lastQuote.poa || lastQuote.total == null) return null;
                return Number(lastQuote.total);
            }
            // The prominent Total-price band on the details step.
            function updateTotal() {
                var el = document.getElementById('b-total-amt'); if (!el) return;
                var t = currentTotal();
                if (t == null) { el.innerHTML = 'Office to confirm'; return; }
                var notes = [];
                if (legs() === 2) notes.push('return — both legs');
                if (priceVatOn()) notes.push('inc. VAT');
                if (mgFee() > 0) notes.push('incl. meet &amp; greet');
                el.innerHTML = money(t) + (notes.length ? ' <small>' + notes.join(' · ') + '</small>' : '');
            }
            // Put the current price on each vehicle card: the server's whole-trip total
            // (both legs of a return, extras, any voucher, VAT when wanted) — the same
            // figure store() and the pay link charge, to the penny.
            function renderPrices() {
                if (!priceById) return; // not fetched yet (e.g. on first load) — nothing to paint
                form.querySelectorAll('.cet-veh').forEach(function (card) {
                    var el = card.querySelector('[data-price]'); if (!el) return;
                    var o = priceById[card.dataset.id];
                    if (!o) { el.textContent = ''; el.classList.remove('poa'); return; }
                    if (o.poa || o.total == null) { el.classList.add('poa'); el.textContent = 'On request'; return; }
                    el.classList.remove('poa');
                    el.textContent = money(o.total);
                });
            }
            // Total child/booster/infant seats we can carry across all three types.
            var MAX_SEATS = 2;
            function seatTotal() {
                var t = 0;
                ['b-child_seats','b-booster_seats','b-infant_seats'].forEach(function (id) {
                    var el = document.getElementById(id); if (el) t += parseInt(el.value, 10) || 0;
                });
                return t;
            }
            form.querySelectorAll('[data-step-btn]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    var input = btn.parentElement.querySelector('input');
                    if (!input) return;
                    var v = parseInt(input.value, 10) || 0;
                    var up = btn.dataset.stepBtn === '+';
                    // Child/booster/infant are capped at MAX_SEATS in total.
                    if (up && input.dataset.seat && seatTotal() >= MAX_SEATS) return;
                    var min = parseInt(input.min, 10) || 0, max = parseInt(input.max, 10) || 10;
                    v += (up ? 1 : -1);
                    v = Math.max(min, Math.min(max, v));
                    input.value = v;
                    fillSummary();
                });
            });

            // Reveal handlers: "booking for someone else" and "I require a child seat".
            var elseBox = document.getElementById('b-else'), leadBlock = document.getElementById('b-lead-block');
            if (elseBox) { elseBox.addEventListener('change', function () {
                document.getElementById('b-else-wrap').classList.toggle('on', elseBox.checked);
                if (leadBlock) leadBlock.hidden = !elseBox.checked;
                reportHeight(); fillSummary();
            }); }
            var needSeats = document.getElementById('b-need-seats'), seatsBlock = document.getElementById('b-seats-block');
            if (needSeats) { needSeats.addEventListener('change', function () {
                document.getElementById('b-need-seats-wrap').classList.toggle('on', needSeats.checked);
                if (seatsBlock) seatsBlock.hidden = !needSeats.checked;
                if (!needSeats.checked) { // clear seat counts when hidden
                    ['b-child_seats','b-booster_seats','b-infant_seats'].forEach(function (id) {
                        var el = document.getElementById(id); if (el) el.value = 0;
                    });
                }
                reportHeight(); fillSummary();
            }); }

            var mg = document.getElementById('b-meet-greet');
            if (mg) { mg.addEventListener('change', function () {
                var w = document.getElementById('b-mg-wrap'); if (w) w.classList.toggle('on', mg.checked);
                fillSummary();
            }); }

            // Meet & greet is only relevant when picking a passenger up FROM an
            // airport — shown (and pre-ticked) then, hidden otherwise.
            function isAirportJourney() {
                var pu = (document.getElementById('b-pickup') || {}).value || '';
                var dp = (document.getElementById('b-dropoff') || {}).value || '';
                var jt = journeyEl ? journeyEl.value : 'one_way';
                // Return legs pick up from either end.
                return airportIn(pu) || (jt === 'return' && airportIn(dp));
            }
            // True when the journey is an airport RETURN (return trip touching an airport).
            function isAirportReturn() {
                var jt = journeyEl ? journeyEl.value : 'one_way';
                return jt === 'return' && isAirportJourney();
            }
            // Mirrors App\Support\AirportMatcher (server side decides the charge):
            // never a bare town ("Luton"), a road/estate named after an airport
            // ("Gatwick Road", "Airport Retail Park"), an office ("Terminal House")
            // or a bus/coach terminal — those used to force meet & greet onto a
            // home pickup.
            var AIR_STREET = '(?:road|rd|street|lane|avenue|drive|close|crescent|grove|terrace|retail\\s+park|business\\s+park|shopping\\s+park|industrial\\s+estate|trading\\s+estate)\\b';
            var AIR_NAME = new RegExp('(?:^|[^a-z0-9])(?:airport|heathrow|gatwick|london\\s+stansted|stansted\\s+airport|london\\s+luton|luton\\s+airport|manchester\\s+airport|east\\s+midlands\\s+airport|nottingham\\s+east\\s+midlands|leeds\\s+bradford|doncaster\\s+sheffield|robin\\s+hood\\s+airport|liverpool\\s+john\\s+lennon)(?![a-z0-9])(?!\\s+' + AIR_STREET + ')');
            function airportIn(v) {
                if (typeof AIR_NAME === 'undefined' || !AIR_NAME) return false; // not set up yet (page still loading)
                var s = String(v || '').toLowerCase();
                if (AIR_NAME.test(s)) return true;
                if (/\((man|lhr|lgw|stn|ema|lba|bhx|lpl|huy|ltn|dsa|ncl|edi|gla|brs)\)/.test(s)) return true;
                if (/\bm90\b|\btw6\b|\bde74\s*2sa\b|\blu2\s*9ly\b|\bb26\s*3qj\b|\bls19\s*7tu\b|\bl24\s*1yd\b|\bcm24\s*1qw\b|\brh6\s*0(np|pj)\b|\bdn39\s*6yh\b/.test(s)) return true;
                // Private-jet handlers / FBOs / hangars at an airport ("Advantage Flight
                // Support, DE74 2SA") — only inside that airport's own area.
                if (/(?:^|[^a-z0-9])(?:flight\s+support|aviation|fbo|jet\s+cent(?:re|er)|private\s+jets?|business\s+jets?|executive\s+jets?|general\s+aviation|hangar|airside)(?![a-z0-9])/.test(s)
                    && (/\b(?:de74|lu2|rh6|m90|m22|b26|b40|ls19|l24|cm24|tw6|dn9|dn39)\s*\d[a-z]{2}\b/.test(s)
                        || /\b(?:castle donington|kegworth|east midlands|gatwick|horley|ringway|elmdon|marston green|yeadon|speke|stansted|heathrow|finningley|kirmington)\b/.test(s))) return true;
                if (/\bt[1-5]\b/.test(s)) return true;
                var t = s.replace(/\b(bus|coach|ferry|freight|cargo|container|cruise|rail|oil|lorry|truck)\s+terminal\b/g, ' ')
                    .replace(/\bterminal\s+(house|buildings?|chambers|court|works|road|rd|street|lane|avenue|drive|close|place|business\s+park|industrial\s+estate|trading\s+estate)\b/g, ' ');
                return /\bterminal\b/.test(t);
            }
            function isAirportPickup() { return airportIn((document.getElementById('b-pickup') || {}).value); }
            function isAirportDropoff() { return airportIn((document.getElementById('b-dropoff') || {}).value); }

            function applyAirportMeetGreet() {
                var jt = journeyEl ? journeyEl.value : 'one_way';
                var isReturn = jt === 'return';
                var puAir = isAirportPickup();
                var dpAir = isAirportDropoff();
                var anyAir = puAir || dpAir;
                // "arrival" = we meet them off a flight: a one-way airport pickup, or ANY
                // return touching an airport (they land on the way back).
                var arrival = puAir || (isReturn && anyAir);

                var wrap = document.getElementById('b-mg-wrap');
                if (wrap && mg) {
                    // Meet & greet is mandatory on an arrival and baked into the price —
                    // never shown as a removable option (so it can't be dropped). The
                    // hidden checkbox still carries meet_greet=1 to the server.
                    wrap.hidden = true;
                    wrap.classList.remove('on');
                    mg.checked = arrival;
                }

                syncFlights();
            }

            // THE FLIGHT BELONGS TO THE LEG THAT COLLECTS AT THE AIRPORT (27 Nov 2026):
            // outbound airport pickup → flight on the Journey page; return airport pickup →
            // flight on the Return page; the optional departure flight on the details page.
            function retPickupVal() {
                var r = document.getElementById('b-return-pickup');
                return (r && r.value.trim()) ? r.value : ((document.getElementById('b-dropoff') || {}).value || '');
            }
            function retDropVal() {
                var r = document.getElementById('b-return-dropoff');
                return (r && r.value.trim()) ? r.value : ((document.getElementById('b-pickup') || {}).value || '');
            }
            function syncFlights() {
                var isRet = journeyEl && journeyEl.value === 'return';
                var outAir = isAirportPickup();
                var retAir = isRet && airportIn(retPickupVal());
                var ob = document.getElementById('b-out-flight'), rb = document.getElementById('b-ret-flight');
                if (ob) ob.hidden = !outAir;
                if (rb) rb.hidden = !retAir;
                // ONE box on an airport pickup (27 Nov 2026): the pickup time IS the landing
                // time, so the date box becomes "Flight landing date & time" and the separate
                // landing box goes (its hidden value is kept in step for the office).
                function oneBox(labelId, hintId, landFieldId, on, normal, airport) {
                    var l = document.getElementById(labelId), h = document.getElementById(hintId), f = document.getElementById(landFieldId);
                    if (l) l.textContent = on ? airport : normal;
                    if (h) h.hidden = !on;
                    if (f) f.hidden = on;
                }
                oneBox('b-when-label', 'b-when-hint', 'b-flight-landing-field', outAir, 'Pickup date & time', 'Flight landing date & time');
                oneBox('b-return-label', 'b-return-hint', 'b-ret-flight-landing-field', retAir, 'Return date & time', 'Return flight landing date & time');
                function keep(fromId, toId, on) { var a = document.getElementById(fromId), b = document.getElementById(toId); if (on && a && b && a.value && b.value !== a.value) b.value = a.value; }
                keep('b-when', 'b-flight-landing', outAir);
                keep('b-return', 'b-ret-flight-landing', retAir);
                var dropAir = isAirportDropoff() || (isRet && airportIn(retDropVal()));
                var fsec = document.getElementById('b-flight-section'), of = document.getElementById('b-flight-other-field');
                if (fsec) fsec.hidden = !dropAir;
                if (of) of.hidden = !dropAir;
                reportHeight();
            }
            ['b-pickup', 'b-dropoff', 'b-return-pickup', 'b-return-dropoff'].forEach(function (id) {
                var el = document.getElementById(id); if (!el) return;
                el.addEventListener('input', syncFlights); el.addEventListener('change', syncFlights);
            });

            // Rolls Royce / any "on request" vehicle: no payment method — it's a
            // request-a-quote (we take details, then email the office/customer a price).
            function syncQuoteMode() {
                var poa = !!(lastQuote && lastQuote.poa);
                var sec = document.getElementById('b-payment-section');
                var qn = document.getElementById('b-quote-note');
                var payNote = document.getElementById('b-pay-note');
                if (sec) sec.hidden = poa;
                if (qn) qn.hidden = !poa;
                if (payNote) payNote.hidden = poa;
                var btn = document.getElementById('cet-submit');
                if (btn) {
                    if (poa) btn.textContent = 'Request a quote';
                    else syncPay();
                }
            }
            if (mg) { mg.addEventListener('change', function () { mg.dataset.userset = '1'; }); }
            var flightEl = document.getElementById('b-flight');
            if (flightEl) { flightEl.addEventListener('input', fillSummary); }
            // Each landing time IS that leg's pickup time (and moving the pickup moves the
            // landing), so the two can never disagree: outbound ⇄ Journey page, return ⇄ Return page.
            function pairTimes(landId, whenId, isOn) {
                var land = document.getElementById(landId), when = document.getElementById(whenId);
                if (!land || !when) return;
                function copy(from, to) {
                    if (!isOn() || !from.value || to.value === from.value) return;
                    to.value = from.value;
                    if (typeof build === 'function') { try { build(to); } catch (e) {} }
                    to.dispatchEvent(new Event('change'));
                }
                land.addEventListener('change', function () { copy(land, when); fillSummary(); });
                when.addEventListener('change', function () { copy(when, land); });
            }
            pairTimes('b-flight-landing', 'b-when', function () { return isAirportPickup(); });
            pairTimes('b-ret-flight-landing', 'b-return', function () { return journeyEl && journeyEl.value === 'return' && airportIn(retPickupVal()); });
            ['b-flight', 'b-ret-flight-no'].forEach(function (id) { var e = document.getElementById(id); if (e) e.addEventListener('input', fillSummary); });
            // Wheelchair / ribbons checkbox extras — highlight + live total.
            ['b-wheelchair', 'b-ribbons'].forEach(function (id) {
                var el = document.getElementById(id); if (!el) return;
                el.addEventListener('change', function () {
                    var lab = el.closest('.cet-check'); if (lab) lab.classList.toggle('on', el.checked);
                    fillSummary();
                });
            });
            var vatPercent = {{ (int) ($vatPercent ?? 20) }};
            var vatYes = document.getElementById('b-vat-yes'), vatNo = document.getElementById('b-vat-no');
            function syncVat() {
                var yw = document.getElementById('b-vat-yes-wrap'), nw = document.getElementById('b-vat-no-wrap');
                if (yw) yw.classList.toggle('on', !!(vatYes && vatYes.checked));
                if (nw) nw.classList.toggle('on', !!(vatNo && vatNo.checked));
                applyReturnPaymentRule(); // VAT bookings are always card — hide cash
                syncVatDetails();
                renderPrices(); fillSummary();
            }
            // Business details (name / address / VAT no.) are shown AND required only
            // when a VAT invoice is wanted — and disabled when hidden so they neither
            // submit nor block a non-VAT booking.
            function syncVatDetails() {
                var on = vatOn();
                var block = document.getElementById('b-vat-details');
                if (block) block.hidden = !on;
                ['b-biz-name', 'b-biz-address', 'b-biz-vat', 'b-biz-po'].forEach(function (id) {
                    var el = document.getElementById(id);
                    if (el) { el.disabled = !on; if (!on) { el.value = ''; el.closest('.cet-field').classList.remove('bad'); } }
                });
                if (on) prefillVat();
            }
            // A repeat business customer: fill their company details from their last VAT
            // booking (only empty boxes; they can still change them). 27 Nov 2026.
            var vatPrefilledFor = '';
            function prefillVat() {
                var em = form.querySelector('[name="customer_email"]');
                var email = em ? String(em.value || '').trim() : '';
                if (!email || email.indexOf('@') < 1 || email === vatPrefilledFor || !(vatYes && vatYes.checked)) return;
                vatPrefilledFor = email;
                fetch(@json(route('widget.vat-details')) + '?email=' + encodeURIComponent(email), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.json(); })
                    .then(function (d) {
                        [['b-biz-name', 'name'], ['b-biz-address', 'address'], ['b-biz-vat', 'vat_number']].forEach(function (p) {
                            var el = document.getElementById(p[0]);
                            if (el && !el.disabled && !el.value.trim() && d && d[p[1]]) el.value = d[p[1]];
                        });
                    }).catch(function () {});
            }
            (function () { var em = form.querySelector('[name="customer_email"]'); if (em) em.addEventListener('change', prefillVat); })();
            [vatYes, vatNo].forEach(function (r) { if (r) r.addEventListener('change', syncVat); });
            // The discount code, the return time and the pickup time all change the price
            // (voucher off the whole trip; each leg's own festive/night surcharge) — re-price.
            ['b-voucher', 'b-return', 'b-when', 'b-return-pickup', 'b-return-dropoff'].forEach(function (id) {
                var el = document.getElementById(id); if (!el) return;
                el.addEventListener('change', fillSummary);
                el.addEventListener('input', fillSummary);
            });

            // Payment method (card / cash / account) — ETO-style.
            var payCard = document.getElementById('b-pay-card'), payCash = document.getElementById('b-pay-cash'),
                payAccount = document.getElementById('b-pay-account');
            function selectedPay() {
                if (payAccount && payAccount.checked) return 'account';
                if (payCash && payCash.checked) return 'cash';
                return 'card';
            }
            function syncPay() {
                var v = selectedPay();
                var cw = document.getElementById('b-pay-card-wrap'), hw = document.getElementById('b-pay-cash-wrap'),
                    aw = document.getElementById('b-pay-account-wrap');
                if (cw) cw.classList.toggle('on', v === 'card');
                if (hw) hw.classList.toggle('on', v === 'cash');
                if (aw) aw.classList.toggle('on', v === 'account');
                var note = document.getElementById('b-pay-note');
                if (note) note.textContent = v === 'card'
                    ? 'Pay securely by card to confirm your booking — our office checks the details first.'
                    : (v === 'account'
                        ? 'No payment now — this journey is billed to your business account and confirmed by our office.'
                        : 'Pay the driver on the day — our office will confirm your journey and price first.');
                var btn = document.getElementById('cet-submit');
                if (btn) btn.textContent = v === 'card' ? 'Book & pay' : 'Request booking';
            }
            [payCard, payCash, payAccount].forEach(function (r) { if (r) r.addEventListener('change', function () {
                syncPay();
                // Switching to/from account changes whether the price includes VAT.
                if (typeof fillSummary === 'function') fillSummary();
                if (typeof updateTotal === 'function') updateTotal();
            }); });
            syncPay();

            // Book as guest / Sign in / Register tabs. Account payment is only ever
            // shown to a SIGNED-IN business account — guests/register can't pick it.
            (function () {
                var acctWrap = document.getElementById('b-pay-account-wrap');
                var acctName = document.getElementById('b-account-name');
                var tabs = document.getElementById('b-authtabs');
                var loginPanel = document.getElementById('b-login-panel');
                var guestPanel = document.getElementById('b-guest-panel');
                var regPassField = document.getElementById('b-reg-pass-field');
                var regPass = document.getElementById('b-reg-pass');
                var createFlag = document.getElementById('b-create');
                var nameEl = document.getElementById('b-name');
                var signedin = document.getElementById('b-signedin');
                var signedIn = false;

                // Switch tab: guest | login | register.
                function setTab(which) {
                    if (tabs) tabs.querySelectorAll('button').forEach(function (b) { b.classList.toggle('on', b.dataset.auth === which); });
                    if (loginPanel) loginPanel.hidden = which !== 'login';
                    if (guestPanel) guestPanel.hidden = which === 'login';
                    // Register → collect a password + flag account creation.
                    var reg = which === 'register';
                    if (regPassField) regPassField.hidden = !reg;
                    if (regPass) regPass.disabled = !reg;
                    if (createFlag) createFlag.value = reg ? '1' : '';
                    // Name is only required when the guest/register fields are visible.
                    ['b-first', 'b-last'].forEach(function (id) { var el = document.getElementById(id); if (el) { if (which === 'login') el.removeAttribute('required'); else el.setAttribute('required', 'required'); } });
                    reportHeight();
                }
                if (tabs) tabs.querySelectorAll('button').forEach(function (b) {
                    b.addEventListener('click', function () { setTab(b.dataset.auth); });
                });

                function signIn(account, me) {
                    signedIn = true;
                    if (me) {
                        var ph = document.getElementById('b-phone'), em = document.getElementById('b-email');
                        if (nameEl && me.name) {
                            nameEl.value = me.name;
                            var parts = String(me.name).trim().split(/\s+/), fEl = document.getElementById('b-first'), lEl = document.getElementById('b-last');
                            if (fEl) fEl.value = parts.shift() || '';
                            if (lEl) lEl.value = parts.join(' ');
                        }
                        if (ph && me.phone) ph.value = me.phone;
                        if (em && me.email) em.value = me.email;
                    }
                    if (tabs) tabs.hidden = true;
                    if (signedin && me) { signedin.hidden = false;
                        var mn = document.getElementById('b-me-name'), ma = document.getElementById('b-me-acct');
                        if (mn) mn.textContent = me.name || 'your account';
                        if (ma) ma.textContent = account ? ' · ' + account.name + ' (acct ' + account.code + ')' : '';
                    }
                    if (loginPanel) loginPanel.hidden = true;
                    if (guestPanel) guestPanel.hidden = false;
                    if (regPassField) regPassField.hidden = true;
                    if (regPass) regPass.disabled = true;
                    if (createFlag) createFlag.value = '';
                    ['b-first', 'b-last'].forEach(function (id) { var el = document.getElementById(id); if (el) el.setAttribute('required', 'required'); });
                    // Reveal + select Account payment for a business account.
                    if (account && acctWrap) {
                        if (acctName) acctName.textContent = account.name;
                        acctWrap.hidden = false;
                        if (payAccount) { payAccount.checked = true; syncPay(); }
                    }
                    reportHeight(); fillSummary();
                }

                // Already signed in when the page loaded?
                if (window.CET_ME) signIn(window.CET_ME_ACCOUNT, window.CET_ME);

                var loginBtn = document.getElementById('b-login-btn');
                if (loginBtn && window.CET_LOGIN_URL) loginBtn.addEventListener('click', function () {
                    var email = (document.getElementById('b-login-email') || {}).value || '';
                    var pass = (document.getElementById('b-login-pass') || {}).value || '';
                    var err = document.getElementById('b-login-err');
                    if (err) err.hidden = true;
                    loginBtn.disabled = true; loginBtn.textContent = 'Signing in…';
                    fetch(window.CET_LOGIN_URL, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': token },
                        body: JSON.stringify({ email: email.trim(), password: pass })
                    }).then(function (r) { return r.ok ? r.json() : Promise.reject(); })
                      .then(function (d) {
                          if (d && d.ok) { signIn(d.account, d); }
                          else { if (err) { err.hidden = false; err.textContent = 'That email and password didn’t match.'; } }
                      })
                      .catch(function () { if (err) { err.hidden = false; err.textContent = 'That email and password didn’t match.'; } })
                      .finally(function () { loginBtn.disabled = false; loginBtn.textContent = 'Sign in'; });
                });

                // Expose whether the booker is on the login tab without signing in,
                // so step validation can nudge them.
                window.__cetAuthState = function () {
                    var onLogin = loginPanel && !loginPanel.hidden && !signedIn;
                    return { onLogin: !!onLogin, signedIn: signedIn };
                };
            })();

            function extrasList() {
                // NB: meet & greet is NOT listed here — on an airport arrival it's
                // mandatory and baked into the price (mgFee), shown as "including meet
                // & greet" on the total rather than as a removable line item.
                var items = [];
                [['b-child_seats','Child seat'],['b-booster_seats','Booster seat'],
                 ['b-infant_seats','Infant seat']].forEach(function (p) {
                    var el = document.getElementById(p[0]); if (!el) return;
                    var n = parseInt(el.value, 10) || 0; if (n <= 0) return;
                    var unit = parseFloat(el.dataset.extra) || 0;
                    items.push({ label: (n > 1 ? n + ' × ' : '') + p[1] + (n > 1 ? 's' : ''), amount: unit * n });
                });
                // Checkbox extras (wheelchair, wedding ribbons).
                [['b-wheelchair','Wheelchair accessible vehicle'],['b-ribbons','Wedding ribbons']].forEach(function (p) {
                    var el = document.getElementById(p[0]); if (!el || !el.checked) return;
                    items.push({ label: p[1], amount: parseFloat(el.dataset.extra) || 0 });
                });
                // Extra stops added on the main page (each via point).
                var stopsField = document.getElementById('b-stops-field');
                var stopCount = window.__cetCountStops ? window.__cetCountStops() : 0;
                if (stopsField && stopCount > 0) {
                    var stopUnit = parseFloat(stopsField.dataset.stopRate) || 0;
                    items.push({ label: (stopCount > 1 ? stopCount + ' × ' : '') + 'Extra stop' + (stopCount > 1 ? 's' : ''), amount: stopUnit * stopCount });
                }
                return items;
            }
            function extrasTotal() { return extrasList().reduce(function (s, i) { return s + i.amount; }, 0); }

            // Show only the minibus that fits: the standard 8-Seater normally, or the
            // XL as soon as the party is bigger than the 8-Seater's seats OR the
            // luggage is more than it holds. Only one of the pair is ever visible.
            function minibusToggle() {
                var std = form.querySelector('.cet-veh[data-slug="minibus-8"]');
                var xl = form.querySelector('.cet-veh[data-slug="minibus-8-xl"]');
                if (!std || !xl) return;
                function num(id){ var el=document.getElementById(id); return el ? (parseInt(el.value,10)||0) : 0; }
                var pax = num('b-pax');
                var suit = num('b-suit'), hand = num('b-hand');
                var capPax = parseInt(std.dataset.capPax, 10) || 0;
                var capLug = parseInt(std.dataset.capLug, 10) || 0;
                var capHand = parseInt(std.dataset.capHand, 10) || 0;
                var capSpace = parseFloat(std.dataset.capSpace) || (capLug * 1.5 + capHand);
                // Same "does it fit" rule as every vehicle card (VehicleType::fitsLuggage):
                // a cabin bag is smaller than a suitcase. Adding them together as if they
                // were all suitcases pushed 3 cases + 3 cabin bags into the XL (1 Dec 2026).
                var needXl = (pax > capPax) || (suit > capLug) || ((suit * 1.5 + hand) > capSpace + 1e-9);
                std.hidden = needXl;
                xl.hidden = !needXl;
                // If the now-hidden minibus was selected, move the choice to its
                // visible partner so a hidden card is never the selection.
                var hidden = needXl ? std : xl;
                if (hidden.classList.contains('sel')) { selectCard(needXl ? xl : std); }
            }

            // Fetch a price for every (visible) vehicle and show it on the card.
            function loadPrices() {
                var pu = document.getElementById('b-pickup'), dp = document.getElementById('b-dropoff');
                var jt = journeyEl ? journeyEl.value : 'one_way';
                // Hourly hire has no drop-off / fixed route — the office prices it.
                if (jt === 'hourly' || !pu || !dp || !nonEmpty(pu) || !nonEmpty(dp)) {
                    form.querySelectorAll('.cet-veh [data-price]').forEach(function (el) {
                        el.textContent = ''; el.classList.remove('poa');
                    });
                    reportHeight(); return;
                }
                // Include postcodes so the fixed-price zones resolve accurately.
                function withPc(addr, pcId){ var pc=(document.getElementById(pcId)||{}).value||''; pc=pc.trim();
                    return (pc && addr.toUpperCase().indexOf(pc.toUpperCase())===-1) ? addr+', '+pc : addr; }
                var pickup = withPc(pu.value, 'b-pickup-pc'), dest = withPc(dp.value, 'b-dropoff-pc');
                function v(id){ return (document.getElementById(id) || {}).value || ''; }
                function n(id){ return parseInt(v(id), 10) || 0; }
                function on(id){ var el = document.getElementById(id); return !!(el && el.checked); }
                // EVERY choice that changes the price goes to the server, which prices the
                // whole trip with the same engine store() uses — no maths in the browser.
                var body = {
                    pickup: pickup, destination: dest, pickup_at: v('b-when'),
                    journey_type: jt, return_pickup_at: jt === 'return' ? v('b-return') : '',
                    return_pickup: jt === 'return' ? v('b-return-pickup').trim() : '',
                    return_destination: jt === 'return' ? v('b-return-dropoff').trim() : '',
                    child_seats: n('b-child_seats'), booster_seats: n('b-booster_seats'), infant_seats: n('b-infant_seats'),
                    stops: window.__cetCountStops ? window.__cetCountStops() : 0,
                    return_stops: (jt === 'return' && window.__cetCountRetStops) ? window.__cetCountRetStops() : null,
                    ribbons: on('b-ribbons') ? 1 : 0, wheelchair: on('b-wheelchair') ? 1 : 0,
                    vat_invoice: priceVatOn() ? 1 : 0, voucher: v('b-voucher').trim()
                };
                var key = JSON.stringify(body);
                if (key === pricesFor && Object.keys(priceById).length) { renderPrices(); reportHeight(); return; }
                if (key === pricesInFlight) return;
                pricesInFlight = key;
                form.querySelectorAll('.cet-veh [data-price]').forEach(function (el) { el.textContent = '…'; });
                fetch('{{ route('widget.prices') }}', {
                    method:'POST',
                    headers:{ 'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN':token },
                    body:key
                })
                .then(function (r) { return r.json(); })
                .then(function (d) {
                    if (pricesInFlight === key) pricesInFlight = '';
                    pricesFor = key; priceById = {};
                    (d.options || []).forEach(function (o) { priceById[o.id] = o; });
                    renderPrices();
                    // Refresh the selected card's summary price + the total band.
                    var sel = form.querySelector('.cet-veh.sel'); if (sel) selectCard(sel);
                    if (typeof fillSummary === 'function') fillSummary();
                    reportHeight();
                })
                .catch(function () {
                    pricesInFlight = '';
                    form.querySelectorAll('.cet-veh [data-price]').forEach(function (el) {
                        el.textContent = ''; el.classList.remove('poa');
                    });
                    reportHeight();
                });
            }

            form.addEventListener('submit', function (e) {
                if (!validateStep(3)) { e.preventDefault(); return; }
                // One click only: a second tap while we're booking would make a second booking.
                if (form.dataset.sent === '1') { e.preventDefault(); return; }
                form.dataset.sent = '1';
                var sb = document.getElementById('cet-submit');
                if (sb) { sb.disabled = true; sb.textContent = 'Booking… please wait'; sb.style.opacity = '.7'; }
            });
        })();
    </script>
@include('partials.picker-js')

{{-- ETO-style date & time picker: a month/year-dropdown calendar with a blue
     selected day and hour:minute dropdowns. Custom-built so it opens on click
     anywhere in the field on every device (the native picker can't inside an
     embed) and grows the iframe just enough to show the calendar. --}}
<style>
    .cet-dt { position:relative; }
    .cet-dt-field { width:100%; display:flex; align-items:center; justify-content:space-between; gap:8px;
        padding:9px 12px; border:1px solid var(--line); border-radius:10px; background:var(--cream);
        font-family:inherit; font-size:14.5px; color:var(--ink); cursor:pointer; text-align:left; }
    .cet-dt.open .cet-dt-field, .cet-dt-field:focus { outline:none; border-color:var(--gold);
        box-shadow:0 0 0 4px rgba(251,186,42,.18); }
    .cet-dt-field .ph { color:#9a9aa2; }
    .cet-dt-field svg { flex:0 0 auto; }
    .cet-field.bad .cet-dt-field { border-color:var(--err); background:#fdf3f3; }

    /* Rendered at <body> level (not inside the card) so the card's overflow:hidden
       can't clip it; positioned under the field in JS. Compact on every device. */
    .cet-cal { position:absolute; z-index:1000; display:none; width:290px; max-width:calc(100vw - 20px);
        background:#fff; border:1px solid var(--line); border-radius:12px; padding:9px;
        box-shadow:0 18px 50px -16px rgba(0,0,0,.42); }
    .cet-cal.show { display:block; }
    .cet-cal-head { display:flex; align-items:center; gap:6px; margin-bottom:7px; }
    .cet-cal-nav { flex:0 0 auto; width:30px; height:30px; border:1px solid var(--line); border-radius:8px;
        background:#fff; cursor:pointer; font-size:16px; line-height:1; color:#0b0b0c; display:grid; place-items:center; }
    .cet-cal-nav:hover { background:#f3f4f6; }
    .cet-cal-head select { flex:1 1 auto; min-width:0; padding:6px 6px; border:1px solid var(--line); border-radius:8px;
        background:#fff; font-family:inherit; font-size:13.5px; font-weight:600; color:#0b0b0c; }
    .cet-cal-grid { display:grid; grid-template-columns:repeat(7,1fr); gap:1px; }
    .cet-cal-wd { text-align:center; font-size:10.5px; font-weight:700; color:var(--muted-2); padding:3px 0; }
    .cet-cal-day { text-align:center; padding:6px 0; border-radius:7px; cursor:pointer; font-size:13px; color:#0b0b0c; }
    .cet-cal-day:hover { background:#eef2fb; }
    .cet-cal-day.muted { color:#cfcec8; }
    .cet-cal-day.muted:hover { background:transparent; }
    .cet-cal-day.off { color:#dedcd6; cursor:default; }
    .cet-cal-day.off:hover { background:transparent; }
    .cet-cal-day.sel, .cet-cal-day.sel:hover { background:#2f6fe4; color:#fff; font-weight:700; }
    .cet-cal-time { display:flex; align-items:center; justify-content:center; gap:7px; margin-top:8px;
        padding-top:8px; border-top:1px solid var(--line); }
    .cet-cal-time select { padding:6px 10px; border:1px solid var(--line); border-radius:8px; background:#fff;
        font-family:inherit; font-size:14px; font-weight:600; color:#0b0b0c; }
    .cet-cal-time .sep { font-weight:700; color:var(--muted); }
    .cet-cal-done { display:block; width:100%; margin-top:9px; padding:10px; border:0; border-radius:9px;
        background:var(--gold); color:#0b0b0c; font-family:inherit; font-size:14.5px; font-weight:800; cursor:pointer; }
    .cet-cal-done[disabled] { opacity:.45; cursor:default; }
    .cet-cal-hint { text-align:center; font-size:12px; color:var(--muted-2); margin-top:6px; }
</style>
<script defer>
(function () {
    var MONTHS = ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'];
    var WD = ['Mo','Tu','We','Th','Fr','Sa','Su'];
    var CAL_SVG = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#6a6a70" stroke-width="2" stroke-linecap="round"><rect x="3" y="4.5" width="18" height="17" rx="2.5"/><path d="M3 9h18M8 2.5v4M16 2.5v4"/></svg>';
    function pad(n) { return (n < 10 ? '0' : '') + n; }

    function build(el) {
        if (!el || el._cetCal) return; el._cetCal = true;
        var minAttr = el.getAttribute('min') || '';
        var minD = minAttr ? new Date(minAttr) : null;
        var minDay = minD && !isNaN(minD) ? new Date(minD.getFullYear(), minD.getMonth(), minD.getDate()) : null;
        var sel = el.value ? new Date(el.value) : null; if (sel && isNaN(sel)) sel = null;
        el.type = 'hidden';
        var widget = document.getElementById('cet-widget');
        function post(h) { try { parent.postMessage({ cetWidgetHeight: Math.ceil(h) }, '*'); } catch (e) {} }
        function normal() { if (widget) post(widget.offsetHeight + 24); }

        var dt = document.createElement('div'); dt.className = 'cet-dt';
        var field = document.createElement('button'); field.type = 'button'; field.className = 'cet-dt-field';
        var fieldText = document.createElement('span'); var icon = document.createElement('span'); icon.innerHTML = CAL_SVG;
        field.appendChild(fieldText); field.appendChild(icon);
        var cal = document.createElement('div'); cal.className = 'cet-cal';
        dt.appendChild(field); // the calendar is appended to <body> on open, not here
        el.parentNode.insertBefore(dt, el);

        var base = sel || minD || new Date();
        var viewY = base.getFullYear(), viewM = base.getMonth();

        var head = document.createElement('div'); head.className = 'cet-cal-head';
        var prev = document.createElement('button'); prev.type = 'button'; prev.className = 'cet-cal-nav'; prev.innerHTML = '&#8249;';
        var mSel = document.createElement('select'); MONTHS.forEach(function (m, i) { var o = document.createElement('option'); o.value = i; o.textContent = m; mSel.appendChild(o); });
        var ySel = document.createElement('select'); var y0 = (minD && !isNaN(minD) ? minD.getFullYear() : new Date().getFullYear());
        for (var y = y0; y <= y0 + 2; y++) { var o = document.createElement('option'); o.value = y; o.textContent = y; ySel.appendChild(o); }
        var next = document.createElement('button'); next.type = 'button'; next.className = 'cet-cal-nav'; next.innerHTML = '&#8250;';
        head.appendChild(prev); head.appendChild(mSel); head.appendChild(ySel); head.appendChild(next);

        var grid = document.createElement('div'); grid.className = 'cet-cal-grid';

        var timeRow = document.createElement('div'); timeRow.className = 'cet-cal-time';
        var hSel = document.createElement('select');
        (function () { var o = document.createElement('option'); o.value = ''; o.textContent = '--'; hSel.appendChild(o); })();
        for (var h = 0; h < 24; h++) { var oh = document.createElement('option'); oh.value = pad(h); oh.textContent = pad(h); hSel.appendChild(oh); }
        var sep = document.createElement('span'); sep.className = 'sep'; sep.textContent = ':';
        var mnSel = document.createElement('select');
        (function () { var o = document.createElement('option'); o.value = ''; o.textContent = '--'; mnSel.appendChild(o); })();
        for (var mn = 0; mn < 60; mn += 5) { var om = document.createElement('option'); om.value = pad(mn); om.textContent = pad(mn); mnSel.appendChild(om); }
        timeRow.appendChild(hSel); timeRow.appendChild(sep); timeRow.appendChild(mnSel);

        // Stays open until the customer presses Done (27 Nov 2026: it closed on the day tap,
        // and there was nothing to press after choosing the time).
        var hint = document.createElement('div'); hint.className = 'cet-cal-hint'; hint.textContent = 'Choose a day, then the time, then press Done.';
        var done = document.createElement('button'); done.type = 'button'; done.className = 'cet-cal-done'; done.textContent = 'Done ✓';
        cal.appendChild(head); cal.appendChild(grid); cal.appendChild(timeRow); cal.appendChild(hint); cal.appendChild(done);
        // Clicks inside the calendar never count as "outside" (a day tap redraws the grid,
        // so the tapped cell is gone by the time the page-level handler looks at it).
        cal.addEventListener('click', function (e) { e.stopPropagation(); });
        if (sel) { hSel.value = pad(sel.getHours()); mnSel.value = pad(Math.floor(sel.getMinutes() / 5) * 5); }

        function fit() { if (!widget) return; var b = cal.getBoundingClientRect().bottom + (window.pageYOffset || 0); post(Math.max(widget.offsetHeight, b) + 20); }
        function position() {
            var r = field.getBoundingClientRect();
            var w = cal.offsetWidth || 290;
            var left = r.left + (window.pageXOffset || 0);
            var maxLeft = (document.documentElement.clientWidth || 360) - w - 10;
            if (left > maxLeft) left = Math.max(10, maxLeft);
            cal.style.top = (r.bottom + (window.pageYOffset || 0) + 6) + 'px';
            cal.style.left = left + 'px';
        }
        // No time is assumed (27 Nov 2026: a day tap defaulted to 00:00, easy to miss).
        function timeSet() { return hSel.value !== '' && mnSel.value !== ''; }
        function label() {
            if (!sel) { fieldText.innerHTML = '<span class="ph">Choose date &amp; time</span>'; return; }
            fieldText.textContent = sel.toLocaleDateString('en-GB', { weekday: 'short', day: '2-digit', month: 'short', year: 'numeric' }) + ' · ' + (hSel.value || '--') + ':' + (mnSel.value || '--');
        }
        function commit() {
            el.value = (sel && timeSet()) ? (sel.getFullYear() + '-' + pad(sel.getMonth() + 1) + '-' + pad(sel.getDate()) + 'T' + hSel.value + ':' + mnSel.value) : '';
            el.dispatchEvent(new Event('change')); label();
        }
        function render() {
            mSel.value = viewM; ySel.value = viewY;
            grid.innerHTML = '';
            WD.forEach(function (w) { var c = document.createElement('div'); c.className = 'cet-cal-wd'; c.textContent = w; grid.appendChild(c); });
            var first = new Date(viewY, viewM, 1);
            var startCol = (first.getDay() + 6) % 7; // Monday-first
            var start = new Date(viewY, viewM, 1 - startCol);
            for (var i = 0; i < 42; i++) {
                var d = new Date(start.getFullYear(), start.getMonth(), start.getDate() + i);
                var c = document.createElement('div'); c.className = 'cet-cal-day'; c.textContent = d.getDate();
                if (d.getMonth() !== viewM) c.classList.add('muted');
                var dayOnly = new Date(d.getFullYear(), d.getMonth(), d.getDate());
                var off = minDay && dayOnly < minDay;
                if (off) c.classList.add('off');
                if (sel && d.getFullYear() === sel.getFullYear() && d.getMonth() === sel.getMonth() && d.getDate() === sel.getDate()) c.classList.add('sel');
                if (!off) { (function (dd) { c.addEventListener('click', function () { pickDay(dd); }); })(d); }
                grid.appendChild(c);
            }
        }
        function pickDay(d) {
            sel = new Date(d.getFullYear(), d.getMonth(), d.getDate(), parseInt(hSel.value || '0', 10), parseInt(mnSel.value || '0', 10));
            render(); commit(); syncDone();
            hint.textContent = timeSet() ? 'Press Done, or change the time.' : 'Now choose the time (hour and minutes), then press Done.';
            try { hSel.focus(); } catch (e) {}
        }
        function syncDone() { done.disabled = !(sel && timeSet()); }
        done.addEventListener('click', function () { if (!sel || !timeSet()) return; commit(); close(); try { field.focus(); } catch (e) {} });
        function open() {
            closeAll();
            document.body.appendChild(cal); cal.classList.add('show'); dt.classList.add('open');
            render(); position(); syncDone();
            hint.textContent = sel ? 'Change the day or time, then press Done.' : 'Choose a day, then the time, then press Done.';
            setTimeout(function () { position(); fit(); }, 0);
        }
        function close() {
            cal.classList.remove('show'); dt.classList.remove('open');
            if (cal.parentNode) cal.parentNode.removeChild(cal);
            normal();
        }

        field.addEventListener('click', function (e) { e.preventDefault(); e.stopPropagation(); dt.classList.contains('open') ? close() : open(); });
        prev.addEventListener('click', function () { viewM--; if (viewM < 0) { viewM = 11; viewY--; } render(); setTimeout(fit, 0); });
        next.addEventListener('click', function () { viewM++; if (viewM > 11) { viewM = 0; viewY++; } render(); setTimeout(fit, 0); });
        mSel.addEventListener('change', function () { viewM = parseInt(mSel.value, 10); render(); });
        ySel.addEventListener('change', function () { viewY = parseInt(ySel.value, 10); render(); });
        function timeChanged(e) {
            // An hour picked with the minutes still on "--" left the date blank, and the
            // customer was stopped with no idea why (28 Nov 2026). Fill :00 for them.
            if (e && e.target === hSel && hSel.value !== '' && mnSel.value === '') mnSel.value = '00';
            sel ? commit() : label(); syncDone();
            if (sel) hint.textContent = timeSet() ? 'Press Done.' : 'Choose the hour and the minutes, then press Done.';
        }
        hSel.addEventListener('change', timeChanged);
        mnSel.addEventListener('change', timeChanged);
        document.addEventListener('click', function (e) { if (dt.classList.contains('open') && !dt.contains(e.target) && !cal.contains(e.target)) close(); });

        // Keep the visible date in step when the form changes the value itself (the
        // landing time setting the pickup, a restored value, etc.). Before this the box
        // kept showing the old date while a different one was sent (24 Nov 2026).
        el.addEventListener('change', function () {
            var cur = (sel && timeSet()) ? (sel.getFullYear() + '-' + pad(sel.getMonth() + 1) + '-' + pad(sel.getDate()) + 'T' + hSel.value + ':' + mnSel.value) : '';
            if (el.value === cur) return;
            var d = el.value ? new Date(el.value) : null;
            if (d && isNaN(d)) return;
            sel = d;
            if (sel) { hSel.value = pad(sel.getHours()); mnSel.value = pad(Math.floor(sel.getMinutes() / 5) * 5); viewY = sel.getFullYear(); viewM = sel.getMonth(); }
            label();
        });

        label();
        if (sel) commit(); // seed the hidden value from the default
    }

    // Close every open calendar (only one open at a time).
    function closeAll() {
        Array.prototype.forEach.call(document.querySelectorAll('.cet-dt.open'), function (d) { d.classList.remove('open'); });
        Array.prototype.forEach.call(document.querySelectorAll('.cet-cal.show'), function (c) { c.classList.remove('show'); if (c.parentNode) c.parentNode.removeChild(c); });
    }

    function init() { ['b-when', 'b-return', 'b-flight-landing', 'b-ret-flight-landing'].forEach(function (id) { build(document.getElementById(id)); }); }
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', init);
    else init();
})();
</script>
</body>
</html>
