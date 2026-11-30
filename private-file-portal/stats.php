<?php
declare(strict_types=1);
session_start();
if (empty($_SESSION['portal_authenticated'])) { header('Location: index.php'); exit; }
$logFile = __DIR__ . '/data/activity.jsonl'; $events = [];
if (is_file($logFile) && is_readable($logFile)) {
    $handle = fopen($logFile, 'rb');
    if ($handle) { while (($line = fgets($handle)) !== false) { $row = json_decode($line, true); if (is_array($row) && isset($row['file'], $row['action'], $row['at'])) $events[] = $row; } fclose($handle); }
}
$summary=[]; $totalViews=0; $totalDownloads=0; $downloadDurationTotal=0; $timedDownloads=0;
foreach ($events as $event) { $file=(string)$event['file']; if (!isset($summary[$file])) $summary[$file]=['views'=>0,'downloads'=>0,'last'=>null,'duration_total'=>0,'timed_downloads'=>0]; if ($event['action']==='view') {$summary[$file]['views']++;$totalViews++;} if ($event['action']==='download') {$summary[$file]['downloads']++;$totalDownloads++; if (isset($event['duration_ms']) && is_numeric($event['duration_ms'])) { $ms=max(0,(int)$event['duration_ms']); $summary[$file]['duration_total']+=$ms; $summary[$file]['timed_downloads']++; $downloadDurationTotal+=$ms; $timedDownloads++; }} if ($summary[$file]['last']===null || strcmp((string)$event['at'],(string)$summary[$file]['last'])>0) $summary[$file]['last']=$event['at']; }
$recent=array_slice(array_reverse($events),0,100);
function h(string $v): string { return htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
function duration(?int $ms): string { if ($ms === null) return '—'; if ($ms < 1000) return $ms . ' ms'; $seconds=$ms/1000; if ($seconds < 60) return number_format($seconds, 2) . ' s'; $minutes=(int)floor($seconds/60); return $minutes . 'm ' . number_format($seconds-($minutes*60), 1) . 's'; }
function dt(?string $v): string { if (!$v) return '—'; try { return (new DateTime($v))->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('d M Y, H:i'); } catch (Throwable $e) { return $v; } }
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="theme-color" content="#0b1220"><title>File Activity | Private File Portal</title>
<style>
:root{color-scheme:dark;--bg:#0b1220;--panel:#17263a;--panel2:#1c2d43;--line:#2a3b52;--muted:#9aabc1;--text:#f4f7fb;--blue:#2878e8;--blue2:#60a5fa;--green:#34d399}*{box-sizing:border-box}body{margin:0;min-height:100vh;background:radial-gradient(ellipse at 50% -20%,#1a3150 0,transparent 48%),var(--bg);font-family:Inter,ui-sans-serif,system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif;color:var(--text);padding:24px 16px}.shell{max-width:1000px;margin:0 auto}.top{display:flex;align-items:center;justify-content:space-between;padding:8px 2px 20px;border-bottom:1px solid var(--line)}.brand{display:flex;align-items:center;gap:12px;font-weight:800;letter-spacing:.04em}.logo{width:42px;height:42px;border-radius:13px;background:#19345b;display:grid;place-items:center;color:var(--blue2);font-size:22px}.link{color:#9bc8ff;text-decoration:none;font-size:13px;font-weight:700}.hero{text-align:center;padding:34px 10px 26px}.hero h1{font-size:clamp(26px,5vw,36px);margin:0 0 8px;letter-spacing:-.04em}.muted{color:var(--muted);font-size:13px}.cards{display:grid;grid-template-columns:repeat(4,1fr);gap:12px;margin:0 0 22px}.card{background:linear-gradient(145deg,var(--panel2),var(--panel));border:1px solid #263950;border-radius:16px;padding:18px}.label{font-size:11px;letter-spacing:.08em;color:var(--muted);font-weight:800}.number{font-size:30px;font-weight:850;margin-top:7px}.number.blue{color:var(--blue2)}.number.green{color:var(--green)}.panel{background:var(--panel);border:1px solid var(--line);border-radius:17px;padding:18px;margin:14px 0}.panel h2{font-size:13px;letter-spacing:.1em;margin:0 0 14px}.table-wrap{overflow-x:auto}table{width:100%;border-collapse:collapse;font-size:13px;min-width:580px}th{text-align:left;color:var(--muted);font-size:10px;letter-spacing:.08em;padding:10px 8px;border-bottom:1px solid var(--line)}td{padding:13px 8px;border-bottom:1px solid #26364a}tr:last-child td{border-bottom:0}.pill{display:inline-block;padding:5px 8px;border-radius:20px;font-size:10px;font-weight:800;letter-spacing:.05em}.view{background:#203d60;color:#a9d1ff}.download{background:#123b35;color:#6ee7b7}.empty{text-align:center;padding:26px;color:var(--muted);font-size:13px}.footer{text-align:center;border-top:1px solid var(--line);margin-top:28px;padding:20px 8px 8px;color:var(--muted);font-size:12px}.footer strong{display:block;color:#e8eef7;font-size:14px;letter-spacing:.08em;margin-bottom:4px}@media(max-width:760px){.cards{grid-template-columns:1fr 1fr}}@media(max-width:620px){body{padding:18px 12px}.cards{grid-template-columns:1fr 1fr}.card:last-child{grid-column:auto}.card{padding:14px}.number{font-size:26px}.panel{padding:14px}.hero{padding-top:28px}}

:root[data-theme="light"]{color-scheme:light;--bg:#f3f6fb;--panel:#fff;--panel2:#f7f9fc;--line:#d8e0eb;--muted:#64748b;--text:#172033;--blue2:#2563eb;--green:#059669}
:root[data-theme="light"] body{background:radial-gradient(ellipse at 50% -20%,#dce9fb 0,transparent 52%),var(--bg);color:var(--text)}
:root[data-theme="light"] .logo{background:#e4efff;color:#2563eb}
:root[data-theme="light"] .link{color:#2457a6}
:root[data-theme="light"] .card{background:linear-gradient(145deg,#fff,#f7f9fc);border-color:#d8e0eb}
:root[data-theme="light"] .panel{background:#fff;border-color:#d8e0eb}
:root[data-theme="light"] td{border-color:#e2e8f0}
:root[data-theme="light"] .view{background:#e5efff;color:#2457a6}
:root[data-theme="light"] .download{background:#d1fae5;color:#047857}
:root[data-theme="light"] .footer strong{color:#24364f}
:root[data-theme="light"] .theme-select{background:#fff!important;color:#172033!important;border-color:#cbd5e1!important}

</style></head><body><div class="shell">
<header class="top"><div class="brand"><div class="logo">⬡</div><div>PRIVATE FILE PORTAL</div></div><div style="display:flex;align-items:center;gap:14px;flex-wrap:wrap;justify-content:flex-end"><label class="muted" for="themeSelect">THEME</label><select class="theme-select" id="themeSelect" style="padding:8px 10px;border-radius:8px;border:1px solid #45617f;background:#1b2d43;color:#dbeafe"><option value="system">Follow device</option><option value="light">Light</option><option value="dark">Dark</option></select><a class="link" href="index.php">← BACK TO FILES</a></div></header>
<section class="hero"><h1>File Activity Dashboard</h1><div class="muted">Views, downloads and server-side download delivery times</div></section>
<section class="cards"><div class="card"><div class="label">TOTAL FILE VIEWS</div><div class="number blue"><?= number_format($totalViews) ?></div></div><div class="card"><div class="label">TOTAL DOWNLOADS</div><div class="number green"><?= number_format($totalDownloads) ?></div></div><div class="card"><div class="label">RECORDED EVENTS</div><div class="number"><?= number_format(count($events)) ?></div></div><div class="card"><div class="label">AVG. DOWNLOAD TIME</div><div class="number"><?= $timedDownloads ? h(duration((int)round($downloadDurationTotal/$timedDownloads))) : '—' ?></div></div></section>
<section class="panel"><h2>ACTIVITY BY FILE</h2><div class="table-wrap"><table><thead><tr><th>FILE</th><th>VIEWS</th><th>DOWNLOADS</th><th>AVG. DOWNLOAD TIME</th><th>LAST ACCESSED</th></tr></thead><tbody>
<?php if (!$summary): ?><tr><td colspan="5" class="empty">No activity recorded yet. Events will appear when someone views or downloads a file.</td></tr><?php else: foreach ($summary as $name=>$stats): ?><tr><td><?= h((string)$name) ?></td><td><?= number_format($stats['views']) ?></td><td><?= number_format($stats['downloads']) ?></td><td><?= $stats['timed_downloads'] ? h(duration((int)round($stats['duration_total']/$stats['timed_downloads']))) : '—' ?></td><td><?= h(dt($stats['last'])) ?></td></tr><?php endforeach; endif; ?>
</tbody></table></div></section>
<section class="panel"><h2>RECENT ACTIVITY <span class="muted" style="font-weight:400;letter-spacing:0">(latest 100 events)</span></h2><div class="table-wrap"><table><thead><tr><th>DATE &amp; TIME</th><th>FILE</th><th>ACTION</th><th>DOWNLOAD TIME</th></tr></thead><tbody>
<?php if (!$recent): ?><tr><td colspan="4" class="empty">Nothing to show yet.</td></tr><?php else: foreach ($recent as $event): ?><tr><td><?= h(dt((string)$event['at'])) ?></td><td><?= h((string)$event['file']) ?></td><td><span class="pill <?= $event['action']==='download'?'download':'view' ?>"><?= strtoupper(h((string)$event['action'])) ?></span></td><td><?= $event['action']==='download' && isset($event['duration_ms']) && is_numeric($event['duration_ms']) ? h(duration((int)$event['duration_ms'])) : '—' ?></td></tr><?php endforeach; endif; ?>
</tbody></table></div></section>
<footer class="footer">Hosted on <strong style="display:inline;color:#9bc8ff;font-size:inherit;letter-spacing:0">bichet.co.za</strong><div style="margin-top:12px"><strong>BTM-SA</strong>Border Technology Maintenance</div><div style="margin-top:10px;font-size:11px;color:#71839a">Designed by BTM-SA © <?= date('Y') ?></div></footer>
</div><script>
(() => {
  const key = 'fileportal-theme';
  const select = document.getElementById('themeSelect');
  const saved = localStorage.getItem(key) || 'system';
  const apply = value => {
    const mode = value === 'system' ? (window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light') : value;
    document.documentElement.dataset.theme = mode;
  };
  apply(saved);
  if (select) {
    select.value = saved;
    select.addEventListener('change', () => {
      localStorage.setItem(key, select.value);
      apply(select.value);
    });
  }
  window.matchMedia('(prefers-color-scheme: dark)').addEventListener('change', () => {
    if ((localStorage.getItem(key) || 'system') === 'system') apply('system');
  });
})();
</script>
</body></html>