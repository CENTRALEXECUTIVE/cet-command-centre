    <style>
        :root {
            --gold:#FBBA2A; --gold-deep:#E9A413;
            --ink:#0b0b0c; --paper:#ffffff; --cream:#fbfaf6;
            --line:#e9e7e0; --muted:#6a6a70; --muted-2:#74747c;
            --ok:#1f8b4c; --err:#c02626;
            --shadow:0 24px 60px -24px rgba(0,0,0,.45), 0 8px 24px -12px rgba(0,0,0,.25);
            --radius:16px;
        }
        * { box-sizing:border-box; }
        [hidden] { display:none !important; }
        html, body { margin:0; }
        body {
            font-family:"Inter",-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;
            color:var(--ink); background:transparent; line-height:1.45; -webkit-font-smoothing:antialiased;
        }
        html.standalone body {
            background:
                radial-gradient(1200px 500px at 50% -10%, rgba(251,186,42,.18), transparent 60%),
                linear-gradient(180deg, #0b0b0c 0%, #121216 55%, #0b0b0c 100%);
            min-height:100vh; padding:32px 16px 44px;
        }

        .cet-widget { max-width:600px; margin:0 auto; background:var(--paper);
            border:1px solid var(--line); border-radius:var(--radius); box-shadow:var(--shadow); overflow:hidden; }

        .cet-hero {
            background:radial-gradient(600px 200px at 12% -40%, rgba(251,186,42,.30), transparent 60%),
                linear-gradient(135deg, #17171a 0%, #0b0b0c 100%);
            color:#fff; padding:18px 22px 20px; position:relative;
        }
        .cet-hero::after { content:""; position:absolute; left:0; right:0; bottom:0; height:3px;
            background:linear-gradient(90deg, var(--gold), var(--gold-deep)); }
        .cet-top { display:flex; align-items:center; justify-content:space-between; gap:10px; }
        .cet-brand { display:flex; align-items:center; gap:10px; }
        .cet-mark { width:32px; height:32px; border-radius:9px; background:var(--gold); color:#0b0b0c;
            font-family:Georgia,serif; font-weight:800; font-size:21px; display:grid; place-items:center; flex:0 0 auto; }
        .cet-brand .name { font-weight:800; letter-spacing:1.4px; font-size:14px; line-height:1.1; }
        .cet-brand .name span { color:var(--gold); }
        .cet-logout { background:rgba(255,255,255,.12); border:1px solid rgba(255,255,255,.18); color:#fff;
            border-radius:999px; padding:6px 14px; font-size:12.5px; font-weight:700; cursor:pointer; font-family:inherit; }
        .cet-logout:hover { background:rgba(255,255,255,.2); }
        .cet-hero h1 { margin:14px 0 2px; font-size:21px; font-weight:800; letter-spacing:-.3px; }
        .cet-hero p { margin:0; color:#c9c8c3; font-size:13px; }

        .cet-body { padding:18px 22px 20px; }

        .cet-field { margin-bottom:12px; }
        .cet-field label { display:block; font-size:11px; font-weight:700; color:var(--muted); margin-bottom:6px; text-transform:uppercase; letter-spacing:.6px; }
        .cet-field input, .cet-field select, .cet-field textarea {
            width:100%; padding:13px 14px; border:1px solid var(--line); border-radius:12px; font-size:15px;
            background:var(--cream); color:var(--ink); font-family:inherit; transition:border-color .12s, box-shadow .12s, background .12s;
        }
        .cet-field input::placeholder, .cet-field textarea::placeholder { color:var(--muted-2); }
        .cet-field input:focus, .cet-field select:focus, .cet-field textarea:focus {
            outline:none; border-color:var(--gold); background:#fff; box-shadow:0 0 0 4px rgba(251,186,42,.18);
        }

        .cet-btn {
            width:100%; padding:14px; border:0; border-radius:13px; cursor:pointer;
            background:linear-gradient(180deg, var(--gold), var(--gold-deep)); color:#0b0b0c; font-weight:800; font-size:15px;
            box-shadow:0 10px 22px -10px rgba(233,164,19,.7); transition:transform .08s, box-shadow .12s; font-family:inherit; letter-spacing:.2px;
        }
        .cet-btn:hover { transform:translateY(-1px); }
        .cet-link { background:none; border:0; color:var(--muted); text-decoration:underline; cursor:pointer; font-size:13px; padding:0; font-family:inherit; }
        a { color:var(--gold-deep); }

        .cet-alert { padding:11px 14px; border-radius:12px; font-size:14px; margin-bottom:14px; font-weight:600; }
        .cet-ok { background:rgba(31,139,76,.10); color:var(--ok); border:1px solid rgba(31,139,76,.25); }
        .cet-bad { background:rgba(192,38,38,.08); color:var(--err); border:1px solid rgba(192,38,38,.25); }

        .cet-tabs { display:flex; gap:8px; margin-bottom:16px; }
        .cet-tabs button { flex:1; padding:11px; border:1px solid var(--line); border-radius:12px; background:var(--cream); font-weight:700; font-size:13px; cursor:pointer; color:var(--muted); font-family:inherit; transition:.12s; }
        .cet-tabs button.on { border-color:var(--gold); background:#fff; color:var(--ink); box-shadow:0 0 0 4px rgba(251,186,42,.16); }
        .cet-forgot { display:block; text-align:right; margin-top:-4px; }

        .cet-job { border:1px solid var(--line); border-left:4px solid var(--gold); border-radius:13px; padding:14px 16px; margin-bottom:12px; background:#fff; }
        .cet-job h3 { margin:0 0 2px; font-size:15.5px; font-weight:800; }
        .cet-badge { display:inline-block; font-size:11px; font-weight:800; padding:3px 10px; border-radius:999px; background:rgba(251,186,42,.18); color:#8a6400; letter-spacing:.3px; }
        .cet-muted { color:var(--muted); font-size:13px; }
        .cet-row { display:flex; justify-content:space-between; gap:8px; flex-wrap:wrap; align-items:center; }
        details.cet-manage { margin-top:10px; border-top:1px dashed var(--line); padding-top:8px; }
        details.cet-manage summary { cursor:pointer; font-size:13px; font-weight:700; color:var(--gold-deep); }
        .cet-foot { text-align:center; color:var(--muted-2); font-size:12px; margin-top:14px; }
        .cet-sub { border:1px solid var(--line); border-radius:13px; padding:14px 16px; margin-top:16px; background:var(--cream); }
        .cet-sub h4 { margin:0 0 8px; font-size:14px; }
    </style>
