<?php
declare(strict_types=1);

require_once __DIR__ . '/app/bootstrap.php';
require_once __DIR__ . '/app/Settings.php';
require_once __DIR__ . '/app/SpinService.php';

$code = strtoupper(trim((string)($_GET['code'] ?? '')));
if (!preg_match('/^SC-[A-Z0-9-]{4,24}$/', $code)) {
    http_response_code(404); echo 'Coupon not found.'; exit;
}
rate_limit('coupon_download', 30, 300);
$settings = load_settings(db());
$stmt = db()->prepare('SELECT * FROM spins WHERE code = ? LIMIT 1');
$stmt->execute([$code]);
$row = $stmt->fetch();
if (!$row) { http_response_code(404); echo 'Coupon not found.'; exit; }

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self' 'unsafe-inline'; script-src 'self' 'unsafe-inline'; form-action 'none'; base-uri 'self'; frame-ancestors 'none'");
$logo = file_exists(__DIR__ . '/public/assets/img/logo.webp') ? 'public/assets/img/logo.webp' : '';
?>
<!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex,nofollow"><title>Coupon <?= h($code) ?></title><style>
body{margin:0;background:#100E0C;color:#F8EDDA;font-family:system-ui,sans-serif;display:grid;place-items:center;min-height:100vh;padding:16px}
.wrap{width:min(420px,100%)}canvas{width:100%;height:auto;display:block;border-radius:16px;box-shadow:0 16px 40px rgba(0,0,0,.6)}.actions{display:grid;gap:10px;margin-top:16px}
button{min-height:46px;border-radius:999px;border:1px solid rgba(229,189,117,.4);background:linear-gradient(135deg,#F8EDDA,#E5BD75,#B98A4E);color:#171411;font-weight:700}.hint{font-size:12px;color:#D8C5AA;text-align:center}
</style></head><body><div class="wrap"><canvas id="couponCanvas" width="1200" height="1600"></canvas><div class="actions"><button id="downloadBtn" type="button">Save Coupon PNG</button><button id="fallbackBtn" type="button">Open image in new tab</button><p class="hint">On some mobile browsers, use Share or long-press the image to save. Downloading does not change coupon status.</p></div></div>
<script>
const D = {
  brand: <?= json_encode((string)$settings['brand_name'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
  tagline: <?= json_encode((string)$settings['tagline'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
  logo: <?= json_encode($logo, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
  code: <?= json_encode($code, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
  prize: <?= json_encode((string)$row['prize_label'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>,
  details: <?= json_encode((string)$row['prize_details'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>,
  min: <?= json_encode('₹' . inr_format_paise((int)$row['min_spend_paise']), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>,
  expiry: <?= json_encode(ist_display((string)$row['expires_at'],'d M Y, h:i A'), JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT) ?>,
  store: <?= json_encode((string)$settings['store_address'], JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_UNESCAPED_UNICODE) ?>
};
const canvas = document.getElementById('couponCanvas');
const ctx = canvas.getContext('2d');
function wrapText(text, x, y, maxWidth, lineHeight, maxLines){
  const words = String(text).split(/\s+/); let line='', lines=[];
  for(const word of words){ const test=line?line+' '+word:word; if(ctx.measureText(test).width>maxWidth && line){ lines.push(line); line=word; } else line=test; }
  if(line) lines.push(line);
  lines = lines.slice(0,maxLines);
  lines.forEach((l,i)=>ctx.fillText(l,x,y+i*lineHeight));
  return y+lines.length*lineHeight;
}
function draw(){
  const w=canvas.width,h=canvas.height;
  const g=ctx.createLinearGradient(0,0,w,h); g.addColorStop(0,'#100E0C'); g.addColorStop(.5,'#28221C'); g.addColorStop(1,'#100E0C');
  ctx.fillStyle=g; ctx.fillRect(0,0,w,h);
  ctx.strokeStyle='rgba(229,189,117,.65)'; ctx.lineWidth=8; ctx.strokeRect(30,30,w-60,h-60);
  ctx.strokeStyle='rgba(248,237,218,.25)'; ctx.lineWidth=2; ctx.strokeRect(54,54,w-108,h-108);
  ctx.textAlign='center'; ctx.fillStyle='#E5BD75'; ctx.font='700 44px Georgia, serif'; ctx.fillText(D.brand,w/2,170);
  ctx.fillStyle='#D8C5AA'; ctx.font='26px system-ui, sans-serif'; ctx.fillText(D.tagline,w/2,214);
  const img=new Image();
  function rest(){ ctx.textAlign='center'; ctx.fillStyle='#F8EDDA'; ctx.font='700 72px Georgia, serif'; wrapText(D.prize,w/2,430,w-180,86,3);
    ctx.fillStyle='#D8C5AA'; ctx.font='30px system-ui, sans-serif'; wrapText(D.details,w/2,720,w-200,42,2);
    ctx.fillStyle='#E5BD75'; ctx.font='700 92px Georgia, serif'; ctx.fillText(D.code,w/2,930);
    ctx.strokeStyle='rgba(229,189,117,.4)'; ctx.lineWidth=3; ctx.beginPath(); ctx.moveTo(140,1005); ctx.lineTo(w-140,1005); ctx.stroke();
    ctx.textAlign='left'; ctx.fillStyle='#D8C5AA'; ctx.font='28px system-ui, sans-serif';
    ctx.fillText('Valid until: '+D.expiry,150,1080); ctx.fillText('Min. eligible purchase: '+D.min,150,1135);
    wrapText('Redeem at '+D.store,150,1200,w-300,38,3);
    ctx.textAlign='center'; ctx.fillStyle='#96703E'; ctx.font='24px system-ui, sans-serif'; ctx.fillText('Single-use in-store coupon. Not exchangeable for cash.',w/2,1500);
  }
  img.onload=function(){ const s=Math.min(230,img.width,img.height); ctx.drawImage(img,w/2-s/2,245,s,s); rest(); };
  img.onerror=rest;
  img.src=D.logo || 'data:,';
}
draw();
function fileName(){ return 'Sangita-Coupon-'+D.code+'.png'; }
document.getElementById('downloadBtn').addEventListener('click',function(){
  try{ canvas.toBlob(function(blob){ if(!blob){ window.open(canvas.toDataURL('image/png'),'_blank'); return; } const url=URL.createObjectURL(blob); const a=document.createElement('a'); a.href=url; a.download=fileName(); document.body.appendChild(a); a.click(); a.remove(); setTimeout(function(){URL.revokeObjectURL(url);},1500); },'image/png'); }
  catch(e){ window.open(canvas.toDataURL('image/png'),'_blank'); }
});
document.getElementById('fallbackBtn').addEventListener('click',function(){ window.open(canvas.toDataURL('image/png'),'_blank'); });
</script></body></html>
