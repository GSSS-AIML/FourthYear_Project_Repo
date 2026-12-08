<?php
require_once __DIR__.'/config.php';
try {
    $pdo=db();
    $S=['students'=>$pdo->query("SELECT COUNT(*) FROM student")->fetchColumn(),
        'drives'  =>$pdo->query("SELECT COUNT(*) FROM placement_opportunity")->fetchColumn(),
        'eligible'=>$pdo->query("SELECT COUNT(DISTINCT student_id) FROM eligibility_result WHERE eligible=1")->fetchColumn(),
        'interested'=>0]; // student_interest table not yet created
    $dbOk=true;
} catch(Throwable $e){ $S=['students'=>0,'drives'=>0,'eligible'=>0,'interested'=>0]; $dbOk=false; }
$hr=date('H'); $greet=$hr<12?'Good Morning':($hr<17?'Good Afternoon':'Good Evening');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Placement AI — <?=COLLEGE?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
/* ─── RESET ─────────────────────────────────────────────────────────────── */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html{scroll-behavior:smooth;-webkit-font-smoothing:antialiased}
body{font-family:'Inter',system-ui,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;overflow-x:hidden}
a{text-decoration:none;color:inherit}
input,select,textarea,button{font-family:inherit}
::-webkit-scrollbar{width:4px;height:4px}
::-webkit-scrollbar-track{background:rgba(0,0,0,.05)}
::-webkit-scrollbar-thumb{background:rgba(180,50,120,.25);border-radius:9px}
::-webkit-scrollbar-thumb:hover{background:rgba(180,50,120,.45)}

/* ─── TOKENS ─────────────────────────────────────────────────────────────── */
:root{
  --bg:       #fdf0f5;
  --surface:  rgba(255,255,255,.82);
  --surface2: rgba(255,255,255,.72);
  --surface3: rgba(255,255,255,.55);
  --border:   rgba(200,60,130,.12);
  --border2:  rgba(200,60,130,.22);
  --text:     #1a0a14;
  --text2:    #6b3050;
  --text3:    #b07090;
  --violet:   #c0155a;
  --violet2:  #a0104a;
  --blue:     #7c3aed;
  --cyan:     #0ea5e9;
  --green:    #059669;
  --red:      #e11d48;
  --amber:    #d97706;
  --pink:     #db2777;
  --r:        12px;
  --r2:       8px;
  --ease:     .18s cubic-bezier(.4,0,.2,1);
}

/* ─── LAYOUT ─────────────────────────────────────────────────────────────── */
.layout{
  display:flex;min-height:100vh;
  position:relative;
}
.layout::before{
  content:'';position:fixed;inset:0;z-index:0;pointer-events:none;
  background:
    linear-gradient(135deg, #fff5f8 0%, #fce7f0 25%, #f9d0e3 45%, #f0a8cc 65%, #e06aaa 80%, #c8368a 100%);
}
.layout::after{
  content:'';position:fixed;inset:0;z-index:0;pointer-events:none;
  background-image:
    linear-gradient(rgba(255,255,255,.08) 1px, transparent 1px),
    linear-gradient(90deg, rgba(255,255,255,.08) 1px, transparent 1px);
  background-size:48px 48px;
  opacity:.6;
}

/* ─── SIDEBAR ────────────────────────────────────────────────────────────── */
.sidebar{
  width:232px;flex-shrink:0;height:100vh;position:sticky;top:0;
  background:rgba(255,255,255,.82);
  backdrop-filter:blur(24px) saturate(160%);
  border-right:1px solid rgba(192,21,90,.15);
  display:flex;flex-direction:column;overflow-y:auto;z-index:50;
}
.sb-logo{padding:20px 16px 16px;border-bottom:1px solid rgba(192,21,90,.1)}
.sb-logo-row{display:flex;align-items:center;gap:10px;margin-bottom:12px}
.sb-icon{
  width:36px;height:36px;border-radius:10px;
  background:linear-gradient(135deg,#c0155a,#e0568a);
  display:flex;align-items:center;justify-content:center;font-size:17px;flex-shrink:0;
  box-shadow:0 0 18px rgba(37,99,235,.45);
}
.sb-name{font-size:14px;font-weight:700;color:var(--text)}
.sb-sub{font-size:10px;color:var(--text3);margin-top:1px;line-height:1.4}
.sb-status{display:flex;align-items:center;gap:7px;padding:6px 10px;background:rgba(192,21,90,.07);border:1px solid rgba(192,21,90,.14);border-radius:6px;font-size:11px;color:var(--text2)}
.pulse{width:6px;height:6px;border-radius:50%;flex-shrink:0}
.pulse.on{background:var(--green);box-shadow:0 0 6px var(--green);animation:ping 2s infinite}
.pulse.off{background:var(--red)}
@keyframes ping{0%,100%{opacity:1}50%{opacity:.4}}

.sb-nav{flex:1;padding:12px 8px;overflow-y:auto}
.sb-section{font-size:9.5px;font-weight:700;text-transform:uppercase;letter-spacing:1.2px;color:var(--text3);padding:10px 8px 5px}
.sb-item{
  display:flex;align-items:center;gap:8px;width:100%;padding:8px 10px;
  border-radius:var(--r2);border:none;background:none;cursor:pointer;
  color:var(--text2);font-size:13px;font-weight:500;text-align:left;
  transition:var(--ease);position:relative;
}
.sb-item:hover{background:rgba(192,21,90,.07);color:var(--text)}
.sb-item.active{
  background:rgba(192,21,90,.12);color:#c0155a;
  border:1px solid rgba(192,21,90,.22);
}
.sb-item.active::before{
  content:'';position:absolute;left:0;top:25%;height:50%;width:2px;
  background:var(--blue);border-radius:0 2px 2px 0;
}
.sb-ic{font-size:14px;width:18px;text-align:center;flex-shrink:0}
.sb-badge{margin-left:auto;font-size:9px;font-weight:700;padding:2px 6px;border-radius:99px;background:linear-gradient(135deg,#c0155a,#e0568a);color:#fff}
.sb-foot{padding:12px 14px;border-top:1px solid rgba(192,21,90,.1);font-size:10px;color:var(--text3);text-align:center}

/* ─── MAIN ───────────────────────────────────────────────────────────────── */
.main{flex:1;display:flex;flex-direction:column;min-width:0;position:relative;z-index:1}

/* ─── TOPBAR ─────────────────────────────────────────────────────────────── */
.topbar{
  height:52px;border-bottom:1px solid rgba(192,21,90,.14);
  background:rgba(255,255,255,.8);backdrop-filter:blur(16px);
  display:flex;align-items:center;justify-content:space-between;
  padding:0 24px;position:sticky;top:0;z-index:40;flex-shrink:0;
}
.tb-title{font-size:14px;font-weight:600;color:var(--text)}
.tb-right{display:flex;align-items:center;gap:8px}
.pill{display:inline-flex;align-items:center;gap:5px;padding:4px 11px;border-radius:99px;font-size:11px;font-weight:600;border:1px solid}
.pill-green{background:rgba(52,211,153,.1);color:#6ee7b7;border-color:rgba(52,211,153,.2)}
.pill-red{background:rgba(248,113,113,.1);color:#fca5a5;border-color:rgba(248,113,113,.2)}
.pill-blue{background:rgba(96,165,250,.1);color:#c0155a;border-color:rgba(96,165,250,.2)}
.pill-violet{background:rgba(129,140,248,.1);color:#a5b4fc;border-color:rgba(129,140,248,.2)}

/* ─── CONTENT ────────────────────────────────────────────────────────────── */
.content{flex:1;padding:24px;overflow-y:auto}
.page{display:none;animation:fadeIn .2s ease}
.page.active{display:block}
@keyframes fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}

/* ─── PAGE HEADER ────────────────────────────────────────────────────────── */
.ph{margin-bottom:20px}
.ph h1{font-size:22px;font-weight:800;letter-spacing:-.5px;color:var(--text)}
.ph p{font-size:13px;color:var(--text3);margin-top:4px}

/* ─── STATS GRID ─────────────────────────────────────────────────────────── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px;margin-bottom:20px}
.stat-card{
  background:rgba(255,255,255,.78);backdrop-filter:blur(16px);
  border:1px solid rgba(192,21,90,.14);border-radius:var(--r);
  padding:18px 20px;position:relative;overflow:hidden;transition:var(--ease);
}
.stat-card:hover{border-color:rgba(59,130,246,.32);transform:translateY(-1px);box-shadow:0 8px 24px rgba(0,0,0,.3)}
.stat-card::after{content:'';position:absolute;top:0;left:0;right:0;height:1px}
.stat-card.violet::after{background:linear-gradient(90deg,#818cf8,transparent)}
.stat-card.blue::after{background:linear-gradient(90deg,#60a5fa,transparent)}
.stat-card.cyan::after{background:linear-gradient(90deg,#38bdf8,transparent)}
.stat-card.green::after{background:linear-gradient(90deg,#34d399,transparent)}
.stat-card.pink::after{background:linear-gradient(90deg,#f472b6,transparent)}
.stat-card.amber::after{background:linear-gradient(90deg,#fbbf24,transparent)}
.stat-label{font-size:10.5px;font-weight:600;text-transform:uppercase;letter-spacing:.8px;color:var(--text3);margin-bottom:10px}
.stat-value{font-size:30px;font-weight:900;letter-spacing:-1px;color:var(--text)}
.stat-sub{font-size:11px;color:var(--text3);margin-top:6px}

/* ─── CARD ───────────────────────────────────────────────────────────────── */
.card{background:rgba(255,255,255,.78);backdrop-filter:blur(16px);border:1px solid rgba(192,21,90,.14);border-radius:var(--r);overflow:hidden;margin-bottom:16px}
.card-header{padding:14px 18px;border-bottom:1px solid rgba(192,21,90,.1);display:flex;align-items:center;justify-content:space-between}
.card-title{font-size:13px;font-weight:600;color:var(--text)}
.card-body{padding:0}

/* ─── WELCOME BANNER ─────────────────────────────────────────────────────── */
.welcome{
  background:rgba(255,255,255,.8);backdrop-filter:blur(20px);
  border:1px solid rgba(192,21,90,.2);border-radius:var(--r);
  padding:28px 28px 24px;margin-bottom:20px;position:relative;overflow:hidden;
}
.welcome::before{
  content:'';position:absolute;right:-80px;top:-80px;width:260px;height:260px;border-radius:50%;
  background:radial-gradient(circle,rgba(192,21,90,.15) 0%,transparent 70%);pointer-events:none;
}
.welcome::after{
  content:'';position:absolute;left:-60px;bottom:-60px;width:200px;height:200px;border-radius:50%;
  background:radial-gradient(circle,rgba(56,189,248,.1) 0%,transparent 70%);pointer-events:none;
}
.welcome-body{position:relative;z-index:1;display:flex;align-items:flex-start;justify-content:space-between;gap:20px;flex-wrap:wrap}
.welcome-left{}
.welcome-eyebrow{font-size:11px;font-weight:600;color:#60a5fa;text-transform:uppercase;letter-spacing:1px;margin-bottom:8px}
.welcome-h1{font-size:26px;font-weight:800;letter-spacing:-.6px;line-height:1.2;margin-bottom:10px;color:var(--text)}
.welcome-h1 span{background:linear-gradient(90deg,#60a5fa,#38bdf8);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.welcome-sub{font-size:13px;color:var(--text2);line-height:1.65;max-width:480px;margin-bottom:18px}
.welcome-actions{display:flex;gap:10px;flex-wrap:wrap}
.welcome-stats{display:flex;gap:12px;flex-shrink:0;align-items:flex-start}
.wstat{background:rgba(192,21,90,.07);border:1px solid rgba(192,21,90,.14);border-radius:var(--r2);padding:14px 18px;text-align:center;min-width:86px}
.wstat-n{font-size:26px;font-weight:900;letter-spacing:-.8px}
.wstat-n.v{color:#c0155a}
.wstat-n.b{color:#67e8f9}
.wstat-n.c{color:#6ee7b7}
.wstat-l{font-size:9.5px;text-transform:uppercase;letter-spacing:.8px;color:var(--text3);margin-top:3px;font-weight:600}

/* ─── BUTTONS ────────────────────────────────────────────────────────────── */
.btn{display:inline-flex;align-items:center;gap:6px;padding:8px 16px;border-radius:var(--r2);font-size:12.5px;font-weight:600;cursor:pointer;border:none;transition:var(--ease);text-decoration:none}
.btn-primary{background:linear-gradient(135deg,#c0155a,#e0568a);color:#fff;box-shadow:0 2px 10px rgba(192,21,90,.35)}
.btn-primary:hover{box-shadow:0 4px 18px rgba(192,21,90,.5);transform:translateY(-1px)}
.btn-secondary{background:rgba(192,21,90,.07);color:var(--text2);border:1px solid rgba(192,21,90,.15)}
.btn-secondary:hover{background:rgba(59,130,246,.14);color:var(--text)}
.btn-green{background:rgba(56,189,248,.1);color:#7dd3fc;border:1px solid rgba(56,189,248,.22)}
.btn-green:hover{background:rgba(56,189,248,.18)}
.btn-sm{padding:5px 12px;font-size:11.5px}

/* ─── DRIVE CARDS ────────────────────────────────────────────────────────── */
.drives-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:12px}
.drive-card{
  background:rgba(255,255,255,.75);backdrop-filter:blur(14px);
  border:1px solid rgba(192,21,90,.14);border-radius:var(--r);
  padding:16px 18px;cursor:pointer;transition:var(--ease);
}
.drive-card:hover{border-color:rgba(56,189,248,.35);transform:translateY(-2px);box-shadow:0 8px 28px rgba(0,0,0,.35)}
.drive-company{font-size:14.5px;font-weight:700;color:var(--text);margin-bottom:2px}
.drive-role{font-size:12px;color:var(--text3);margin-bottom:10px}
.drive-pkg{display:inline-flex;align-items:center;gap:5px;font-size:12px;font-weight:600;color:#7dd3fc;background:rgba(56,189,248,.08);border:1px solid rgba(56,189,248,.2);padding:4px 10px;border-radius:6px;margin-bottom:10px}
.drive-meta{display:flex;flex-wrap:wrap;gap:6px;margin-bottom:10px}
.drive-chip{font-size:10.5px;color:var(--text2);background:rgba(192,21,90,.07);border:1px solid rgba(192,21,90,.14);padding:3px 8px;border-radius:99px}
.ebar{height:2px;border-radius:99px;background:rgba(192,21,90,.1)}
.efill{height:100%;border-radius:99px;background:linear-gradient(90deg,#2563eb,#38bdf8);transition:width 1s}

/* ─── BADGE ──────────────────────────────────────────────────────────────── */
.badge{display:inline-flex;align-items:center;padding:2px 8px;border-radius:99px;font-size:10.5px;font-weight:600;border:1px solid}
.badge-violet{background:rgba(129,140,248,.12);color:#a5b4fc;border-color:rgba(129,140,248,.22)}
.badge-red{background:rgba(248,113,113,.1);color:#fca5a5;border-color:rgba(248,113,113,.2)}
.badge-green{background:rgba(56,189,248,.1);color:#7dd3fc;border-color:rgba(56,189,248,.22)}
.badge-blue{background:rgba(96,165,250,.1);color:#c0155a;border-color:rgba(96,165,250,.2)}
.badge-amber{background:rgba(251,191,36,.1);color:#fde68a;border-color:rgba(251,191,36,.2)}
.badge-cyan{background:rgba(56,189,248,.1);color:#7dd3fc;border-color:rgba(56,189,248,.2)}

/* ─── TABLE ──────────────────────────────────────────────────────────────── */
.table-wrap{overflow-x:auto}
table{width:100%;border-collapse:collapse;font-size:12.5px}
thead th{padding:10px 14px;text-align:left;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:.7px;color:var(--text3);background:rgba(192,21,90,.04);border-bottom:1px solid rgba(192,21,90,.1);white-space:nowrap}
tbody td{padding:11px 14px;border-bottom:1px solid rgba(192,21,90,.06);color:var(--text2);vertical-align:middle}
tbody tr:last-child td{border-bottom:none}
tbody tr:hover{background:rgba(192,21,90,.03)}
.cgpa-badge{display:inline-block;padding:2px 8px;border-radius:99px;font-size:11.5px;font-weight:700}
.cg-hi{background:rgba(5,150,105,.15);color:#064e3b}
.cg-md{background:rgba(245,158,11,.18);color:#1c1200}
.cg-lo{background:rgba(225,29,72,.12);color:#7f1d1d}
.rank-dot{display:inline-flex;align-items:center;justify-content:center;width:22px;height:22px;border-radius:50%;background:rgba(96,165,250,.12);color:#c0155a;font-size:10.5px;font-weight:700;border:1px solid rgba(96,165,250,.2)}

/* ─── INPUT / SELECT ─────────────────────────────────────────────────────── */
.inp{background:rgba(255,255,255,.8);border:1px solid rgba(192,21,90,.2);border-radius:var(--r2);padding:8px 12px;color:var(--text);font-size:12.5px;outline:none;transition:var(--ease)}
.inp:focus{border-color:rgba(192,21,90,.5);box-shadow:0 0 0 3px rgba(192,21,90,.1)}
.inp option{background:#fff5f8}

/* ─── TOOLBAR ────────────────────────────────────────────────────────────── */
.toolbar{display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:16px}

/* ─── AI SECTION ─────────────────────────────────────────────────────────── */
.ai-banner{
  background:rgba(255,255,255,.8);backdrop-filter:blur(20px);
  border:1px solid rgba(192,21,90,.2);border-radius:var(--r);
  padding:22px 24px;margin-bottom:16px;position:relative;overflow:hidden;
}
.ai-banner::before{content:'';position:absolute;top:-40px;right:-40px;width:180px;height:180px;border-radius:50%;background:radial-gradient(circle,rgba(192,21,90,.12),transparent 70%);pointer-events:none}
.ai-banner::after{content:'';position:absolute;bottom:-30px;left:-30px;width:140px;height:140px;border-radius:50%;background:radial-gradient(circle,rgba(56,189,248,.1),transparent 70%);pointer-events:none}
.ai-banner h2{font-size:17px;font-weight:800;letter-spacing:-.3px;margin-bottom:6px;color:var(--text)}
.ai-banner h2 span{background:linear-gradient(90deg,#60a5fa,#38bdf8);-webkit-background-clip:text;-webkit-text-fill-color:transparent}
.ai-banner p{font-size:12.5px;color:var(--text2);line-height:1.65;max-width:600px}
.chips{display:flex;flex-wrap:wrap;gap:7px;margin-top:12px}
.chip{padding:5px 12px;border-radius:99px;font-size:11.5px;font-weight:500;background:rgba(192,21,90,.06);border:1px solid rgba(192,21,90,.14);color:var(--text2);cursor:pointer;transition:var(--ease)}
.chip:hover{background:rgba(37,99,235,.16);border-color:rgba(192,21,90,.3);color:#c0155a}

/* Prompt input */
.prompt-box{background:rgba(255,255,255,.8);backdrop-filter:blur(16px);border:1px solid rgba(192,21,90,.2);border-radius:var(--r);overflow:hidden;transition:border-color .2s,box-shadow .2s;margin-bottom:16px}
.prompt-box:focus-within{border-color:rgba(192,21,90,.5);box-shadow:0 0 0 3px rgba(192,21,90,.1)}
.prompt-row{display:flex;align-items:flex-end;gap:10px;padding:12px 16px}
.prompt-ta{flex:1;background:none;border:none;outline:none;color:var(--text);font-size:14px;font-family:inherit;resize:none;min-height:44px;max-height:140px;line-height:1.6}
.prompt-ta::placeholder{color:var(--text3)}
.prompt-send{flex-shrink:0;width:40px;height:40px;border-radius:10px;border:none;cursor:pointer;background:linear-gradient(135deg,#c0155a,#e0568a);color:#fff;display:flex;align-items:center;justify-content:center;transition:var(--ease);box-shadow:0 2px 10px rgba(192,21,90,.35)}
.prompt-send:hover{box-shadow:0 4px 16px rgba(192,21,90,.5);transform:scale(1.05)}
.prompt-send:disabled{opacity:.4;cursor:not-allowed;transform:none}
.prompt-footer{padding:7px 16px;border-top:1px solid rgba(192,21,90,.07);font-size:10.5px;color:var(--text3);display:flex;justify-content:space-between}
kbd{background:rgba(192,21,90,.07);border:1px solid rgba(192,21,90,.15);padding:1px 5px;border-radius:4px;font-size:10px;color:var(--text2)}

/* Result */
#ai-result{display:none}
.result-box{background:rgba(255,255,255,.8);backdrop-filter:blur(16px);border:1px solid rgba(192,21,90,.18);border-radius:var(--r);overflow:hidden}
.result-header{padding:12px 18px;border-bottom:1px solid rgba(192,21,90,.1);display:flex;align-items:center;gap:10px;background:rgba(192,21,90,.04)}
.result-icon{width:30px;height:30px;border-radius:9px;background:linear-gradient(135deg,#c0155a,#e0568a);display:flex;align-items:center;justify-content:center;font-size:14px;flex-shrink:0;box-shadow:0 2px 8px rgba(192,21,90,.35)}
.result-meta{flex:1}
.result-title{font-size:12.5px;font-weight:700;color:var(--text)}
.result-sub{font-size:10.5px;color:var(--text3);margin-top:1px}
.result-body{padding:18px}

/* Typing */
.typing{display:flex;gap:5px;align-items:center;padding:4px 0}
.typing span{width:7px;height:7px;border-radius:50%;background:var(--violet);animation:bounce 1.2s infinite both}
.typing span:nth-child(2){animation-delay:.15s}
.typing span:nth-child(3){animation-delay:.3s}
@keyframes bounce{0%,60%,100%{transform:translateY(0);opacity:.3}30%{transform:translateY(-6px);opacity:1}}

/* Elig summary */
.elig-row{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-bottom:16px}
.elig-box{background:var(--surface3);border:1px solid var(--border);border-radius:var(--r2);padding:12px;text-align:center}
.elig-num{font-size:24px;font-weight:900;letter-spacing:-.5px}
.elig-lbl{font-size:9.5px;color:var(--text3);margin-top:3px;text-transform:uppercase;letter-spacing:.6px;font-weight:600}
.elig-box.ok .elig-num{color:var(--green)}
.elig-box.no .elig-num{color:var(--red)}
.elig-box.all .elig-num{color:#c4b5fd}

/* Package row */
.pkg-item{display:flex;align-items:center;gap:12px;padding:12px 14px;background:var(--surface3);border:1px solid var(--border);border-radius:var(--r2);margin-bottom:8px;transition:var(--ease)}
.pkg-item:hover{border-color:var(--border2)}
.pkg-rank{font-size:18px;width:28px;flex-shrink:0;text-align:center}
.pkg-info{flex:1;min-width:0}
.pkg-company{font-weight:700;font-size:13.5px;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
.pkg-detail{font-size:11px;color:var(--text3);margin-top:2px}
.pkg-amount{background:rgba(34,197,94,.08);border:1px solid rgba(34,197,94,.18);color:#4ade80;font-weight:700;padding:5px 12px;border-radius:99px;font-size:11.5px;white-space:nowrap;flex-shrink:0}

/* Tabs */
.tab-row{display:flex;gap:3px;background:var(--surface3);border-radius:var(--r2);padding:3px;margin-bottom:14px;width:fit-content}
.tab-btn{padding:6px 16px;border-radius:6px;font-size:12.5px;font-weight:500;cursor:pointer;border:none;background:none;color:var(--text3);transition:var(--ease);font-family:inherit}
.tab-btn.active{background:var(--surface2);color:var(--text);box-shadow:0 1px 4px rgba(0,0,0,.3)}

/* History */
.hist-item{padding:9px 0;border-bottom:1px solid var(--border);display:flex;gap:9px;cursor:pointer;align-items:flex-start}
.hist-item:last-child{border:none}
.hist-item:hover .hist-text{color:var(--violet)}
.hist-ic{color:var(--violet);flex-shrink:0;margin-top:2px;font-size:12px}
.hist-text{font-size:12.5px;color:var(--text2);flex:1;line-height:1.5}
.hist-time{font-size:10px;color:var(--text3);white-space:nowrap}

/* Modal */
.modal-overlay{display:none;position:fixed;inset:0;background:rgba(0,0,0,.7);backdrop-filter:blur(6px);z-index:200;overflow-y:auto;padding:20px;align-items:flex-start;justify-content:center}
.modal-overlay.open{display:flex}
.modal-box{width:100%;max-width:900px;margin:40px auto;background:var(--surface);border:1px solid var(--border2);border-radius:16px;overflow:hidden;box-shadow:0 20px 60px rgba(0,0,0,.6)}
.modal-head{padding:18px 22px;border-bottom:1px solid var(--border);display:flex;align-items:center;justify-content:space-between}
.modal-title{font-size:15px;font-weight:700}
.modal-close{background:var(--surface2);border:1px solid var(--border);color:var(--text2);width:30px;height:30px;border-radius:var(--r2);cursor:pointer;font-size:15px;display:flex;align-items:center;justify-content:center;transition:var(--ease)}
.modal-close:hover{background:rgba(239,68,68,.1);color:var(--red);border-color:rgba(239,68,68,.2)}
.modal-body{padding:22px}

/* Upload drop zone */
.upload-drop{
  border:2px dashed var(--border2);border-radius:var(--r);padding:28px 20px;
  text-align:center;cursor:pointer;transition:var(--ease);background:var(--surface3);
}
.upload-drop:hover{border-color:var(--violet);background:rgba(139,92,246,.05)}
.upload-icon{font-size:32px;margin-bottom:8px}
.upload-label{font-size:13px;color:var(--text2);font-weight:500}
.enc-badge{display:inline-block;padding:3px 9px;border-radius:99px;font-size:11px;background:rgba(239,68,68,.1);color:#fca5a5;border:1px solid rgba(239,68,68,.2);margin:2px}
.ok-badge{display:inline-block;padding:3px 9px;border-radius:99px;font-size:11px;background:rgba(34,197,94,.1);color:#4ade80;border:1px solid rgba(34,197,94,.2);margin:2px}

/* Toast */
.toast{position:fixed;bottom:20px;right:20px;z-index:9999;background:var(--surface2);border:1px solid var(--border2);border-radius:var(--r2);padding:11px 18px;font-size:12.5px;color:var(--text);box-shadow:0 8px 24px rgba(0,0,0,.5);transform:translateY(60px);opacity:0;transition:all .3s cubic-bezier(.34,1.56,.64,1)}
.toast.show{transform:translateY(0);opacity:1}

/* Divider */
.divider{height:1px;background:var(--border);margin:16px 0}

/* Empty state */
.empty{text-align:center;padding:40px 20px;color:var(--text3)}
.empty-icon{font-size:36px;margin-bottom:10px;opacity:.4}
.empty p{font-size:13px}

/* Answer text */
.answer-text{font-size:13.5px;color:var(--text2);line-height:1.8;white-space:pre-wrap}

/* Settings info row */
.info-row{display:flex;padding:9px 0;border-bottom:1px solid var(--border)}
.info-row:last-child{border:none}
.info-label{font-size:12px;color:var(--text3);width:150px;flex-shrink:0}
.info-value{font-size:12px;color:var(--text2)}

/* Config page selected row */
tr.cfg-selected { background: rgba(192,21,90,.06) !important; }
tr.cfg-selected td { border-color: rgba(192,21,90,.15) !important; }

@media(max-width:860px){
  .sidebar{position:fixed;left:0;top:0;z-index:100;transform:translateX(-240px);transition:transform .25s}
  .sidebar.open{transform:translateX(0)}
  .main{margin-left:0}
  .elig-row{grid-template-columns:repeat(2,1fr)}
  .welcome-stats{display:none}
}
</style>
</head>
<body>
<div class="layout">

<!-- ═══════════════════ SIDEBAR ═══════════════════════════════════════════ -->
<aside class="sidebar" id="sidebar">
  <div class="sb-logo">
    <div class="sb-logo-row">
      <div class="sb-icon">🎓</div>
      <div>
        <div class="sb-name"><?=APP_NAME?></div>
        <div class="sb-sub"><?=COLLEGE?></div>
      </div>
    </div>
    <div class="sb-status">
      <span class="pulse <?=$dbOk?'on':'off'?>"></span>
      <span><?=$dbOk?'System Online':'Database Offline'?></span>
    </div>
  </div>

  <nav class="sb-nav">
    <div class="sb-section">Overview</div>
    <button class="sb-item active" onclick="goPage('dashboard',this)"><span class="sb-ic">◫</span>Dashboard</button>
    <button class="sb-item" onclick="goPage('ai',this)"><span class="sb-ic">◆</span>AI Assistant<span class="sb-badge">AI</span></button>

    <div class="sb-section">Placement</div>
    <button class="sb-item" onclick="goPage('drives',this)"><span class="sb-ic">◈</span>Drives &amp; Eligibility</button>
    <button class="sb-item" onclick="goPage('config',this)"><span class="sb-ic">⚙</span>Configuration</button>
    <button class="sb-item" onclick="goPage('placed',this)"><span class="sb-ic">🏆</span>Placed Students</button>
    <button class="sb-item" onclick="goPage('upload',this)"><span class="sb-ic">⬆</span>Upload Data</button>

  </nav>

  <div class="sb-foot">Placement AI v1.0 &nbsp;·&nbsp; <?=date('Y')?></div>
</aside>

<!-- ═══════════════════ MAIN ══════════════════════════════════════════════ -->
<div class="main">

  <!-- Topbar -->
  <header class="topbar">
    <div class="tb-title" id="page-title">Dashboard</div>
    <div class="tb-right">
      <button class="btn btn-secondary btn-sm" onclick="triggerPoll()">📬 Poll Inbox</button>
      <span class="pill <?=$dbOk?'pill-green':'pill-red'?>"><?=$dbOk?'● Connected':'● Offline'?></span>
      <span class="pill pill-violet">v1.0</span>
    </div>
  </header>

  <div class="content">

  <!-- ═══════════ DASHBOARD ════════════════════════════════════════════════ -->
  <div class="page active" id="page-dashboard">

    <!-- Welcome -->
    <div class="welcome">
      <div class="welcome-body">
        <div class="welcome-left">
          <div class="welcome-eyebrow">Placement Intelligence Platform</div>
          <h1 class="welcome-h1"><?=$greet?>, <span>Placement Cell</span></h1>
          
          <div class="welcome-actions">
            <button class="btn btn-primary" onclick="goPage('ai',document.querySelectorAll('.sb-item')[1])">✦ Open AI Assistant</button>
            <button class="btn btn-secondary" onclick="goPage('drives',document.querySelectorAll('.sb-item')[2])">View Drives →</button>
          </div>
        </div>
        <div class="welcome-stats">
          <div class="wstat"><div class="wstat-n v"><?=$S['students']?></div><div class="wstat-l">Students</div></div>
          <div class="wstat"><div class="wstat-n b"><?=$S['drives']?></div><div class="wstat-l">Drives</div></div>
          <div class="wstat"><div class="wstat-n c"><?=$S['eligible']?></div><div class="wstat-l">Eligible</div></div>
        </div>
      </div>
    </div>

    <!-- Stats -->
    <div class="stats-grid">
      <div class="stat-card violet">
        <div class="stat-label">Total Students</div>
        <div class="stat-value"><?=$S['students']?></div>
        <div class="stat-sub">Registered in system</div>
      </div>
      <div class="stat-card blue">
        <div class="stat-label">Placement Drives</div>
        <div class="stat-value"><?=$S['drives']?></div>
        <div class="stat-sub">Companies recruited</div>
      </div>
      
      <div class="stat-card cyan">
        <div class="stat-label">Placed</div>
        <?php
          try {
            $placedCount = $pdo->query("SELECT COUNT(DISTINCT student_id) FROM student_placement")->fetchColumn();
          } catch(Throwable $e) { $placedCount = 0; }
        ?>
        <div class="stat-value"><?=(int)$placedCount?></div>
        <div class="stat-sub">Students placed</div>
      </div>
    </div>

    <!-- Recent drives -->
    <div class="card">
      <div class="card-header">
        <div class="card-title">Recent Placement Drives</div>
        <button class="btn btn-secondary btn-sm" onclick="goPage('drives',document.querySelectorAll('.sb-item')[2])">View all →</button>
      </div>
      <div id="dash-drives" style="padding:16px">
        <div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>
      </div>
    </div>
  </div>

  <!-- ═══════════ AI ASSISTANT ═════════════════════════════════════════════ -->
  <div class="page" id="page-ai">
    <div class="ph">
      <h1>AI Assistant</h1>
      <p>Ask anything about students, drives, packages and eligibility in plain English</p>
    </div>

    <div class="ai-banner">
      <h2>✦ <span>Placement AI</span> — Natural Language Database</h2>
     

















    </div>

    <div class="prompt-box">
      <div class="prompt-row">
        <textarea class="prompt-ta" id="prompt-ta" rows="2"
          placeholder="Ask anything… format:columns name,batch,dept.. 
          eg:name usn mail batch fathermobile linkedin sgpa1 of 2028 aiml students"
          onkeydown="handleKey(event)" oninput="resizeTa(this)"></textarea>
        <button class="prompt-send" id="prompt-send" onclick="sendQuery()">
          <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="22" y1="2" x2="11" y2="13"/><polygon points="22 2 15 22 11 13 2 9 22 2"/></svg>
        </button>
      </div>
      <div class="prompt-footer">
        <span><kbd>Enter</kbd> send &nbsp;·&nbsp; <kbd>Shift+Enter</kbd> new line</span>
        <span id="char-count" style="color:var(--text3);font-size:10.5px"></span>
      </div>
    </div>

    <div id="ai-result">
      <div class="result-box">
        <div class="result-header">
          <div class="result-icon">✦</div>
          <div class="result-meta">
            <div class="result-title" id="r-title">Analyzing…</div>
            <div class="result-sub" id="r-sub">Querying database</div>
          </div>
          <button class="btn btn-secondary btn-sm" onclick="document.getElementById('ai-result').style.display='none'">✕ Close</button>
        </div>
        <div class="result-body" id="r-body">
          <div class="typing"><span></span><span></span><span></span></div>
        </div>
      </div>
    </div>

    <div id="history-wrap" style="margin-top:16px;display:none">
      <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--text3);margin-bottom:10px">Recent Queries</div>
      <div id="history-list"></div>
    </div>
  </div>

  <!-- ═══════════ DRIVES ════════════════════════════════════════════════════ -->
  <div class="page" id="page-drives">
    <div class="ph">
      <h1>Drives &amp; Eligibility</h1>
      <p>All placement companies — click any card to view eligible students and download Excel</p>
    </div>
    <div class="toolbar">
      <input class="inp" id="drive-search" placeholder="Search company…" style="width:200px" oninput="filterDrives()">
      <select class="inp" id="drive-type" onchange="filterDrives()">
        <option value="">All Types</option>
        <option value="MANDATORY">Mandatory</option>
        <option value="OPTIONAL">Optional</option>
      </select>
      <button class="btn btn-secondary btn-sm" onclick="loadDrives()">↻ Refresh</button>
    </div>
    <div id="drives-container">
      <div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>
    </div>
  </div>

  <!-- ═══════════ CONFIGURATION ════════════════════════════════════════════ -->
  <div class="page" id="page-config">
    <div class="ph">
      <h1>Configuration</h1>
      <p>Filter students by batch &amp; department, then update their contact and personal information</p>
    </div>

    <!-- Step 1 — Filters -->
    <div class="card" style="margin-bottom:16px">
      <div class="card-header">
        <div class="card-title">Step 1 — Select Batch &amp; Department</div>
        <span class="badge badge-violet" id="cfg-filter-badge">Select filters below</span>
      </div>
      <div class="card-body" style="padding:18px">
        <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
          <div style="flex:1;min-width:160px">
            <label style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.6px;display:block;margin-bottom:6px">Batch Year</label>
            <select class="inp" id="cfg-batch" style="width:100%" onchange="onCfgFilterChange()">
              <option value="">— Select Batch —</option>
            </select>
          </div>
          <div style="flex:1;min-width:160px">
            <label style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.6px;display:block;margin-bottom:6px">Department</label>
            <select class="inp" id="cfg-dept" style="width:100%" onchange="onCfgFilterChange()">
              <option value="">— Select Department —</option>
            </select>
          </div>
          <div>
            <button class="btn btn-primary" onclick="loadConfigStudents()" id="cfg-load-btn" disabled>Load Students →</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Step 2 — Student Selection -->
    <div class="card" style="margin-bottom:16px" id="cfg-student-card" style="display:none">
      <div class="card-header">
        <div class="card-title">Step 2 — Select Students</div>
        <div style="display:flex;gap:8px;align-items:center">
          <span class="badge badge-violet" id="cfg-sel-badge">0 selected</span>
          <input class="inp" id="cfg-search" placeholder="Search name / USN…" style="width:180px" oninput="filterCfgStudents()">
          <button class="btn btn-secondary btn-sm" onclick="selectAllCfg(true)">Select All</button>
          <button class="btn btn-secondary btn-sm" onclick="selectAllCfg(false)">Clear</button>
        </div>
      </div>
      <div class="card-body" id="cfg-student-table">
        <div class="empty"><div class="empty-icon">◷</div><p>Select filters above and click Load Students</p></div>
      </div>
    </div>

    <!-- Step 3 — Update Field -->
    <div class="card" id="cfg-update-card" style="display:none">
      <div class="card-header">
        <div class="card-title">Step 3 — Update Information</div>
      </div>
      <div class="card-body" style="padding:20px">
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:16px">
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.6px;display:block;margin-bottom:6px">Field to Update</label>
            <select class="inp" id="cfg-field" style="width:100%" onchange="onCfgFieldChange()">
              <option value="">— Select field —</option>
              <optgroup label="Contact">
                <option value="email">Email Address</option>
                <option value="mobile" data-sensitive="1">Mobile Number 🔒</option>
              </optgroup>
              <optgroup label="Father Details">
                <option value="FatherName">Father Name</option>
                <option value="FatherMobile" data-sensitive="1">Father Mobile 🔒</option>
                <option value="FatherEmailId" data-sensitive="1">Father Email 🔒</option>
              </optgroup>
              <optgroup label="Mother Details">
                <option value="MotherName">Mother Name</option>
                <option value="MotherMobile" data-sensitive="1">Mother Mobile 🔒</option>
                <option value="MotherEmailId" data-sensitive="1">Mother Email 🔒</option>
              </optgroup>
              <optgroup label="Academic">
                <option value="Section">Section</option>
                <option value="batch">Batch Year</option>
                <option value="dept">Department</option>
              </optgroup>
              <optgroup label="Personal">
                <option value="City">City</option>
                <option value="State">State</option>
                <option value="LinkedInlink">LinkedIn URL</option>
              </optgroup>
            </select>
          </div>
          <div>
            <label style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.6px;display:block;margin-bottom:6px">New Value</label>
            <input class="inp" type="text" id="cfg-value" placeholder="Enter new value…" style="width:100%">
          </div>
        </div>
        <div id="cfg-enc-note" style="display:none;padding:9px 14px;background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.22);border-radius:var(--r2);font-size:12.5px;color:#fca5a5;margin-bottom:14px">
          🔒 This is a sensitive field — it will be encrypted with AES-256-GCM before storage.
        </div>
        <div id="cfg-sel-summary" style="font-size:12.5px;color:var(--text3);margin-bottom:14px">
          No students selected yet.
        </div>
        <div style="display:flex;gap:10px;flex-wrap:wrap">
          <button class="btn btn-primary" onclick="doCfgBulkUpdate()" id="cfg-update-btn">💾 Update Selected Students</button>
          
        </div>
        <div id="cfg-update-result" style="margin-top:14px"></div>
      </div>
    </div>

    <!-- Individual Edit Panel -->
    <div id="cfg-individual-panel" style="display:none">
      <div class="card">
        <div class="card-header">
          <div class="card-title" id="cfg-ind-title">Edit Individual Student</div>
          <button class="btn btn-secondary btn-sm" onclick="closeCfgIndividual()">✕ Close</button>
        </div>
        <div class="card-body" style="padding:20px">
          <div id="cfg-ind-form"></div>
        </div>
      </div>
    </div>
  </div>

  <!-- ═══════════ PLACED STUDENTS ═════════════════════════════════════════ -->
  <div class="page" id="page-placed">
    <div class="ph">
      <h1>Placed Students</h1>
      <p>Students who have been placed, filtered by batch &amp; department — with photos and Excel export</p>
    </div>

    <!-- Filters -->
    <div class="card" style="margin-bottom:16px">
      <div class="card-header">
        <div class="card-title">Filter by Batch &amp; Department</div>
        <span class="badge badge-violet" id="placed-filter-badge">All placed students</span>
      </div>
      <div class="card-body" style="padding:18px">
        <div style="display:flex;gap:12px;align-items:flex-end;flex-wrap:wrap">
          <div style="flex:1;min-width:160px">
            <label style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.6px;display:block;margin-bottom:6px">Batch Year</label>
            <select class="inp" id="placed-batch" style="width:100%" onchange="onPlacedFilterChange()">
              <option value="">— All Batches —</option>
            </select>
          </div>
          <div style="flex:1;min-width:160px">
            <label style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.6px;display:block;margin-bottom:6px">Department</label>
            <select class="inp" id="placed-dept" style="width:100%" onchange="onPlacedFilterChange()">
              <option value="">— All Departments —</option>
            </select>
          </div>
          <div>
            <button class="btn btn-primary" onclick="loadPlacedStudents()">Load Placed Students →</button>
          </div>
        </div>
      </div>
    </div>

    <!-- Results -->
    <div class="card">
      <div class="card-header">
        <div class="card-title" id="placed-result-title">Placed Students</div>
        <div style="display:flex;gap:8px;align-items:center;flex-wrap:wrap">
          <span class="badge badge-green" id="placed-count-badge" style="display:none">0 placed</span>
          <input class="inp" id="placed-search" placeholder="Search name / USN / company…" style="width:240px" oninput="filterPlacedStudents()">
          <button class="btn btn-secondary btn-sm" onclick="exportPlacedExcel()" id="placed-export-btn" disabled>⬇ Export Excel</button>
        </div>
      </div>
      <div class="card-body" id="placed-table">
        <div class="empty"><div class="empty-icon">🏆</div><p>Loading placed students…</p></div>
      </div>
    </div>
  </div>

  <!-- ═══════════ REPORTS ═══════════════════════════════════════════════════ -->
  <div class="page" id="page-reports">
    <div class="ph">
      <h1>Excel Downloads</h1>
      <p>Download eligibility and interest reports for each placement drive</p>
    </div>
    <div id="reports-container">
      <div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>
    </div>
  </div>

  <!-- ═══════════ INTEREST ══════════════════════════════════════════════════ -->
  <div class="page" id="page-interest">
    <div class="ph">
      <h1>Interest Tracker</h1>
      <p>Student YES / NO responses for optional placement drives</p>
    </div>
    <div id="interest-container">
      <div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>
    </div>
  </div>

  <!-- ═══════════ SETTINGS ══════════════════════════════════════════════════ -->
  <div class="page" id="page-settings">
    <div class="ph">
      <h1>Settings &amp; Status</h1>
      <p>System health, API connectivity and configuration</p>
    </div>

    <div class="stats-grid" style="margin-bottom:20px">
      <div class="stat-card <?=$dbOk?'green':'amber'?>">
        <div class="stat-label">Database</div>
        <div class="stat-value" style="font-size:18px"><?=$dbOk?'Online':'Offline'?></div>
        <div class="stat-sub">MySQL port 3307</div>
      </div>
      <div class="stat-card violet">
        <div class="stat-label">FastAPI</div>
        <div class="stat-value" style="font-size:18px" id="api-status">Checking…</div>
        <div class="stat-sub">Port 8000</div>
      </div>
      <div class="stat-card blue">
        <div class="stat-label">PHP</div>
        <div class="stat-value" style="font-size:16px"><?=phpversion()?></div>
        <div class="stat-sub">ZipArchive: <?=class_exists('ZipArchive')?'✓ Enabled':'✗ Disabled'?></div>
      </div>
    </div>

    <div class="card">
      <div class="card-header"><div class="card-title">Configuration</div></div>
      <div class="card-body" style="padding:18px">
        <div class="info-row"><div class="info-label">API Base URL</div><div class="info-value"><?=API_BASE?></div></div>
        <div class="info-row"><div class="info-label">Database</div><div class="info-value"><?=DB_HOST?>:<?=DB_PORT?>/<?=DB_NAME?></div></div>
        <div class="info-row"><div class="info-label">College</div><div class="info-value"><?=COLLEGE?></div></div>
        <div class="info-row"><div class="info-label">App Mode</div><div class="info-value"><span id="app-mode">—</span></div></div>

        <div style="display:flex;gap:8px;margin-top:16px;flex-wrap:wrap">
          <button class="btn btn-primary btn-sm" onclick="checkHealth()">🔍 Check API Health</button>
          <button class="btn btn-secondary btn-sm" onclick="triggerPoll()">📬 Trigger Email Poll</button>
          <button class="btn btn-secondary btn-sm" onclick="triggerAlerts()">⏰ Check Deadline Alerts</button>
        </div>
        <div id="health-result" style="margin-top:14px"></div>
      </div>
    </div>
  </div>

  <!-- ═══════════ UPLOAD DATA ══════════════════════════════════════════════ -->
  <div class="page" id="page-upload">
    <div class="ph">
      <h1>Upload Student Data</h1>
      <p>Import students from Excel. Sensitive fields are automatically encrypted.</p>
    </div>

    <div style="display:grid;grid-template-columns:1fr 1fr;gap:16px;margin-bottom:20px">

      <!-- Full Upload -->
      <div class="card">
        <div class="card-header"><div class="card-title">📥 Full Upload</div></div>
        <div class="card-body" style="padding:20px">
          <p style="font-size:12.5px;color:var(--text3);margin-bottom:14px">
            Upload complete student data. Creates new records or overwrites existing ones by USN.<br>
            <strong style="color:var(--text2)">Required column:</strong> USN
          </p>
          <div id="full-drop" class="upload-drop" onclick="document.getElementById('full-file').click()"
               ondragover="ev.preventDefault()" ondrop="handleDrop(event,'full')">
            <div class="upload-icon">📊</div>
            <p class="upload-label">Click or drag Excel file here</p>
            <p style="font-size:11px;color:var(--text3)">Supported: .xlsx, .xls</p>
          </div>
          <input type="file" id="full-file" accept=".xlsx,.xls" style="display:none" onchange="previewUpload('full',this)">
          <div id="full-preview" style="margin-top:12px;display:none">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 12px;background:var(--surface3);border-radius:var(--r2);margin-bottom:12px">
              <span id="full-fname" style="font-size:12.5px;color:var(--text)"></span>
              <button class="btn btn-secondary btn-sm" onclick="clearUpload('full')">✕</button>
            </div>
            <div id="full-cols" style="margin-bottom:12px"></div>
            <button class="btn btn-primary" onclick="doUpload('full')">⬆ Upload &amp; Import</button>
          </div>
          <div id="full-result" style="margin-top:12px"></div>
        </div>
      </div>

      <!-- Partial Upload -->
      <div class="card">
        <div class="card-header"><div class="card-title">📝 Partial Upload</div></div>
        <div class="card-body" style="padding:20px">
          <p style="font-size:12.5px;color:var(--text3);margin-bottom:14px">
            Update specific columns for existing students. Only the columns in your Excel are updated.<br>
            <strong style="color:var(--text2)">Required column:</strong> USN + at least one data column
          </p>
          <div id="part-drop" class="upload-drop" onclick="document.getElementById('part-file').click()">
            <div class="upload-icon">📋</div>
            <p class="upload-label">Click or drag Excel file here</p>
            <p style="font-size:11px;color:var(--text3)">Only columns present in file are updated</p>
          </div>
          <input type="file" id="part-file" accept=".xlsx,.xls" style="display:none" onchange="previewUpload('part',this)">
          <div id="part-preview" style="margin-top:12px;display:none">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 12px;background:var(--surface3);border-radius:var(--r2);margin-bottom:12px">
              <span id="part-fname" style="font-size:12.5px;color:var(--text)"></span>
              <button class="btn btn-secondary btn-sm" onclick="clearUpload('part')">✕</button>
            </div>
            <div id="part-cols" style="margin-bottom:12px"></div>
            <button class="btn btn-primary" onclick="doUpload('part')">⬆ Upload &amp; Update</button>
          </div>
          <div id="part-result" style="margin-top:12px"></div>
        </div>
      </div>
    </div>

    <!-- Encryption info -->
    <div class="card">
      <div class="card-header"><div class="card-title">🔒 Encrypted Fields</div></div>
      <div class="card-body" style="padding:16px 20px">
        <p style="font-size:12.5px;color:var(--text2);margin-bottom:12px">
          The following fields are automatically encrypted using AES-256-GCM before storage.
          They are decrypted only when fetched through the AI Assistant or exported.
        </p>
        <div style="display:flex;flex-wrap:wrap;gap:7px">
          <?php foreach(['Mobile','Date of Birth','Adhaar No','PAN','DL','Passport','Father Mobile',
            'Father Email','Mother Mobile','Mother Email','Resume','Address',
            '10th Institution','12th Institution','Diploma Institution'] as $f): ?>
          <span class="badge badge-red" style="font-size:11.5px">🔒 <?=htmlspecialchars($f)?></span>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  </div><!-- /content -->
</div><!-- /main -->
</div><!-- /layout -->

<!-- Modal -->
<div class="modal-overlay" id="modal">
  <div class="modal-box">
    <div class="modal-head">
      <div class="modal-title" id="modal-title">Loading…</div>
      <button class="modal-close" onclick="closeModal()">✕</button>
    </div>
    <div class="modal-body" id="modal-body"></div>
  </div>
</div>

<div class="toast" id="toast"></div>

<script>
'use strict';

// ── Navigation ────────────────────────────────────────────────────────────────
const PAGE_TITLES = {dashboard:'Dashboard',ai:'AI Assistant',drives:'Drives & Eligibility',config:'Configuration',placed:'Placed Students',upload:'Upload Data',reports:'Excel Downloads',interest:'Interest Tracker',settings:'Settings'};

function goPage(id, el) {
  document.querySelectorAll('.page').forEach(p => p.classList.remove('active'));
  document.querySelectorAll('.sb-item').forEach(b => b.classList.remove('active'));
  document.getElementById('page-'+id).classList.add('active');
  if (el) el.classList.add('active');
  document.getElementById('page-title').textContent = PAGE_TITLES[id] || id;
  if (id === 'drives')   loadDrives();
  if (id === 'config')   initConfig();
  if (id === 'placed')   initPlaced();
  if (id === 'reports')  loadReports();
  if (id === 'interest') loadInterest();
  if (id === 'settings') checkHealth();
}

// ── Fetch helpers ─────────────────────────────────────────────────────────────
async function ajax(qs) {
  const r = await fetch('ajax.php?' + qs);
  if (!r.ok) throw new Error('HTTP ' + r.status);
  return r.json();
}
async function ajaxPost(action, body = {}) {
  const r = await fetch('ajax.php?action=' + action, {
    method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(body)
  });
  return r.json();
}

// ── Dashboard ─────────────────────────────────────────────────────────────────
(async () => {
  try {
    const opps = await ajax('action=opportunities&limit=6');
    const el = document.getElementById('dash-drives');
    if (!opps || !opps.length) { el.innerHTML = '<div class="empty"><div class="empty-icon">📭</div><p>No drives yet</p></div>'; return; }
    el.innerHTML = '<div class="drives-grid">' + opps.map(driveCard).join('') + '</div>';
  } catch(e) {}
})();

function driveCard(o) {
  const pct = o.total_checked > 0 ? Math.round(o.eligible_count / o.total_checked * 100) : 0;
  return `<div class="drive-card" onclick="openDrive(${o.id})">
    <div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:6px">
      <div>
        <div class="drive-company">${esc(o.company_name)}</div>
        <div class="drive-role">${esc(o.job_role || 'Role TBD')}</div>
      </div>
      <span class="badge ${o.mandatory_status==='MANDATORY'?'badge-red':'badge-violet'}">${o.mandatory_status==='MANDATORY'?'Must':'Optional'}</span>
    </div>
    ${o.salary_package ? `<div class="drive-pkg">₹ ${esc(o.salary_package)}</div>` : ''}
    <div class="drive-meta">
      ${o.registration_deadline ? `<span class="drive-chip">📅 ${fmtDate(o.registration_deadline)}</span>` : ''}
      <span class="drive-chip">✅ ${o.eligible_count||0} eligible</span>
      <span class="badge ${o.status==='ACTIVE'?'badge-green':'badge-amber'}" style="font-size:10px">${o.status}</span>
    </div>
    ${o.eligible_count > 0 ? `<div class="ebar" style="margin-top:10px"><div class="efill" style="width:${pct}%"></div></div>` : ''}
  </div>`;
}

// ── AI Assistant ──────────────────────────────────────────────────────────────
let queryHistory = [];

function setPrompt(text) {
  const ta = document.getElementById('prompt-ta');
  ta.value = text; resizeTa(ta); ta.focus();
  goPage('ai', document.querySelectorAll('.sb-item')[1]);
}

function resizeTa(el) {
  el.style.height = 'auto';
  el.style.height = Math.min(el.scrollHeight, 140) + 'px';
  const cc = document.getElementById('char-count');
  if (cc) cc.textContent = el.value.length + ' chars';
}

function handleKey(e) {
  if (e.key === 'Enter' && !e.shiftKey) { e.preventDefault(); sendQuery(); }
}

async function sendQuery() {
  const ta = document.getElementById('prompt-ta');
  const prompt = ta.value.trim();
  if (!prompt) return;

  const btn = document.getElementById('prompt-send');
  btn.disabled = true;

  const resultEl = document.getElementById('ai-result');
  resultEl.style.display = 'block';
  document.getElementById('r-title').textContent = 'Analyzing…';
  document.getElementById('r-sub').textContent = prompt;
  document.getElementById('r-body').innerHTML = '<div class="typing"><span></span><span></span><span></span></div>';

  try {
    const data = await ajaxPost('ai_query', { prompt });
    renderAIResult(data, prompt);
    queryHistory.unshift({ prompt, time: new Date().toLocaleTimeString('en-IN'), data });
    if (queryHistory.length > 12) queryHistory.pop();
    renderHistory();
  } catch (err) {
    document.getElementById('r-body').innerHTML = `<p style="color:var(--red)">Error: ${esc(err.message)}</p>`;
  } finally {
    btn.disabled = false;
    ta.value = '';
    resizeTa(ta);
  }
}

function renderHistory() {
  const wrap = document.getElementById('history-wrap');
  const list = document.getElementById('history-list');
  wrap.style.display = 'block';
  list.innerHTML = queryHistory.map((h, i) =>
    `<div class="hist-item" onclick="replayQuery(${i})">
      <span class="hist-ic">◆</span>
      <span class="hist-text">${esc(h.prompt)}</span>
      <span class="hist-time">${h.time}</span>
    </div>`
  ).join('');
}

function replayQuery(i) {
  if (queryHistory[i]) {
    document.getElementById('prompt-ta').value = queryHistory[i].prompt;
    resizeTa(document.getElementById('prompt-ta'));
    renderAIResult(queryHistory[i].data, queryHistory[i].prompt);
    document.getElementById('ai-result').style.display = 'block';
  }
}

// ── AI Renderers ──────────────────────────────────────────────────────────────
function renderAIResult(data, prompt) {
  document.getElementById('r-title').textContent = data.answer || 'Results';
  document.getElementById('r-sub').textContent = 'Query: "' + prompt + '"';
  const body = document.getElementById('r-body');

  if (data.error) { body.innerHTML = `<p style="color:var(--red)">${esc(data.error)}</p>`; return; }

  switch (data.type) {
    case 'eligibility':   body.innerHTML = renderEligibility(data); break;
    case 'package_list':  body.innerHTML = renderPackages(data.rows); break;
    case 'company_list':  body.innerHTML = renderCompanyTable(data.rows); break;
    case 'student_list':  body.innerHTML = renderStudentTable(data.rows, data.answer, data.ranked, data.export_payload); break;
    case 'full_student_list': body.innerHTML = renderFullStudentList(data); break;
    case 'statistics':    body.innerHTML = renderStatistics(data); break;
    case 'count':         body.innerHTML = renderCount(data); break;
    case 'dept':          body.innerHTML = renderDept(data.rows); break;
    case 'interest':      body.innerHTML = renderInterest(data.rows); break;
    case 'cgpa_summary':  body.innerHTML = renderCgpaSummary(data); break;
    case 'custom_table': body.innerHTML = renderCustomTable(data); break;
    default: body.innerHTML = `<div class="answer-text">${esc(data.answer || 'No data')}</div>`;
  }
}

function renderEligibility(d) {
  const o = d.opportunity || {}, el = d.eligible || [], inl = d.ineligible || [];
  let html = `
    <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap;margin-bottom:14px">
      <span class="badge badge-cyan" style="font-size:12px;padding:4px 12px">${esc(o.company_name)} — ${esc(o.job_role||'N/A')}</span>
      <span class="badge ${o.mandatory_status==='MANDATORY'?'badge-red':'badge-violet'}">${o.mandatory_status||''}</span>
    </div>
    <div class="elig-row">
      <div class="elig-box ok"><div class="elig-num">${el.length}</div><div class="elig-lbl">Eligible</div></div>
      <div class="elig-box no"><div class="elig-num">${inl.length}</div><div class="elig-lbl">Ineligible</div></div>
      <div class="elig-box all"><div class="elig-num">${el.length+inl.length}</div><div class="elig-lbl">Total</div></div>
    </div>`;

  if (el.length) {
    html += `
      <div style="display:flex;align-items:center;justify-content:space-between;padding:10px 0;border-bottom:1px solid var(--border);margin-bottom:14px">
        <span style="font-size:12.5px;color:var(--text2)">📥 Download eligible students spreadsheet</span>
        <a href="export.php?type=eligible&id=${o.id}" class="btn btn-green btn-sm">⬇ Excel (${el.length})</a>
      </div>
      <div class="tab-row" id="elig-tabs">
        <button class="tab-btn active" onclick="switchTab('elig',0)">✅ Eligible (${el.length})</button>
        <button class="tab-btn" onclick="switchTab('elig',1)">❌ Ineligible (${inl.length})</button>
      </div>
      <div id="elig-t0">${stuTable(el, true)}</div>
      <div id="elig-t1" style="display:none">${stuTable(inl, false)}</div>`;
  } else {
    html += '<div class="empty"><div class="empty-icon">🔍</div><p>No eligibility data. Trigger an inbox poll first.</p></div>';
  }
  return html;
}

function switchTab(prefix, idx) {
  document.querySelectorAll('#'+prefix+'-tabs .tab-btn').forEach((b,i) => b.classList.toggle('active', i===idx));
  const total = document.querySelectorAll('#'+prefix+'-tabs .tab-btn').length;
  for (let i = 0; i < total; i++) {
    const el = document.getElementById(`${prefix}-t${i}`);
    if (el) el.style.display = i===idx ? '' : 'none';
  }
}

function stuTable(rows, isEligible) {
  if (!rows.length) return `<div class="empty"><div class="empty-icon">${isEligible?'✅':'❌'}</div><p>None</p></div>`;
  return `<div class="table-wrap"><table>
    <thead><tr>
      <th>#</th><th>Name</th><th>USN</th><th>Dept</th><th>Batch</th><th>CGPA</th><th>Backlogs</th>
      ${isEligible ? '' : '<th>Reason</th>'}
    </tr></thead>
    <tbody>${rows.map((r,i) => `<tr>
      <td style="color:var(--text3)">${i+1}</td>
      <td style="font-weight:600;color:var(--text)">${esc(r.name||'')}</td>
      <td><code style="font-size:10.5px;color:var(--text3)">${esc(r.usn||'')}</code></td>
      <td>${esc(r.dept||'')}</td>
      <td>${r.batch||''}</td>
      <td>${cgpaBadge(r.CGPA)}</td>
      <td>${(r.backlogs||0)>0 ? `<span style="color:var(--red);font-weight:700">${r.backlogs}</span>` : '<span style="color:var(--green)">0</span>'}</td>
      ${isEligible ? '' : `<td style="font-size:11px;max-width:180px">${shortReason(r.reason)}</td>`}
    </tr>`).join('')}</tbody>
  </table></div>`;
}

function renderPackages(rows) {
  if (!rows || !rows.length) return '<div class="empty"><div class="empty-icon">💰</div><p>No package data</p></div>';
  const medals = ['🥇','🥈','🥉'];
  return rows.map((r, i) => `
    <div class="pkg-item">
      <div class="pkg-rank">${medals[i] || `<span class="rank-dot">${i+1}</span>`}</div>
      <div class="pkg-info">
        <div class="pkg-company">${esc(r.company_name)}</div>
        <div class="pkg-detail">
          ${esc(r.job_role||'N/A')} &nbsp;·&nbsp; ${r.eligible_count||0} eligible &nbsp;·&nbsp;
          <span class="badge ${r.mandatory_status==='MANDATORY'?'badge-red':'badge-violet'}" style="font-size:10px">${r.mandatory_status}</span>
        </div>
      </div>
      <div class="pkg-amount">${esc(r.salary_package||'N/A')}</div>
    </div>`
  ).join('');
}

function renderCompanyTable(rows) {
  if (!rows||!rows.length) return '<div class="empty"><div class="empty-icon">📭</div><p>None</p></div>';
  return `<div class="table-wrap"><table>
    <thead><tr><th>#</th><th>Company</th><th>Role</th><th>Package</th><th>Type</th><th>Eligible</th><th>Deadline</th><th></th></tr></thead>
    <tbody>${rows.map((r,i) => `<tr>
      <td style="color:var(--text3)">${i+1}</td>
      <td style="font-weight:700;color:var(--text)">${esc(r.company_name)}</td>
      <td style="color:var(--text3)">${esc(r.job_role||'—')}</td>
      <td style="color:var(--green);font-size:12px">${r.salary_package ? esc(r.salary_package) : '—'}</td>
      <td><span class="badge ${r.mandatory_status==='MANDATORY'?'badge-red':'badge-violet'}" style="font-size:10px">${r.mandatory_status}</span></td>
      <td><span style="color:var(--green);font-weight:700">${r.eligible_count||0}</span></td>
      <td style="font-size:11.5px">${r.registration_deadline ? fmtDate(r.registration_deadline) : '—'}</td>
      <td><button class="btn btn-secondary btn-sm" onclick="openDrive(${r.id})">View</button></td>
    </tr>`).join('')}</tbody>
  </table></div>`;
}

function renderStudentTable(rows, title, ranked, exportPayload) {
  if (!rows||!rows.length) return '<div class="empty"><div class="empty-icon">👥</div><p>No students found</p></div>';
  const expId = 'sl_exp_' + Date.now();
  const exportBtn = exportPayload
    ? `<button class="btn btn-green btn-sm" onclick="exportStudentList('${expId}')">⬇ Export Excel (${rows.length})</button>
       <div id="${expId}" data-payload='${JSON.stringify(exportPayload).replace(/'/g,"&apos;")}' style="display:none"></div>`
    : '';
  return `
    <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap;gap:8px">
      <span style="font-size:12.5px;color:var(--text2)">${esc(title)}</span>
      ${exportBtn}
    </div>
    <div class="table-wrap"><table>
      <thead><tr>
        ${ranked?'<th>Rank</th>':''}

        <th>Name</th><th>USN</th><th>Dept</th><th>Batch</th><th>CGPA</th><th>Email</th>
      </tr></thead>
      <tbody>${rows.map((r,i) => `<tr>
        ${ranked ? `<td><span class="rank-dot">${i+1}</span></td>` : ''}
        <td style="font-weight:600;color:var(--text)">${esc(r.name||'')}</td>
        <td><code style="font-size:10.5px;color:var(--text3)">${esc(r.usn||'')}</code></td>
        <td>${esc(r.dept||'')}</td>
        <td>${r.batch||''}</td>
        <td>${cgpaBadge(r.CGPA)}</td>

        <td style="font-size:11.5px;color:var(--text2)">${esc(r.email||'—')}</td>
      </tr>`).join('')}</tbody>
    </table></div>`;
}

function exportStudentList(divId) {
  const div = document.getElementById(divId);
  if (!div) return;
  const payload = JSON.parse(div.dataset.payload.replace(/&apos;/g,"'"));
  fetch('export.php?type=custom', {
    method: 'POST',
    headers: {'Content-Type':'application/json'},
    body: JSON.stringify(payload)
  }).then(r => {
    const cd = r.headers.get('Content-Disposition') || '';
    const fn = cd.match(/filename="?([^";\r\n]+)"?/)?.[1] || 'students.xlsx';
    return r.blob().then(b => ({b, fn}));
  }).then(({b, fn}) => {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(b);
    a.download = fn;
    a.click();
    URL.revokeObjectURL(a.href);
    showToast('✅ Excel downloaded — ' + fn);
  }).catch(e => showToast('❌ Export failed: ' + e.message));
}


function renderFullStudentList(d) {
  const rows    = d.rows    || [];
  const colMap  = d.col_map || {};
  const payload = d.export_payload;
  const total   = rows.length;
  const expId   = 'fsl_' + Date.now();

  const dbCols = Object.keys(colMap);
  const labels = Object.values(colMap);

  const exportBtn = payload
    ? `<button class="btn btn-green btn-sm" onclick="exportStudentList('${expId}')">⬇ Export Excel (${total})</button>
       <div id="${expId}" data-payload='${JSON.stringify(payload).replace(/'/g,"&apos;")}' style="display:none"></div>`
    : '';

  if (!rows.length) return '<div class="empty"><div class="empty-icon">👥</div><p>No students found</p></div>';

  let html = `<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:12px;flex-wrap:wrap;gap:8px">
    <span style="font-size:12.5px;color:var(--text2)">${esc(d.answer)}</span>
    ${exportBtn}
  </div>
  <div class="table-wrap"><table>
    <thead><tr><th>#</th>${labels.map(l => `<th>${esc(l)}</th>`).join('')}</tr></thead>
    <tbody>${rows.map((r, i) => `<tr><td style="color:var(--text3)">${i+1}</td>${dbCols.map(col => {
      const v = r[col];
      if (col === 'CGPA' && v != null) return `<td>${cgpaBadge(v)}</td>`;
      if (col === 'backlogs') return `<td>${(v||0)>0 ? '<span style="color:var(--red);font-weight:700">'+v+'</span>' : '<span style="color:var(--green)">0</span>'}</td>`;
      if (col === 'usn') return `<td><code style="font-size:10.5px;color:var(--text3)">${esc(v||'')}</code></td>`;
      if (col === 'name') return `<td style="font-weight:600;white-space:nowrap">${esc(v||'')}</td>`;
      return `<td style="font-size:12px">${esc(v==null||v==='' ? '—' : String(v))}</td>`;
    }).join('')}</tr>`).join('')}</tbody>
  </table></div>`;
  return html;
}
function renderStatistics(d) {
  const s = d.stats;
  return `
    <div class="stats-grid" style="margin-bottom:16px">
      ${[['Students',s.students,'violet'],['Drives',s.drives,'blue'],['Mandatory',s.mandatory,'red'],
         ['Optional',s.optional,'cyan'],['Eligible',s.eligible,'green'],['Interested',s.interested,'amber']]
        .map(([l,v,c]) => `<div class="stat-card ${c}" style="padding:14px 16px">
          <div class="stat-label">${l}</div>
          <div class="stat-value" style="font-size:22px">${v}</div>
        </div>`).join('')}
    </div>
    ${d.batches&&d.batches.length ? `
    <div style="margin-bottom:14px">
      <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--text3);margin-bottom:10px">Batch Breakdown</div>
      <div style="display:flex;gap:8px;flex-wrap:wrap">
        ${d.batches.map(b => `<div style="background:var(--surface3);border:1px solid var(--border);border-radius:var(--r2);padding:10px 16px;text-align:center">
          <div style="font-size:20px;font-weight:900;color:#c4b5fd">${b.cnt}</div>
          <div style="font-size:9.5px;color:var(--text3);text-transform:uppercase;letter-spacing:.5px">Batch ${b.batch}</div>
        </div>`).join('')}
      </div>
    </div>` : ''}
    ${d.recent&&d.recent.length ? `
    <div>
      <div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--text3);margin-bottom:10px">Recent Drives</div>
      ${d.recent.map(o => `<div class="pkg-item">
        <div class="pkg-info"><div class="pkg-company">${esc(o.company_name)}</div><div class="pkg-detail">${esc(o.job_role||'N/A')}</div></div>
        ${o.salary_package ? `<div class="pkg-amount">${esc(o.salary_package)}</div>` : ''}
      </div>`).join('')}
    </div>` : ''}`;
}

function renderCount(d) {
  return `
    <div style="text-align:center;padding:20px 0">
      <div style="font-size:56px;font-weight:900;letter-spacing:-2px;color:#c4b5fd">${d.total}</div>
      <div style="color:var(--text3);margin-top:6px;font-size:13px">${esc(d.answer)}</div>
    </div>
    ${d.batches&&d.batches.length ? `
    <div style="display:flex;gap:8px;flex-wrap:wrap;justify-content:center">
      ${d.batches.map(b => `<div class="pkg-item" style="min-width:110px">
        <div class="pkg-info"><div class="pkg-company">Batch ${b.batch}</div></div>
        <div style="font-size:20px;font-weight:900;color:#c4b5fd">${b.cnt}</div>
      </div>`).join('')}
    </div>` : ''}`;
}

function renderDept(rows) {
  return `<div class="table-wrap"><table>
    <thead><tr><th>Department</th><th>Students</th><th>Avg CGPA</th><th>Zero Backlog</th></tr></thead>
    <tbody>${rows.map(r => `<tr>
      <td style="font-weight:600;color:var(--text)">${esc(r.dept||'N/A')}</td>
      <td>${r.total}</td>
      <td>${cgpaBadge(r.avg_cgpa)}</td>
      <td><span style="color:var(--green)">${r.no_backlog}</span> / ${r.total}</td>
    </tr>`).join('')}</tbody>
  </table></div>`;
}

function renderInterest(rows) {
  if (!rows||!rows.length) return '<div class="empty"><div class="empty-icon">💡</div><p>No interest data</p></div>';
  return `<div class="table-wrap"><table>
    <thead><tr><th>Company</th><th>Role</th><th>✅ Yes</th><th>❌ No</th><th>⏳ Pending</th><th>Total</th></tr></thead>
    <tbody>${rows.map(r => `<tr>
      <td style="font-weight:700;color:var(--text)">${esc(r.company_name)}</td>
      <td style="color:var(--text3)">${esc(r.job_role||'—')}</td>
      <td><span style="color:var(--green);font-weight:700">${r.yes||0}</span></td>
      <td><span style="color:var(--red)">${r.no_int||0}</span></td>
      <td><span style="color:var(--amber)">${r.pending||0}</span></td>
      <td>${r.total||0}</td>
    </tr>`).join('')}</tbody>
  </table></div>`;
}

function renderCgpaSummary(d) {
  return `
    <div style="display:flex;gap:12px;margin-bottom:16px;flex-wrap:wrap">
      ${[['Average',d.data.avg,'#c4b5fd'],['Highest',d.data.max,'#4ade80'],['Lowest',d.data.min,'#fca5a5']]
        .map(([l,v,c]) => `<div style="flex:1;min-width:100px;background:var(--surface3);border:1px solid var(--border);border-radius:var(--r2);padding:14px;text-align:center">
          <div style="font-size:24px;font-weight:900;color:${c}">${v||'—'}</div>
          <div style="font-size:10px;color:var(--text3);margin-top:4px;text-transform:uppercase;letter-spacing:.6px">${l} CGPA</div>
        </div>`).join('')}
    </div>
    ${d.by_dept&&d.by_dept.length ? `<div class="table-wrap"><table>
      <thead><tr><th>Department</th><th>Avg CGPA</th></tr></thead>
      <tbody>${d.by_dept.map(r=>`<tr><td style="font-weight:600">${esc(r.dept||'')}</td><td>${cgpaBadge(r.avg_cgpa)}</td></tr>`).join('')}</tbody>
    </table></div>` : ''}`;
}

function renderCustomTable(d) {
  const rows    = d.rows     || [];
  const headers = d.headers  || [];
  const payload = d.export_payload;
  const total   = d.total    || rows.length;

  // Build export URL using POST via form (payload too large for GET)
  const exportId = 'exp_' + Date.now();

  let html = `
    <div style="display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:10px;margin-bottom:14px">
      <div>
        <span style="font-size:13px;font-weight:600;color:#1a0a14">${esc(d.answer)}</span>
        <span style="font-size:11px;color:#b07090;margin-left:8px">${headers.length} columns selected</span>
      </div>
      <button class="btn btn-green btn-sm" onclick="exportCustom('${exportId}')">⬇ Export Excel (${total})</button>
    </div>
    <form id="${exportId}" method="POST" action="export.php?type=custom" style="display:none">
      <input type="hidden" name="type" value="custom">
      <input type="hidden" name="payload" value='${esc(JSON.stringify(payload))}'>
    </form>`;

  if (!rows.length) {
    html += '<div class="empty"><div class="empty-icon">👥</div><p>No students found for this filter</p></div>';
    return html;
  }

  html += `<div class="table-wrap"><table>
    <thead><tr><th>#</th>${headers.map(h => `<th>${esc(h)}</th>`).join('')}</tr></thead>
    <tbody>${rows.map((r, i) => `<tr><td style="color:var(--text3)">${i+1}</td>${Array.isArray(r)
      ? r.map(v => `<td>${v == null ? '—' : esc(String(v))}</td>`).join('')
      : headers.map(h => `<td>${r[h] == null ? '—' : esc(String(r[h]))}</td>`).join('')
    }</tr>`).join('')}</tbody>
  </table></div>`;

  return html;
}

function exportCustom(formId) {
  const form = document.getElementById(formId);
  if (!form) return;
  // Read the payload and POST it
  const payload = JSON.parse(form.querySelector('[name=payload]').value);

  const f = document.createElement('form');
  f.method = 'POST';
  f.action = 'export.php?type=custom';
  f.style.display = 'none';

  const inp = document.createElement('input');
  inp.type = 'hidden';
  inp.name = 'json';
  inp.value = JSON.stringify(payload);
  f.appendChild(inp);
  document.body.appendChild(f);

  // Use fetch + blob for clean download
  fetch('export.php?type=custom', {
    method: 'POST',
    headers: {'Content-Type': 'application/json'},
    body: JSON.stringify(payload)
  }).then(r => {
    const cd = r.headers.get('Content-Disposition') || '';
    const fn = cd.match(/filename="?([^";\r\n]+)"?/)?.[1] || 'students.xlsx';
    return r.blob().then(b => ({b, fn}));
  }).then(({b, fn}) => {
    const a = document.createElement('a');
    a.href = URL.createObjectURL(b);
    a.download = fn;
    a.click();
    URL.revokeObjectURL(a.href);
    showToast('✅ Excel downloaded — ' + fn);
  }).catch(e => showToast('❌ Export failed: ' + e.message));

  document.body.removeChild(f);
}

function renderSearch(d) {  let html = '';
  if (d.companies&&d.companies.length) html += `<div style="margin-bottom:14px"><div style="font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:1px;color:var(--text3);margin-bottom:10px">Companies</div>${renderPackages(d.companies)}</div>`;
  if (d.students&&d.students.length) html += renderStudentTable(d.students, d.students.length+' students found');
  return html || '<div class="empty"><div class="empty-icon">🔍</div><p>Nothing found</p></div>';
}

// ── Drives page ───────────────────────────────────────────────────────────────
let allDrives = [];
async function loadDrives() {
  document.getElementById('drives-container').innerHTML = '<div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>';
  try {
    allDrives = await ajax('action=opportunities&limit=100');
    renderDrives(allDrives);
  } catch (e) {
    document.getElementById('drives-container').innerHTML = '<div class="empty"><div class="empty-icon">⚠</div><p>' + esc(e.message) + '</p></div>';
  }
}
function renderDrives(opps) {
  const c = document.getElementById('drives-container');
  if (!opps||!opps.length) { c.innerHTML = '<div class="empty"><div class="empty-icon">📭</div><p>No drives</p></div>'; return; }
  c.innerHTML = '<div class="drives-grid">' + opps.map(driveCard).join('') + '</div>';
}
function filterDrives() {
  const q = (document.getElementById('drive-search').value||'').toLowerCase();
  const t = document.getElementById('drive-type').value;
  renderDrives(allDrives.filter(o =>
    (!q || o.company_name.toLowerCase().includes(q) || (o.job_role||'').toLowerCase().includes(q)) &&
    (!t || o.mandatory_status === t)
  ));
}

// ── Placed Students Page ─────────────────────────────────────────────────────
let placedCurrent = [];   // currently loaded placed students (after server filter)
let placedView    = [];   // after client-side search box

async function initPlaced() {
  if (document.getElementById('placed-batch').dataset.loaded === '1') return;
  try {
    const d = await ajax('action=placed_list');
    const bs = document.getElementById('placed-batch');
    const ds = document.getElementById('placed-dept');
    (d.batches||[]).forEach(b => { const o = document.createElement('option'); o.value = b; o.textContent = 'Batch ' + b; bs.appendChild(o); });
    (d.depts||[]).forEach(dep => { const o = document.createElement('option'); o.value = dep; o.textContent = dep; ds.appendChild(o); });
    bs.dataset.loaded = '1';
    placedCurrent = d.students || [];
    placedView    = [...placedCurrent];
    renderPlacedTable(placedView);
    updatePlacedCount();
    document.getElementById('placed-export-btn').disabled = placedCurrent.length === 0;
    onPlacedFilterChange();
  } catch (e) {
    showToast('❌ Could not load placed students: ' + e.message);
    document.getElementById('placed-table').innerHTML = '<div class="empty"><div class="empty-icon">⚠</div><p>' + esc(e.message) + '</p></div>';
  }
}

function onPlacedFilterChange() {
  const batch = document.getElementById('placed-batch').value;
  const dept  = document.getElementById('placed-dept').value;
  document.getElementById('placed-filter-badge').textContent =
    [batch ? ('Batch ' + batch) : '', dept || ''].filter(Boolean).join(' · ') || 'All placed students';
}

async function loadPlacedStudents() {
  const batch = document.getElementById('placed-batch').value;
  const dept  = document.getElementById('placed-dept').value;
  const el = document.getElementById('placed-table');
  el.innerHTML = '<div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>';
  document.getElementById('placed-search').value = '';
  try {
    const d = await ajax('action=placed_list&batch=' + enc(batch) + '&dept=' + enc(dept));
    placedCurrent = d.students || [];
    placedView    = [...placedCurrent];
    renderPlacedTable(placedView);
    updatePlacedCount();
    document.getElementById('placed-export-btn').disabled = placedCurrent.length === 0;
  } catch (e) {
    el.innerHTML = '<div class="empty"><div class="empty-icon">⚠</div><p>' + esc(e.message) + '</p></div>';
  }
}

function filterPlacedStudents() {
  const q = (document.getElementById('placed-search').value || '').toLowerCase();
  placedView = placedCurrent.filter(s =>
    (s.name||'').toLowerCase().includes(q) ||
    (s.usn||'').toLowerCase().includes(q) ||
    (s.company||'').toLowerCase().includes(q)
  );
  renderPlacedTable(placedView);
}

function updatePlacedCount() {
  const b = document.getElementById('placed-count-badge');
  b.style.display = '';
  b.textContent = placedCurrent.length + (placedCurrent.length === 1 ? ' placed' : ' placed');
}

function renderPlacedTable(rows) {
  const el = document.getElementById('placed-table');
  if (!rows || !rows.length) {
    el.innerHTML = '<div class="empty"><div class="empty-icon">🏆</div><p>No placed students match the selected filters.</p></div>';
    return;
  }
  const TH = 'padding:10px 12px;text-align:left;font-size:11px;text-transform:uppercase;letter-spacing:.5px;color:#fff';
  el.innerHTML = '<div class="table-wrap" style="overflow-x:auto"><table style="width:100%;border-collapse:collapse;font-size:13px">'
    + '<thead><tr style="background:#722F37">'
    + '<th style="' + TH + ';width:68px">Photo</th>'
    + '<th style="' + TH + '">Name</th>'
    + '<th style="' + TH + '">USN</th>'
    + '<th style="' + TH + '">Dept</th>'
    + '<th style="' + TH + '">Batch</th>'
    + '<th style="' + TH + '">Company</th>'
    + '<th style="' + TH + '">CTC</th>'
    + '</tr></thead><tbody>'
    + rows.map((s, i) => {
        const safeUsn = (s.usn || '').toString().replace(/[^A-Za-z0-9]/g, '');
        const alt = (i % 2 === 1) ? 'background:rgba(242,242,242,.45)' : '';
        const TD = 'padding:10px 12px;border-bottom:1px solid var(--border);' + alt;
        return '<tr>'
          + '<td style="' + TD + '"><img src="photo.php?usn=' + encodeURIComponent(safeUsn) + '" alt="' + esc(safeUsn) + '" loading="lazy" '
            + 'style="width:52px;height:52px;object-fit:cover;border-radius:8px;border:1px solid var(--border);background:var(--surface3)" '
            + 'onerror="this.replaceWith(placedNoPhoto(\'' + safeUsn + '\'))"></td>'
          + '<td style="' + TD + ';font-weight:600;color:var(--text)">' + esc(s.name || '') + '</td>'
          + '<td style="' + TD + ';font-family:monospace">' + esc(s.usn || '') + '</td>'
          + '<td style="' + TD + '">' + esc(s.dept || '') + '</td>'
          + '<td style="' + TD + '">' + esc(s.batch || '') + '</td>'
          + '<td style="' + TD + ';font-weight:600;color:#059669">' + esc(s.company || '—') + '</td>'
          + '<td style="' + TD + ';font-weight:600">' + esc(s.ctc || '—') + '</td>'
          + '</tr>';
      }).join('')
    + '</tbody></table></div>';
}

function placedNoPhoto(usn) {
  const d = document.createElement('div');
  d.style.cssText = 'width:52px;height:52px;border-radius:8px;border:1px solid var(--border);background:var(--surface3);display:flex;align-items:center;justify-content:center;color:var(--text3);font-size:20px';
  d.textContent = '👤';
  d.title = usn || '';
  return d;
}

function exportPlacedExcel() {
  const batch = document.getElementById('placed-batch').value;
  const dept  = document.getElementById('placed-dept').value;
  window.location.href = 'export.php?type=placed_filtered&batch=' + encodeURIComponent(batch) + '&dept=' + encodeURIComponent(dept);
}

// ── Configuration Page ────────────────────────────────────────────────────────
let cfgAllStudents = [];
let cfgFiltered    = [];
let cfgSelected    = new Set(); // Set of student USNs (strings) — id=0 in this DB

async function initConfig() {
  // Only load once if already populated
  if (document.getElementById('cfg-batch').options.length > 1) return;
  try {
    const d = await ajax('action=batches_depts');
    const bs = document.getElementById('cfg-batch');
    const ds = document.getElementById('cfg-dept');
    (d.batches||[]).forEach(b => {
      const o = document.createElement('option');
      o.value = b; o.textContent = 'Batch ' + b;
      bs.appendChild(o);
    });
    (d.depts||[]).forEach(dep => {
      const o = document.createElement('option');
      o.value = dep; o.textContent = dep;
      ds.appendChild(o);
    });
  } catch(e) {
    showToast('❌ Could not load batches/depts: ' + e.message);
  }
}

function onCfgFilterChange() {
  const batch = document.getElementById('cfg-batch').value;
  const dept  = document.getElementById('cfg-dept').value;
  const btn   = document.getElementById('cfg-load-btn');
  const badge = document.getElementById('cfg-filter-badge');
  if (batch || dept) {
    btn.disabled = false;
    badge.textContent = [(batch ? 'Batch '+batch : ''), (dept||'')].filter(Boolean).join(' · ');
  } else {
    btn.disabled = true;
    badge.textContent = 'Select at least one filter';
  }
}

async function loadConfigStudents() {
  const batch = document.getElementById('cfg-batch').value;
  const dept  = document.getElementById('cfg-dept').value;
  if (!batch && !dept) { showToast('Select batch or department first'); return; }

  document.getElementById('cfg-student-card').style.display = '';
  document.getElementById('cfg-student-table').innerHTML = '<div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>';
  cfgSelected.clear();
  updateCfgSelBadge();

  try {
    const d = await ajax(`action=config_students&batch=${enc(batch)}&dept=${enc(dept)}`);
    cfgAllStudents = d.students || [];
    // id=0 for all rows in this DB — use usn as the unique key instead
    cfgFiltered    = [...cfgAllStudents];
    renderCfgTable(cfgFiltered);
    document.getElementById('cfg-update-card').style.display = '';
    document.getElementById('cfg-individual-panel').style.display = 'none';
    updateCfgSelSummary();
  } catch(e) {
    document.getElementById('cfg-student-table').innerHTML = '<div class="empty"><div class="empty-icon">⚠</div><p>' + esc(e.message) + '</p></div>';
  }
}

function filterCfgStudents() {
  const q = (document.getElementById('cfg-search').value || '').toLowerCase();
  cfgFiltered = cfgAllStudents.filter(s =>
    (s.name||'').toLowerCase().includes(q) ||
    (s.usn||'').toLowerCase().includes(q)
  );
  renderCfgTable(cfgFiltered);
}

function renderCfgTable(rows) {
  const el = document.getElementById('cfg-student-table');
  if (!rows.length) {
    el.innerHTML = '<div class="empty"><div class="empty-icon">👥</div><p>No students found</p></div>';
    return;
  }
  el.innerHTML = `<div class="table-wrap"><table>
    <thead><tr>
      <th style="width:36px"><input type="checkbox" id="cfg-chk-all" onchange="toggleAllCfg(this)" title="Select / Deselect all"></th>
      <th>#</th><th>USN</th><th>Name</th><th>Dept</th><th>Batch</th><th>Placed</th>
    </tr></thead>
    <tbody>${rows.map((s, i) => {
      const usn = s.usn || '';
      const isChecked = usn && cfgSelected.has(usn);
      const escapedUsn = usn.replace(/\\/g, '\\\\').replace(/'/g, "\\'");
      const isPlaced   = parseInt(s.is_placed||0) === 1;
      const placedBadge = isPlaced
        ? `<span style="font-size:10.5px;font-weight:700;color:#059669;background:rgba(5,150,105,.1);border:1px solid rgba(5,150,105,.2);padding:2px 8px;border-radius:99px">✓ ${esc(s.placed_company||'Placed')}</span>`
        : `<span style="color:var(--text3);font-size:11px">—</span>`;
      return `<tr id="cfg-row-${esc(usn)}" class="${isChecked ? 'cfg-selected' : ''}">
      <td><input type="checkbox" class="cfg-chk" data-usn="${esc(usn)}" ${isChecked ? 'checked' : ''} onchange="toggleCfgRow('${escapedUsn}', this)"></td>
      <td style="color:var(--text3);font-size:12px">${i+1}</td>
      <td><code style="font-size:11px;color:var(--text3)">${esc(usn)}</code></td>
      <td style="font-weight:600;color:var(--text)">${esc(s.name||'')}</td>
      <td><span style="font-size:12px;color:var(--text2)">${esc(s.dept||'—')}</span></td>
      <td><span style="font-size:12px;color:var(--text2)">${s.batch||'—'}</span></td>
      <td>${placedBadge}</td>
    </tr>`;
    }).join('')}</tbody>
  </table></div>`;
  updateCfgChkAll();
}

function toggleCfgRow(usn, chk) {
  if (!usn) { chk.checked = false; return; }
  if (chk.checked) cfgSelected.add(usn);
  else             cfgSelected.delete(usn);
  const row = document.getElementById('cfg-row-' + usn);
  if (row) row.classList.toggle('cfg-selected', chk.checked);
  updateCfgSelBadge();
  updateCfgSelSummary();
  updateCfgChkAll();
}

function toggleAllCfg(masterChk) {
  document.querySelectorAll('.cfg-chk').forEach(chk => {
    const usn = chk.dataset.usn;
    if (!usn) return;
    chk.checked = masterChk.checked;
    if (masterChk.checked) cfgSelected.add(usn);
    else                   cfgSelected.delete(usn);
    const row = document.getElementById('cfg-row-' + usn);
    if (row) row.classList.toggle('cfg-selected', masterChk.checked);
  });
  updateCfgSelBadge();
  updateCfgSelSummary();
}

function selectAllCfg(select) {
  cfgFiltered.forEach(s => {
    if (!s.usn) return;
    if (select) cfgSelected.add(s.usn);
    else        cfgSelected.delete(s.usn);
  });
  renderCfgTable(cfgFiltered);
  updateCfgSelBadge();
  updateCfgSelSummary();
}

function updateCfgSelBadge() {
  document.getElementById('cfg-sel-badge').textContent = cfgSelected.size + ' selected';
}

function updateCfgChkAll() {
  const all = document.getElementById('cfg-chk-all');
  if (!all) return;
  const chks = document.querySelectorAll('.cfg-chk');
  const checked = [...chks].filter(c => c.checked).length;
  all.checked       = checked > 0 && checked === chks.length;
  all.indeterminate = checked > 0 && checked < chks.length;
}

function updateCfgSelSummary() {
  const el = document.getElementById('cfg-sel-summary');
  if (!el) return;
  if (cfgSelected.size === 0) {
    el.textContent = 'No students selected. Check rows above first.';
  } else {
    el.textContent = `${cfgSelected.size} student(s) selected for bulk update.`;
  }
}

function onCfgFieldChange() {
  const sel  = document.getElementById('cfg-field');
  const opt  = sel.options[sel.selectedIndex];
  const note = document.getElementById('cfg-enc-note');
  note.style.display = opt.dataset.sensitive === '1' ? 'block' : 'none';
}

async function doCfgBulkUpdate() {
  const field = document.getElementById('cfg-field').value;
  const value = document.getElementById('cfg-value').value.trim();
  const res   = document.getElementById('cfg-update-result');

  if (!field) { showToast('Select a field to update'); return; }
  if (!value) { showToast('Enter a new value'); return; }

  const usns = [...cfgSelected].filter(u => u && u.length > 0);
  if (usns.length === 0) {
    showToast('Select at least one student by ticking the checkboxes');
    return;
  }

  const confirmed = confirm(`Update "${field}" to "${value}" for ${usns.length} student(s)?`);
  if (!confirmed) return;

  res.innerHTML = '<span style="color:var(--text3)">⏳ Updating…</span>';
  try {
    const r = await fetch('ajax.php?action=bulk_update', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({usns, field, value})
    });
    const d = await r.json();
    if (d.error) {
      res.innerHTML = `<div style="color:var(--red);font-size:12.5px">❌ ${esc(d.error)}</div>`;
      return;
    }
    const encNote = d.encrypted ? ' <span style="color:#fca5a5">🔒 Encrypted</span>' : '';
    res.innerHTML = `<div style="background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.25);border-radius:var(--r2);padding:11px 14px;font-size:12.5px">
      ✅ <strong style="color:var(--green)">${esc(d.message)}</strong>${encNote}
    </div>`;
    showToast('✅ ' + d.message);
    await loadConfigStudents();
  } catch(e) {
    res.innerHTML = `<div style="color:var(--red);font-size:12.5px">❌ ${esc(e.message)}</div>`;
  }
}

// Individual student edit
function editCfgIndividual(usn) {
  const s = cfgAllStudents.find(x => x.usn === usn);
  if (!s) { showToast('Student not found: ' + usn); return; }

  document.getElementById('cfg-individual-panel').style.display = '';
  document.getElementById('cfg-ind-title').textContent = `✏ Edit: ${s.name} (${s.usn})`;

  const FIELDS = [
    {key:'email',        label:'Email Address',   sensitive:false, value:s.email||''},
    {key:'mobile',       label:'Mobile Number',   sensitive:true,  value:s.mobile||''},
    {key:'FatherName',   label:'Father Name',     sensitive:false, value:s.FatherName||''},
    {key:'FatherMobile', label:'Father Mobile',   sensitive:true,  value:s.FatherMobile||''},
    {key:'FatherEmailId',label:'Father Email',    sensitive:true,  value:s.FatherEmailId||''},
    {key:'MotherName',   label:'Mother Name',     sensitive:false, value:s.MotherName||''},
    {key:'MotherMobile', label:'Mother Mobile',   sensitive:true,  value:s.MotherMobile||''},
    {key:'MotherEmailId',label:'Mother Email',    sensitive:true,  value:s.MotherEmailId||''},
    {key:'Section',      label:'Section',         sensitive:false, value:s.Section||''},
    {key:'City',         label:'City',            sensitive:false, value:s.City||''},
    {key:'State',        label:'State',           sensitive:false, value:s.State||''},
    {key:'LinkedInlink', label:'LinkedIn URL',    sensitive:false, value:s.LinkedInlink||''},
  ];

  const safeUsn = usn.replace(/'/g, "\\'");
  const form = document.getElementById('cfg-ind-form');
  form.innerHTML = `
    <div style="background:var(--surface3);border:1px solid var(--border);border-radius:var(--r2);padding:12px;margin-bottom:16px;font-size:12.5px">
      <strong>USN:</strong> ${esc(s.usn)} &nbsp;·&nbsp;
      <strong>Dept:</strong> ${esc(s.dept||'—')} &nbsp;·&nbsp;
      <strong>Batch:</strong> ${s.batch||'—'} &nbsp;·&nbsp;
      <strong>CGPA:</strong> ${s.CGPA||'—'}
    </div>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:12px">
      ${FIELDS.map(f => `
        <div>
          <label style="font-size:11px;font-weight:700;color:var(--text3);text-transform:uppercase;letter-spacing:.5px;display:block;margin-bottom:5px">
            ${esc(f.label)}${f.sensitive?' 🔒':''}
          </label>
          <div style="display:flex;gap:6px">
            <input class="inp" type="text" id="ind-${esc(f.key)}" value="${esc(f.value)}" placeholder="Enter value…" style="flex:1">
            <button class="btn btn-secondary btn-sm" onclick="saveIndField(${id},'${esc(f.key)}',${f.sensitive})">Save</button>
          </div>
          <div id="ind-res-${esc(f.key)}" style="font-size:11px;margin-top:3px;min-height:14px"></div>
        </div>`).join('')}
    </div>
    <div style="margin-top:16px">
      <button class="btn btn-primary" onclick="saveAllIndFields(${id})">💾 Save All Changes</button>
      <button class="btn btn-secondary" style="margin-left:8px" onclick="closeCfgIndividual()">Close</button>
    </div>
  `;

  // Scroll to panel
  document.getElementById('cfg-individual-panel').scrollIntoView({behavior:'smooth', block:'start'});
}

async function saveIndField(usn, field, sensitive) {
  const inp = document.getElementById('ind-' + field);
  const res = document.getElementById('ind-res-' + field);
  if (!inp) return;
  const value = inp.value.trim();
  res.innerHTML = '<span style="color:var(--text3)">⏳</span>';
  try {
    const r = await fetch('ajax.php?action=student_update', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({usn, field, value})
    });
    const d = await r.json();
    if (d.error) { res.innerHTML = `<span style="color:var(--red)">❌ ${esc(d.error)}</span>`; return; }
    const encNote = d.encrypted ? ' 🔒' : '';
    res.innerHTML = `<span style="color:var(--green)">✅ Saved${encNote}</span>`;
    // Update local data
    const s = cfgAllStudents.find(x => x.usn === usn);
    if (s) s[field] = value;
  } catch(e) {
    res.innerHTML = `<span style="color:var(--red)">❌ ${esc(e.message)}</span>`;
  }
}

async function saveAllIndFields(usn) {
  const FIELDS = ['email','mobile','FatherName','FatherMobile','FatherEmailId',
                  'MotherName','MotherMobile','MotherEmailId','Section','City','State','LinkedInlink'];
  let saved = 0;
  for (const field of FIELDS) {
    const inp = document.getElementById('ind-' + field);
    if (!inp) continue;
    const value = inp.value.trim();
    if (!value) continue;
    const s = cfgAllStudents.find(x => x.usn === usn);
    if (s && s[field] === value) continue; // unchanged
    try {
      const r = await fetch('ajax.php?action=student_update', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({usn, field, value})
      });
      const d = await r.json();
      if (!d.error) {
        const res = document.getElementById('ind-res-' + field);
        if (res) res.innerHTML = `<span style="color:var(--green)">✅${d.encrypted?' 🔒':''}</span>`;
        if (s) s[field] = value;
        saved++;
      }
    } catch {}
  }
  showToast(`✅ Saved ${saved} field(s)`);
}

function closeCfgIndividual() {
  document.getElementById('cfg-individual-panel').style.display = 'none';
}

function doCfgSingleMode() {
  const usns = [...cfgSelected].filter(u => u && u.length > 0);
  if (usns.length !== 1) {
    showToast('Select exactly 1 student for individual edit');
    return;
  }
  editCfgIndividual(usns[0]);
}

// ── Reports page ──────────────────────────────────────────────────────────────
async function loadReports() {
  const c = document.getElementById('reports-container');
  c.innerHTML = '<div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>';
  try {
    const opps = await ajax('action=opportunities&limit=100');
    if (!opps||!opps.length) { c.innerHTML = '<div class="empty"><div class="empty-icon">📭</div><p>No drives</p></div>'; return; }
    c.innerHTML = `<div class="card"><div class="card-body"><div class="table-wrap"><table>
      <thead><tr><th>#</th><th>Company</th><th>Role</th><th>Type</th><th>Eligible Excel</th><th>Ineligible Excel</th><th>Interest Excel</th><th>Placed Excel</th></tr></thead>
      <tbody>${opps.map((o,i) => `<tr>
        <td style="color:var(--text3)">${i+1}</td>
        <td style="font-weight:700;color:var(--text)">${esc(o.company_name)}</td>
        <td style="color:var(--text3)">${esc(o.job_role||'—')}</td>
        <td><span class="badge ${o.mandatory_status==='MANDATORY'?'badge-red':'badge-violet'}" style="font-size:10px">${o.mandatory_status}</span></td>
        <td><a href="export.php?type=eligible&id=${o.id}" class="btn btn-green btn-sm">⬇ Eligible</a></td>
        <td><a href="export.php?type=ineligible&id=${o.id}" class="btn btn-sm" style="background:rgba(225,29,72,.08);color:#fca5a5;border:1px solid rgba(225,29,72,.2)">⬇ Ineligible</a></td>
        <td>${o.mandatory_status==='OPTIONAL'?`<a href="export.php?type=interest&id=${o.id}" class="btn btn-secondary btn-sm">⬇ Interested</a>`:'<span style="color:var(--text3);font-size:11px">N/A</span>'}</td>
        <td><a href="export.php?type=placed&id=${o.id}" class="btn btn-sm" style="background:rgba(5,150,105,.1);color:#059669;border:1px solid rgba(5,150,105,.22)">⬇ Placed</a></td>
      </tr>`).join('')}</tbody>
    </table></div></div></div>
    <div style="margin-top:12px;text-align:right">
      <a href="export.php?type=placed_all" class="btn btn-primary btn-sm">⬇ All Placed Students (Combined)</a>
    </div>`;
  } catch (e) { c.innerHTML = '<div class="empty"><div class="empty-icon">⚠</div><p>' + esc(e.message) + '</p></div>'; }
}

// ── Interest page ─────────────────────────────────────────────────────────────
async function loadInterest() {
  const c = document.getElementById('interest-container');
  c.innerHTML = '<div class="empty"><div class="empty-icon">◷</div><p>Loading…</p></div>';
  try {
    const rows = await ajax('action=interest');
    if (!rows||!rows.length) { c.innerHTML = '<div class="empty"><div class="empty-icon">💡</div><p>No interest data yet</p></div>'; return; }
    c.innerHTML = `<div class="card"><div class="card-body"><div class="table-wrap"><table>
      <thead><tr><th>Company</th><th>Role</th><th>✅ Interested</th><th>❌ Not</th><th>⏳ Pending</th><th>Total</th><th>Download</th></tr></thead>
      <tbody>${rows.map(r => `<tr>
        <td style="font-weight:700;color:var(--text)">${esc(r.company_name)}</td>
        <td style="color:var(--text3)">${esc(r.job_role||'—')}</td>
        <td><span style="color:var(--green);font-weight:700">${r.yes||0}</span></td>
        <td><span style="color:var(--red)">${r.no_int||0}</span></td>
        <td><span style="color:var(--amber)">${r.pending||0}</span></td>
        <td>${r.total||0}</td>
        <td><a href="export.php?type=interest&id=${r.id}" class="btn btn-green btn-sm">⬇ Excel</a></td>
      </tr>`).join('')}</tbody>
    </table></div></div></div>`;
  } catch (e) { c.innerHTML = '<div class="empty"><div class="empty-icon">⚠</div><p>' + esc(e.message) + '</p></div>'; }
}

// ── Drive Modal ───────────────────────────────────────────────────────────────
async function openDrive(id) {
  const overlay = document.getElementById('modal');
  overlay.classList.add('open');
  document.getElementById('modal-title').textContent = 'Loading…';
  document.getElementById('modal-body').innerHTML = '<div class="typing" style="padding:20px"><span></span><span></span><span></span></div>';
  try {
    const [d, placedList] = await Promise.all([
      ajax(`action=eligibility&id=${id}`),
      ajax(`action=placed_students&id=${id}`).catch(() => []),
    ]);
    const o = d.opportunity || {}, stu = d.students || [];
    const el  = stu.filter(s => s.eligible);
    const inl = stu.filter(s => !s.eligible);
    const placed = Array.isArray(placedList) ? placedList : [];
    const placedIds = new Set(placed.map(p => p.student_id));

    // Fetch interested students for optional drives
    let interested = [];
    if (o.mandatory_status === 'OPTIONAL') {
      try { interested = await ajax(`action=interested_students&id=${id}`); } catch(e) {}
      if (!Array.isArray(interested)) interested = [];
    }

    document.getElementById('modal-title').textContent =
      o.company_name + (o.job_role ? ' — ' + o.job_role : '');

    document.getElementById('modal-body').innerHTML = `
      <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:16px">
        <span class="badge ${o.mandatory_status==='MANDATORY'?'badge-red':'badge-violet'}">${o.mandatory_status||''}</span>
        <span class="badge ${o.status==='ACTIVE'?'badge-green':'badge-amber'}">${o.status||''}</span>
        ${o.registration_deadline?`<span class="badge badge-cyan">📅 ${fmtDate(o.registration_deadline)}</span>`:''}
        ${o.salary_package?`<span class="badge badge-green" style="font-size:11px">💰 ${esc(o.salary_package)}</span>`:''}
      </div>

      <div class="elig-row" style="margin-bottom:16px;grid-template-columns:repeat(4,1fr)">
        <div class="elig-box ok"><div class="elig-num">${el.length}</div><div class="elig-lbl">Eligible</div></div>
        <div class="elig-box no"><div class="elig-num">${inl.length}</div><div class="elig-lbl">Ineligible</div></div>
        <div class="elig-box all"><div class="elig-num">${stu.length}</div><div class="elig-lbl">Total</div></div>
        <div class="elig-box" style="border-color:rgba(5,150,105,.25)">
          <div class="elig-num" style="color:#059669" id="modal-placed-count">${placed.length}</div>
          <div class="elig-lbl">Placed</div>
        </div>
      </div>

      <div style="display:flex;gap:8px;margin-bottom:16px;flex-wrap:wrap">
        <a href="export.php?type=eligible&id=${id}" class="btn btn-green btn-sm">⬇ Eligible Excel</a>
        <a href="export.php?type=ineligible&id=${id}" class="btn btn-sm" style="background:rgba(225,29,72,.08);color:#fca5a5;border:1px solid rgba(225,29,72,.2)">⬇ Ineligible Excel</a>
        ${o.mandatory_status==='OPTIONAL'?`<a href="export.php?type=interest&id=${id}" class="btn btn-secondary btn-sm">⬇ Interest Excel</a>`:''}
        <a href="export.php?type=placed&id=${id}" class="btn btn-sm" style="background:rgba(5,150,105,.12);color:#059669;border:1px solid rgba(5,150,105,.25)" id="modal-placed-dl">
          ⬇ Placed Excel${placed.length>0?' ('+placed.length+')':''}
        </a>
      </div>

      <div class="tab-row" id="modal-tabs">
        <button class="tab-btn active" onclick="switchTab('modal',0)">✅ Eligible (${el.length})</button>
        <button class="tab-btn" onclick="switchTab('modal',1)">❌ Ineligible (${inl.length})</button>
        ${o.mandatory_status==='OPTIONAL' ? `<button class="tab-btn" onclick="switchTab('modal',2)">🙋 Interested (${interested.length})</button>` : ''}
        <button class="tab-btn" onclick="switchTab('modal',${o.mandatory_status==='OPTIONAL'?3:2})">🏆 Placed (${placed.length})</button>
        <button class="tab-btn" onclick="switchTab('modal',${o.mandatory_status==='OPTIONAL'?4:3})">➕ Mark Placed</button>
      </div>

      <div id="modal-t0">${stuTableWithPlaced(el, true, placedIds, id)}</div>
      <div id="modal-t1" style="display:none">${stuTableIneligible(inl, placedIds)}</div>
      ${o.mandatory_status==='OPTIONAL' ? `<div id="modal-t2" style="display:none">${interestedTable(interested, placedIds)}</div>` : ''}
      <div id="modal-t${o.mandatory_status==='OPTIONAL'?3:2}" style="display:none">${placedTable(placed, id)}</div>
      <div id="modal-t${o.mandatory_status==='OPTIONAL'?4:3}" style="display:none">${markPlacedUI(el, id, o.salary_package||'', placedIds)}</div>`;
  } catch (e) {
    document.getElementById('modal-body').innerHTML = `<p style="color:var(--red)">${esc(e.message)}</p>`;
  }
}

function stuTableWithPlaced(rows, isEligible, placedIds, oppId) {
  if (!rows.length) return `<div class="empty"><div class="empty-icon">✅</div><p>None</p></div>`;
  return `<div class="table-wrap"><table>
    <thead><tr>
      <th>#</th><th>Name</th><th>USN</th><th>Dept</th><th>Batch</th><th>CGPA</th><th>Backlogs</th><th>Placed</th>
    </tr></thead>
    <tbody>${rows.map((r,i) => {
      const placedHere = placedIds.has(r.student_id||0);
      const placedElsewhere = !placedHere && (r.is_placed == 1 || r.is_placed === '1' || r.is_placed === true);
      let placedCell;
      if (placedHere) {
        placedCell = `<span style="color:#059669;font-weight:700;font-size:12px">✓ Placed</span>`;
      } else if (placedElsewhere) {
        const co = r.placed_company ? esc(r.placed_company) : 'another company';
        placedCell = `<span style="color:#d97706;font-weight:600;font-size:11px" title="Placed at ${co}">🏢 ${co}</span>`;
      } else {
        placedCell = `<span style="color:var(--text3);font-size:11px">—</span>`;
      }
      return `<tr>
        <td style="color:var(--text3)">${i+1}</td>
        <td style="font-weight:600;color:var(--text)">${esc(r.name||'')}</td>
        <td><code style="font-size:10.5px;color:var(--text3)">${esc(r.usn||'')}</code></td>
        <td>${esc(r.dept||'')}</td>
        <td>${r.batch||''}</td>
        <td>${cgpaBadge(r.CGPA)}</td>
        <td>${(r.backlogs||0)>0 ? `<span style="color:var(--red);font-weight:700">${r.backlogs}</span>` : '<span style="color:var(--green)">0</span>'}</td>
        <td>${placedCell}</td>
      </tr>`;
    }).join('')}</tbody>
  </table></div>`;
}

function stuTableIneligible(rows, placedIds) {
  if (!rows.length) return `<div class="empty"><div class="empty-icon">❌</div><p>None</p></div>`;
  return `<div class="table-wrap"><table>
    <thead><tr>
      <th>#</th><th>Name</th><th>USN</th><th>Dept</th><th>Batch</th><th>CGPA</th><th>Backlogs</th><th>Reason</th><th>Placed</th>
    </tr></thead>
    <tbody>${rows.map((r,i) => {
      const placedHere = placedIds && placedIds.has(r.student_id||0);
      const placedElsewhere = !placedHere && (r.is_placed == 1 || r.is_placed === '1' || r.is_placed === true);
      let placedCell;
      if (placedHere) {
        placedCell = `<span style="color:#059669;font-weight:700;font-size:12px">✓ Placed</span>`;
      } else if (placedElsewhere) {
        const co = r.placed_company ? esc(r.placed_company) : 'another company';
        placedCell = `<span style="color:#d97706;font-weight:600;font-size:11px" title="Placed at ${co}">🏢 ${co}</span>`;
      } else {
        placedCell = `<span style="color:var(--text3);font-size:11px">—</span>`;
      }
      return `<tr>
        <td style="color:var(--text3)">${i+1}</td>
        <td style="font-weight:600;color:var(--text)">${esc(r.name||'')}</td>
        <td><code style="font-size:10.5px;color:var(--text3)">${esc(r.usn||'')}</code></td>
        <td>${esc(r.dept||'')}</td>
        <td>${r.batch||''}</td>
        <td>${cgpaBadge(r.CGPA)}</td>
        <td>${(r.backlogs||0)>0 ? `<span style="color:var(--red);font-weight:700">${r.backlogs}</span>` : '<span style="color:var(--green)">0</span>'}</td>
        <td style="font-size:11px;max-width:180px">${shortReason(r.reason)}</td>
        <td>${placedCell}</td>
      </tr>`;
    }).join('')}</tbody>
  </table></div>`;
}

function interestedTable(rows, placedIds) {
  if (!rows.length) return `<div class="empty"><div class="empty-icon">🙋</div><p>No students have expressed interest yet.</p></div>`;
  return `<div class="table-wrap"><table>
    <thead><tr>
      <th>#</th><th>Name</th><th>USN</th><th>Dept</th><th>Batch</th><th>CGPA</th><th>Backlogs</th><th>Placed</th>
    </tr></thead>
    <tbody>${rows.map((r,i) => {
      const placedHere = placedIds && placedIds.has(r.student_id||0);
      const placedElsewhere = !placedHere && (r.is_placed == 1 || r.is_placed === '1' || r.is_placed === true);
      let placedCell;
      if (placedHere) {
        placedCell = `<span style="color:#059669;font-weight:700;font-size:12px">✓ Placed</span>`;
      } else if (placedElsewhere) {
        const co = r.placed_company ? esc(r.placed_company) : 'another company';
        placedCell = `<span style="color:#d97706;font-weight:600;font-size:11px" title="Placed at ${co}">🏢 ${co}</span>`;
      } else {
        placedCell = `<span style="color:var(--text3);font-size:11px">—</span>`;
      }
      return `<tr>
        <td style="color:var(--text3)">${i+1}</td>
        <td style="font-weight:600;color:var(--text)">${esc(r.name||'')}</td>
        <td><code style="font-size:10.5px;color:var(--text3)">${esc(r.usn||'')}</code></td>
        <td>${esc(r.dept||'')}</td>
        <td>${r.batch||''}</td>
        <td>${cgpaBadge(r.CGPA)}</td>
        <td>${(r.backlogs||0)>0 ? `<span style="color:var(--red);font-weight:700">${r.backlogs}</span>` : '<span style="color:var(--green)">0</span>'}</td>
        <td>${placedCell}</td>
      </tr>`;
    }).join('')}</tbody>
  </table></div>`;
}

function placedTable(rows, oppId) {
  if (!rows.length) return `<div class="empty"><div class="empty-icon">🏆</div><p>No placed students yet. Use the "Mark Placed" tab to record placements.</p></div>`;
  return `<div class="table-wrap"><table>
    <thead><tr>
      <th>#</th><th>Name</th><th>USN</th><th>Dept</th><th>Batch</th><th>CGPA</th><th></th>
    </tr></thead>
    <tbody>${rows.map((r,i) => `<tr>
      <td style="color:var(--text3)">${i+1}</td>
      <td style="font-weight:600;color:var(--text)">${esc(r.name||'')}</td>
      <td><code style="font-size:10.5px;color:var(--text3)">${esc(r.usn||'')}</code></td>
      <td>${esc(r.dept||'')}</td>
      <td>${r.batch||''}</td>
      <td>${cgpaBadge(r.cgpa||r.CGPA)}</td>
      <td>
        <button class="btn btn-sm" style="background:rgba(239,68,68,.1);color:var(--red);border:1px solid rgba(239,68,68,.2);font-size:10.5px"
          onclick="unmarkPlaced(${oppId},${r.student_id},this)">✕ Remove</button>
      </td>
    </tr>`).join('')}</tbody>
  </table></div>`;
}

function markPlacedUI(eligibleRows, oppId, defaultCtc, placedIds) {
  if (!eligibleRows.length) return `<div class="empty"><div class="empty-icon">👥</div><p>No eligible students for this drive</p></div>`;

  const rows = eligibleRows.map((r, i) => {
    const sid = r.student_id || 0;
    const isPlaced = placedIds && placedIds.has(sid);
    return `<tr id="mp-row-${sid}" class="${isPlaced ? 'mp-placed-row' : ''}">
      <td>
        <input type="checkbox" class="mp-chk" data-sid="${sid}"
          data-was-placed="${isPlaced ? '1' : '0'}"
          id="mp-chk-${sid}" ${isPlaced ? 'checked' : ''}
          onchange="toggleMpRow(this, ${oppId})">
      </td>
      <td style="color:var(--text3);font-size:12px">${i+1}</td>
      <td style="font-weight:600;color:var(--text)">${esc(r.name||'')}</td>
      <td><code style="font-size:10.5px;color:var(--text3)">${esc(r.usn||'')}</code></td>
      <td>${esc(r.dept||'')}</td>
      <td>${cgpaBadge(r.CGPA)}</td>
      <td id="mp-status-${sid}">
        ${isPlaced
          ? `<span style="color:#059669;font-size:11.5px;font-weight:700">✓ Placed</span>`
          : `<span style="color:var(--text3);font-size:11px">—</span>`}
      </td>
    </tr>`;
  }).join('');

  const alreadyPlaced = placedIds ? placedIds.size : 0;

  return `
    <div style="background:rgba(5,150,105,.06);border:1px solid rgba(5,150,105,.18);border-radius:var(--r2);padding:14px 16px;margin-bottom:14px">
      <div style="font-size:12.5px;font-weight:600;color:#059669;margin-bottom:8px">🏆 Mark / unmark students as placed for this drive</div>
      <div style="display:flex;align-items:center;gap:8px;flex-wrap:wrap">
        <button class="btn btn-sm" style="background:rgba(5,150,105,.12);color:#059669;border:1px solid rgba(5,150,105,.25)"
          onclick="selectAllMp(true)">Select All</button>
        <button class="btn btn-secondary btn-sm" onclick="selectAllMp(false)">Clear All</button>
        <span id="mp-sel-info-${oppId}" style="font-size:12px;color:var(--text3);margin-left:4px">
          ${alreadyPlaced} already placed — tick/untick to change
        </span>
      </div>
    </div>
    <div class="table-wrap" style="max-height:360px;overflow-y:auto;margin-bottom:14px">
      <table>
        <thead><tr>
          <th style="width:36px"><input type="checkbox" id="mp-chk-all" onchange="toggleAllMp(this)"></th>
          <th>#</th><th>Name</th><th>USN</th><th>Dept</th><th>CGPA</th><th>Status</th>
        </tr></thead>
        <tbody>${rows}</tbody>
      </table>
    </div>
    <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center">
      <button class="btn btn-primary" onclick="doMarkPlaced(${oppId})">🏆 Save Placement</button>
      <span style="font-size:11.5px;color:var(--text3)">✓ checked = placed &nbsp;·&nbsp; unchecked = remove</span>
    </div>
    <div id="mp-result-${oppId}" style="margin-top:10px"></div>
    <style>tr.mp-placed-row td { background: rgba(5,150,105,.04); }</style>`;
}

function selectAllMp(select) {
  document.querySelectorAll('.mp-chk').forEach(c => c.checked = select);
  updateMpSelInfo();
}
function toggleAllMp(master) {
  document.querySelectorAll('.mp-chk').forEach(c => c.checked = master.checked);
  updateMpSelInfo();
}
function toggleMpRow(chk, oppId) {
  const sid = parseInt(chk.dataset.sid);
  const row = document.getElementById(`mp-row-${sid}`);
  const statusCell = document.getElementById(`mp-status-${sid}`);
  if (row) row.classList.toggle('mp-placed-row', chk.checked);
  if (statusCell) {
    statusCell.innerHTML = chk.checked
      ? `<span style="color:#059669;font-size:11.5px;font-weight:700">✓ Placed</span>`
      : `<span style="color:var(--text3);font-size:11px">—</span>`;
  }
  updateMpSelInfo();
}
function updateMpSelInfo() {
  const checked = document.querySelectorAll('.mp-chk:checked').length;
  const info = document.querySelector('[id^="mp-sel-info-"]');
  if (info) info.textContent = `${checked} student(s) marked as placed`;
  const all = document.getElementById('mp-chk-all');
  if (all) {
    const total = document.querySelectorAll('.mp-chk').length;
    all.checked = checked > 0 && checked === total;
    all.indeterminate = checked > 0 && checked < total;
  }
}
document.addEventListener('change', e => { if (e.target.classList.contains('mp-chk')) updateMpSelInfo(); });

async function doMarkPlaced(oppId) {
  const allChks = [...document.querySelectorAll('.mp-chk')];
  if (!allChks.length) { showToast('No students in list'); return; }

  // Only send sids that are actually checked (mark placed)
  const toMark = allChks.filter(c => c.checked).map(c => parseInt(c.dataset.sid)).filter(Boolean);
  // Only unmark sids that are unchecked AND were previously placed (data-was-placed="1")
  const toUnmark = allChks.filter(c => !c.checked && c.dataset.wasPlaced === '1')
                          .map(c => parseInt(c.dataset.sid)).filter(Boolean);

  const res = document.getElementById(`mp-result-${oppId}`);
  res.innerHTML = '<span style="color:var(--text3)">⏳ Saving…</span>';

  try {
    let marked = 0, unmarked = 0;

    if (toMark.length) {
      const r = await fetch('ajax.php?action=mark_placed', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify({opportunity_id: oppId, student_ids: toMark})
      });
      const d = await r.json();
      if (d.error) { res.innerHTML = `<span style="color:var(--red)">❌ ${esc(d.error)}</span>`; return; }
      marked = (d.added || 0) + (d.skipped || 0);
    }

    for (const sid of toUnmark) {
      const r = await fetch('ajax.php?action=unmark_placed', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify({opportunity_id: oppId, student_id: sid})
      });
      const d = await r.json();
      if (d.removed) unmarked++;
    }

    res.innerHTML = `<span style="color:#059669">✅ ${marked} placed, ${unmarked} unmarked</span>`;
    showToast(`✅ Saved — ${marked} placed${unmarked ? ', ' + unmarked + ' removed' : ''}`);
    setTimeout(() => openDrive(oppId), 700);
  } catch(e) {
    res.innerHTML = `<span style="color:var(--red)">❌ ${esc(e.message)}</span>`;
  }
}

async function unmarkPlaced(oppId, studentId, btn) {
  if (!confirm('Remove this placement record?')) return;
  btn.disabled = true;
  try {
    const r = await fetch('ajax.php?action=unmark_placed', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({opportunity_id: oppId, student_id: studentId})
    });
    const d = await r.json();
    if (d.removed) {
      showToast('✅ Placement record removed');
      openDrive(oppId);
    } else {
      showToast('❌ Failed to remove');
      btn.disabled = false;
    }
  } catch(e) {
    showToast('❌ ' + e.message);
    btn.disabled = false;
  }
}
function closeModal() { document.getElementById('modal').classList.remove('open'); }
document.getElementById('modal').addEventListener('click', e => { if (e.target.id==='modal') closeModal(); });

// ── Settings ──────────────────────────────────────────────────────────────────
async function checkHealth() {
  const res = document.getElementById('health-result');
  const val = document.getElementById('api-status');
  const mode = document.getElementById('app-mode');
  if (!res) return;
  res.innerHTML = '<span style="color:var(--text3);font-size:12px">Checking API…</span>';
  try {
    const d = await ajax('action=health');
    const ok = d.api === 'ok';
    if (val) val.textContent = ok ? 'Online' : 'Degraded';
    if (mode && d.api_data) mode.textContent = d.api_data.dry_run ? 'DRY RUN' : 'LIVE';
    res.innerHTML = `<div style="background:${ok?'rgba(34,197,94,.08)':'rgba(239,68,68,.08)'};border:1px solid ${ok?'rgba(34,197,94,.2)':'rgba(239,68,68,.2)'};border-radius:var(--r2);padding:11px 14px;font-size:12.5px">
      <strong style="color:${ok?'var(--green)':'var(--red)'}">${ok?'✅ API Online':'⚠ API Unreachable'}</strong>
      <span style="color:var(--text3);margin-left:12px">DB: ${d.db} | API: ${d.api}${d.api_data?' | Mode: '+(d.api_data.dry_run?'DRY RUN':'LIVE'):''}</span>
    </div>`;
  } catch (e) {
    if (val) val.textContent = 'Offline';
    res.innerHTML = `<div style="background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:var(--r2);padding:11px 14px;font-size:12.5px">
      <strong style="color:var(--red)">❌ Cannot reach FastAPI on port 8000</strong>
    </div>`;
  }
}
async function triggerPoll() {
  showToast('⏳ Polling inbox…');
  try { const d = await ajaxPost('poll'); showToast('✅ Polled — ' + (d.processed?.length||0) + ' emails processed'); }
  catch (e) { showToast('❌ Poll failed'); }
}
async function triggerAlerts() {
  showToast('⏳ Checking alerts…');
  try { const d = await ajaxPost('alerts'); showToast('✅ Alerts: ' + (d.alerts_fired||0) + ' fired'); }
  catch (e) { showToast('❌ Failed'); }
}

// ── Toast ─────────────────────────────────────────────────────────────────────
let _toastTimer;
function showToast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg;
  t.classList.add('show');
  clearTimeout(_toastTimer);
  _toastTimer = setTimeout(() => t.classList.remove('show'), 3500);
}

// ── Utilities ─────────────────────────────────────────────────────────────────
function shortReason(reason) {
  if (!reason) return '<span style="color:#b07090">—</span>';
  const parts = reason.split(/;\s*/);
  const tags = [];
  for (const p of parts) {
    const t = p.trim();
    if (!t) continue;
    if (/dept.*match|department.*match/i.test(t))           tags.push({label:'Dept ✓', ok:true});
    else if (/dept.*not|department.*not|not.*eligible/i.test(t)) tags.push({label:'Dept ✗', ok:false});
    else if (/cgpa.*>=|>=.*cgpa/i.test(t))                  tags.push({label:'CGPA ✓', ok:true});
    else if (/cgpa.*<|cgpa.*below|cgpa.*is below/i.test(t)) {
      const m = t.match(/cgpa\s+([\d.]+)/i);
      tags.push({label: m ? `CGPA ${m[1]} ✗` : 'CGPA ✗', ok:false});
    }
    else if (/backlogs?\s+\d+\s+<=|backlogs?\s+0/i.test(t)) tags.push({label:'Backlog ✓', ok:true});
    else if (/backlogs?\s+\d+\s+(exceed|>)/i.test(t))       tags.push({label:'Backlog ✗', ok:false});
    else if (/batch.*match/i.test(t))                       tags.push({label:'Batch ✓', ok:true});
    else if (/batch.*not|not.*batch/i.test(t))              tags.push({label:'Batch ✗', ok:false});
    else if (/10th.*>=|>=.*10th/i.test(t))                  tags.push({label:'10th ✓', ok:true});
    else if (/10th.*below|10th.*is below|10th.*</i.test(t)) tags.push({label:'10th ✗', ok:false});
    else if (/12th.*>=|>=.*12th/i.test(t))                  tags.push({label:'12th ✓', ok:true});
    else if (/12th.*below|12th.*unknown/i.test(t))          tags.push({label:'12th N/A', ok:null});
    else if (/diploma.*>=|>=.*diploma/i.test(t))            tags.push({label:'Dip ✓', ok:true});
    else if (/diploma.*below|diploma.*unknown/i.test(t))    tags.push({label:'Dip N/A', ok:null});
  }
  if (!tags.length) return '<span style="color:#b07090;font-size:11px">—</span>';
  return tags.map(t => {
    const color = t.ok === true  ? '#059669'
                : t.ok === false ? '#c0155a'
                : '#b07090';
    const bg    = t.ok === true  ? 'rgba(5,150,105,.1)'
                : t.ok === false ? 'rgba(192,21,90,.1)'
                : 'rgba(180,112,144,.1)';
    return `<span style="display:inline-block;padding:1px 7px;border-radius:99px;font-size:10.5px;font-weight:600;background:${bg};color:${color};margin:1px 2px;white-space:nowrap">${esc(t.label)}</span>`;
  }).join('');
}

function esc(s) {
  const d = document.createElement('div');
  d.textContent = s == null ? '' : String(s);
  return d.innerHTML;
}
function enc(s) { return encodeURIComponent(s || ''); }
function fmtDate(s) {
  if (!s) return '—';
  try { return new Date(s).toLocaleDateString('en-IN', {day:'2-digit',month:'short',year:'numeric'}); }
  catch { return s; }
}
function fmtMobile(m) {
  if (!m) return '—';
  const d = m.replace(/\D/g, '');
  const n = d.length===12 && d.startsWith('91') ? d.slice(2) : d;
  return n.length===10 ? n : (n || '—');
}
function cgpaBadge(v) {
  if (v == null) return '<span style="color:var(--text3)">—</span>';
  const n = parseFloat(v);
  const cls = n >= 8 ? 'cg-hi' : n >= 6.5 ? 'cg-md' : 'cg-lo';
  return `<span class="cgpa-badge ${cls}">${n.toFixed(2)}</span>`;
}

// Init
checkHealth();
</script>
<!-- Update Student Modal -->
<div class="modal-overlay" id="update-modal">
  <div class="modal-box" style="max-width:600px">
    <div class="modal-head">
      <div class="modal-title">✏ Update Student Data</div>
      <button class="modal-close" onclick="closeUpdateModal()">✕</button>
    </div>
    <div class="modal-body">
      <div style="margin-bottom:14px">
        <label style="font-size:12px;color:var(--text3);font-weight:600;display:block;margin-bottom:6px">Select Student (USN)</label>
        <select class="inp" id="upd-usn" style="width:100%" onchange="onStudentSelect()">
          <option value="">— Select student —</option>
        </select>
      </div>
      <div id="upd-info" style="display:none;padding:10px 12px;background:var(--surface3);border-radius:var(--r2);margin-bottom:14px;font-size:12.5px"></div>
      <div style="margin-bottom:14px">
        <label style="font-size:12px;color:var(--text3);font-weight:600;display:block;margin-bottom:6px">Field to Update</label>
        <select class="inp" id="upd-field" style="width:100%" onchange="onFieldSelect()">
          <option value="">— Select field —</option>
        </select>
      </div>
      <div id="upd-enc-note" style="display:none;padding:8px 12px;background:rgba(239,68,68,.08);border:1px solid rgba(239,68,68,.2);border-radius:var(--r2);font-size:12px;color:#fca5a5;margin-bottom:12px">
        🔒 This is a sensitive field. It will be encrypted using AES-256-GCM before storage.
      </div>
      <div style="margin-bottom:16px">
        <label style="font-size:12px;color:var(--text3);font-weight:600;display:block;margin-bottom:6px">New Value</label>
        <input class="inp" type="text" id="upd-value" placeholder="Enter new value…" style="width:100%">
      </div>
      <div style="display:flex;gap:10px">
        <button class="btn btn-primary" onclick="doUpdate()">💾 Save Update</button>
        <button class="btn btn-secondary" onclick="closeUpdateModal()">Cancel</button>
      </div>
      <div id="upd-result" style="margin-top:12px"></div>
    </div>
  </div>
</div>

<script>
// ── Upload page data ──────────────────────────────────────────────────────────
let uploadFiles  = {full: null, part: null};
let uploadFields = [];

function handleDrop(e, mode) {
  e.preventDefault();
  const f = e.dataTransfer.files[0];
  if (f) { uploadFiles[mode] = f; showPreview(mode, f); }
}

function previewUpload(mode, input) {
  const f = input.files[0];
  if (f) { uploadFiles[mode] = f; showPreview(mode, f); }
}

function showPreview(mode, file) {
  document.getElementById(mode+'-fname').textContent = file.name + ' (' + (file.size/1024).toFixed(1) + ' KB)';
  document.getElementById(mode+'-preview').style.display = 'block';
  // Show file name in drop zone
  const drop = document.getElementById(mode+'-drop');
  drop.querySelector('.upload-label').textContent = file.name;
}

function clearUpload(mode) {
  uploadFiles[mode] = null;
  document.getElementById(mode+'-preview').style.display = 'none';
  document.getElementById(mode+'-result').innerHTML = '';
  document.getElementById(mode+'-file').value = '';
  document.getElementById(mode+'-drop').querySelector('.upload-label').textContent = 'Click or drag Excel file here';
}

async function doUpload(mode) {
  const file = uploadFiles[mode];
  if (!file) { showToast('Please select a file first'); return; }

  const resEl = document.getElementById(mode+'-result');
  resEl.innerHTML = '<span style="color:var(--text3)">⏳ Uploading and processing…</span>';

  const fd = new FormData();
  fd.append('excel', file);
  fd.append('type', mode === 'full' ? 'full' : 'partial');

  try {
    const r = await fetch('upload.php', { method:'POST', body:fd });
    const d = await r.json();

    if (d.error) {
      resEl.innerHTML = `<div style="background:rgba(239,68,68,.1);border:1px solid rgba(239,68,68,.25);border-radius:var(--r2);padding:12px;font-size:12.5px;color:var(--red)">❌ ${esc(d.error)}</div>`;
      return;
    }

    const color = 'rgba(34,197,94,.1)';
    const border = 'rgba(34,197,94,.25)';
    let html = `<div style="background:${color};border:1px solid ${border};border-radius:var(--r2);padding:12px;font-size:12.5px">
      <strong style="color:var(--green)">✅ ${esc(d.message)}</strong><br>
      <span style="color:var(--text3)">`;
    if (mode === 'full') html += `New: ${d.inserted} &nbsp;·&nbsp; Updated: ${d.updated} &nbsp;·&nbsp; Skipped: ${d.skipped}`;
    else html += `Updated: ${d.updated} &nbsp;·&nbsp; Not found: ${d.not_found} &nbsp;·&nbsp; Skipped: ${d.skipped}`;
    html += '</span>';
    if (d.errors && d.errors.length) {
      html += `<br><details style="margin-top:6px"><summary style="cursor:pointer;font-size:11.5px;color:var(--amber)">⚠ ${d.errors.length} warnings</summary>
        <div style="margin-top:6px;font-size:11px;color:var(--text3)">${d.errors.map(e=>esc(e)).join('<br>')}</div></details>`;
    }
    // Column mapping table
    if (d.header_map && Object.keys(d.header_map).length) {
      const mapped   = Object.entries(d.header_map).filter(([k,v]) => v !== '(skipped)');
      const skippedH = Object.entries(d.header_map).filter(([k,v]) => v === '(skipped)');
      html += `<details style="margin-top:8px"><summary style="cursor:pointer;font-size:11.5px;color:var(--text2);font-weight:600">
        📋 Column Mapping (${mapped.length} mapped, ${skippedH.length} skipped)
      </summary>
      <div style="margin-top:8px;overflow-x:auto">
        <table style="width:100%;border-collapse:collapse;font-size:11px">
          <thead><tr>
            <th style="text-align:left;padding:4px 8px;background:rgba(192,21,90,.06);color:var(--text3);font-weight:700;border-bottom:1px solid rgba(192,21,90,.12)">Excel Column</th>
            <th style="text-align:left;padding:4px 8px;background:rgba(192,21,90,.06);color:var(--text3);font-weight:700;border-bottom:1px solid rgba(192,21,90,.12)">→ DB Column</th>
          </tr></thead>
          <tbody>
            ${mapped.map(([k,v]) => `<tr>
              <td style="padding:3px 8px;border-bottom:1px solid rgba(192,21,90,.06);color:var(--text2)">${esc(k)}</td>
              <td style="padding:3px 8px;border-bottom:1px solid rgba(192,21,90,.06);color:var(--green);font-family:monospace">${esc(v)}</td>
            </tr>`).join('')}
            ${skippedH.map(([k]) => `<tr>
              <td style="padding:3px 8px;border-bottom:1px solid rgba(192,21,90,.04);color:var(--text3);font-style:italic">${esc(k)}</td>
              <td style="padding:3px 8px;border-bottom:1px solid rgba(192,21,90,.04);color:var(--text3)">— skipped —</td>
            </tr>`).join('')}
          </tbody>
        </table>
      </div></details>`;
    }
    html += '</div>';
    resEl.innerHTML = html;
    showToast('✅ ' + d.message);
    clearUpload(mode);
  } catch(err) {
    resEl.innerHTML = `<div style="color:var(--red);font-size:12.5px">❌ ${esc(err.message)}</div>`;
  }
}

// ── Update Student Modal ──────────────────────────────────────────────────────
let studentList = [];

async function openUpdateModal() {
  // Load students and fields
  try {
    const [sRes, fRes] = await Promise.all([
      fetch('upload.php?action=usn_list'),
      fetch('upload.php?action=student_fields')
    ]);
    studentList   = await sRes.json();
    uploadFields  = await fRes.json();

    // Populate USN dropdown
    const sel = document.getElementById('upd-usn');
    sel.innerHTML = '<option value="">— Select student —</option>' +
      studentList.map(s => `<option value="${s.id}" data-name="${esc(s.name)}" data-usn="${esc(s.usn)}" data-dept="${esc(s.dept||'')}">
        ${esc(s.usn)} — ${esc(s.name)}
      </option>`).join('');

    // Populate field dropdown
    const fsel = document.getElementById('upd-field');
    fsel.innerHTML = '<option value="">— Select field —</option>' +
      uploadFields.map(f => `<option value="${esc(f.key)}" data-sensitive="${f.sensitive?'1':'0'}">
        ${esc(f.label)}${f.sensitive?' 🔒':''}
      </option>`).join('');

    document.getElementById('upd-info').style.display = 'none';
    document.getElementById('upd-enc-note').style.display = 'none';
    document.getElementById('upd-value').value = '';
    document.getElementById('upd-result').innerHTML = '';
    document.getElementById('update-modal').classList.add('open');
  } catch(e) {
    showToast('❌ Failed to load: ' + e.message);
  }
}

function closeUpdateModal() {
  document.getElementById('update-modal').classList.remove('open');
}

function onStudentSelect() {
  const sel  = document.getElementById('upd-usn');
  const opt  = sel.options[sel.selectedIndex];
  const info = document.getElementById('upd-info');
  if (!sel.value) { info.style.display = 'none'; return; }
  info.style.display = 'block';
  info.innerHTML = `<strong>USN:</strong> ${opt.dataset.usn} &nbsp;·&nbsp; <strong>Name:</strong> ${opt.dataset.name} &nbsp;·&nbsp; <strong>Dept:</strong> ${opt.dataset.dept||'—'}`;
}

function onFieldSelect() {
  const sel  = document.getElementById('upd-field');
  const opt  = sel.options[sel.selectedIndex];
  const note = document.getElementById('upd-enc-note');
  note.style.display = opt.dataset.sensitive === '1' ? 'block' : 'none';
}

async function doUpdate() {
  const id    = document.getElementById('upd-usn').value;
  const field = document.getElementById('upd-field').value;
  const value = document.getElementById('upd-value').value.trim();
  const res   = document.getElementById('upd-result');

  if (!id)    { showToast('Please select a student'); return; }
  if (!field) { showToast('Please select a field');   return; }
  if (!value) { showToast('Please enter a value');    return; }

  res.innerHTML = '<span style="color:var(--text3)">⏳ Saving…</span>';

  try {
    const r = await fetch('upload.php?type=update', {
      method: 'POST',
      headers: {'Content-Type':'application/json'},
      body: JSON.stringify({id: parseInt(id), field, value})
    });
    const d = await r.json();

    if (d.error) {
      res.innerHTML = `<div style="color:var(--red);font-size:12.5px">❌ ${esc(d.error)}</div>`;
      return;
    }

    const encNote = d.encrypted ? ' <span style="color:var(--red);font-size:11px">🔒 Encrypted</span>' : '';
    res.innerHTML = `<div style="background:rgba(34,197,94,.1);border:1px solid rgba(34,197,94,.25);border-radius:var(--r2);padding:11px 14px;font-size:12.5px">
      <strong style="color:var(--green)">✅ ${esc(d.message)}</strong>${encNote}
    </div>`;
    showToast('✅ ' + d.message);
    document.getElementById('upd-value').value = '';

    // Reload students if name/key field changed
    if (['name','dept','batch','CGPA'].includes(field)) loadStudents();
  } catch(e) {
    res.innerHTML = `<div style="color:var(--red);font-size:12.5px">❌ ${esc(e.message)}</div>`;
  }
}

document.getElementById('update-modal').addEventListener('click', e => {
  if (e.target.id === 'update-modal') closeUpdateModal();
});
</script>

</body>
</html>
