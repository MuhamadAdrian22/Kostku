@import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap');

/* Warna */
:root{--ink:#171a33;--muted:#5d6280;--green:#4f46e5;--green2:#3730a3;--mint:#eeedff;--bg:#f6f6fc;--line:#e4e4f2;--white:#fff;--shadow:0 18px 44px rgba(49,46,129,.14)}
body,h1,h2,h3,.brand,button,input,select,textarea{font-family:'Plus Jakarta Sans',system-ui,sans-serif!important}

/* Navbar */
.topbar{flex-direction:row;align-items:center;flex-wrap:wrap}
.tools{display:flex;gap:8px;order:3;margin-left:14px}
#menu{margin-left:auto}
.iconbtn{width:40px;height:40px;border:1px solid var(--line);border-radius:12px;background:var(--white);color:var(--ink);cursor:pointer}
#btnMenu{display:none}
.navlink{padding:7px 12px;border-radius:30px}
.navlink.on{background:var(--mint);color:var(--green)!important}

/* Beranda */
.hero{background:linear-gradient(135deg,#1e1b4b,#4f46e5 65%,#7c3aed);padding:48px 40px 30px}
.hero .eyebrow{color:#fcd34d}.hero-copy p{color:#e0e0ff}
.herostats{display:flex;flex-wrap:wrap;gap:12px;margin-top:20px}
.herostats div{display:grid;padding:12px 20px;border-radius:14px;background:rgba(255,255,255,.13)}
.herostats b{font-size:22px;color:#fcd34d}.herostats span{font-size:12px}
.search{grid-template-columns:2fr 1fr 1fr auto auto;background:var(--white);align-items:center}
.search .check{display:flex;gap:6px;align-items:center;color:var(--ink);font-size:13px;font-weight:700}
.search .check input{width:auto}
.filters{margin:24px 0 18px}
.card{border-radius:24px}

/* Mode gelap */
[data-theme=dark]{--ink:#ececfb;--muted:#a7a9c6;--bg:#0f1020;--line:#2e3052;--white:#191a30;--mint:#282a52;--shadow:0 18px 44px rgba(0,0,0,.45)}
[data-theme=dark] :is(.topbar,.card,.panel,.empty,footer,.stats>div,.ostats>div,.prop,.svy,.detailhero,.pcard,.formbar,.tab:not(.on),.chip span,.seg span,.stepper,.moneyfield,.search,input,select,textarea,dialog.confirm){background:var(--white);color:var(--ink);border-color:var(--line)}
[data-theme=dark] :is(.todo,.uploadbox,.dangerzone,.gallery figure){background:#22233f;border-color:var(--line)}
[data-theme=dark] a:not(.btn):not(.tab),[data-theme=dark] .cardbottom strong{color:#a5b4fc}

@media(max-width:850px){.search{grid-template-columns:1fr 1fr}}
@media(max-width:700px){
  .topbar{flex-direction:row;align-items:center}
  .tools{order:0;margin-left:auto}
  #btnMenu{display:block}
  #menu{display:none;width:100%;margin:0;flex-direction:column;align-items:stretch}
  #menu.open{display:flex}
  .hero{padding:30px 20px 22px}
  .search{grid-template-columns:1fr}
}
