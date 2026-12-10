<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  .sf { --ink: #0f172a; --muted: #64748b; --line: #e2e8f0; --good: #059669; --bad: #dc2626; color: var(--ink); }
  .sf a { text-decoration: none; }
  .sf-hero {
    background: linear-gradient(135deg, #0b1f4d 0%, #1d4ed8 100%);
    border-radius: 1.25rem; padding: 1.5rem; color: #fff; margin-bottom: 1.25rem;
    box-shadow: 0 12px 30px rgba(29, 78, 216, .25);
  }
  .sf-hero h1 { font-size: 1.35rem; font-weight: 800; margin: 0; }
  .sf-hero .sub { color: rgba(255,255,255,.75); font-size: .9rem; }
  .sf-switch { display: inline-flex; align-items: center; gap: .25rem; background: rgba(255,255,255,.12); border-radius: 999px; padding: .25rem; }
  .sf-switch a, .sf-switch span { color: #fff; padding: .35rem .8rem; border-radius: 999px; font-weight: 600; font-size: .9rem; }
  .sf-switch a:hover { background: rgba(255,255,255,.15); }
  .sf-switch .now { background: #fff; color: #1d4ed8; }
  .sf-stat { background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.18); border-radius: 1rem; padding: 1rem 1.1rem; height: 100%; }
  .sf-stat .lbl { font-size: .85rem; color: rgba(255,255,255,.8); display: flex; align-items: center; gap: .4rem; }
  .sf-stat .val { font-size: 1.9rem; font-weight: 800; letter-spacing: -.02em; white-space: nowrap; }
  .sf-stat .val small { font-size: .5em; font-weight: 700; opacity: .7; margin-right: .2rem; }
  .sf-stat.result { background: #fff; color: var(--ink); }
  .sf-stat.result .lbl { color: var(--muted); }
  .sf-chip { display: inline-flex; align-items: center; gap: .35rem; background: rgba(255,255,255,.14); border-radius: 999px; padding: .3rem .75rem; font-size: .85rem; }

  .sf-card { background: #fff; border: 1px solid var(--line); border-radius: 1.1rem; padding: 1.25rem; height: 100%; box-shadow: 0 4px 14px rgba(15,23,42,.04); }
  .sf-card h2 { font-size: 1.05rem; font-weight: 800; margin: 0 0 .9rem; display: flex; align-items: center; gap: .5rem; }
  .sf-icon { width: 34px; height: 34px; border-radius: .6rem; display: inline-flex; align-items: center; justify-content: center; font-size: 1.05rem; }
  .sf-big { font-size: 2rem; font-weight: 800; letter-spacing: -.02em; white-space: nowrap; }
  .sf-big small { font-size: .5em; color: var(--muted); font-weight: 700; margin-right: .2rem; }
  .sf-muted { color: var(--muted); font-size: .88rem; }
  .sf-list { list-style: none; padding: 0; margin: 0; }
  .sf-list li { display: flex; align-items: flex-start; gap: .65rem; padding: .6rem 0; border-top: 1px solid var(--line); }
  .sf-list li:first-child { border-top: 0; padding-top: 0; }
  .sf-list .amt { margin-left: auto; font-weight: 700; white-space: nowrap; }
  .sf-bar { height: 10px; background: #f1f5f9; border-radius: 999px; overflow: hidden; }
  .sf-bar > div { height: 100%; border-radius: 999px; }

  .sf-car { position: relative; overflow: hidden; }
  .sf-car::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 5px; background: var(--car); }
  .sf-car .plate { font-size: 1.25rem; font-weight: 800; }
  .sf-car .row-stat { display: flex; justify-content: space-between; padding: .35rem 0; font-size: .95rem; }
  .sf-car .row-stat b { white-space: nowrap; }
  .sf-pill { display: inline-flex; align-items: center; gap: .3rem; border-radius: 999px; padding: .2rem .65rem; font-size: .8rem; font-weight: 700; }
  .sf-good { color: var(--good); } .sf-bad { color: var(--bad); }
  .sf-pill.sf-good { background: #dcfce7; } .sf-pill.sf-bad { background: #fee2e2; }
  .sf-links { display: flex; flex-wrap: wrap; gap: .5rem; }
  .sf-links a { display: inline-flex; align-items: center; gap: .4rem; background: #fff; border: 1px solid var(--line); border-radius: 999px; padding: .45rem .9rem; color: #334155; font-weight: 600; font-size: .88rem; box-shadow: 0 2px 6px rgba(15,23,42,.04); }
  .sf-links a:hover { border-color: #1d4ed8; color: #1d4ed8; }
  .sf-section { font-size: 1.05rem; font-weight: 800; margin: 1.5rem 0 .75rem; }
</style>
