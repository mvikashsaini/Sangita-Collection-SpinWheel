(function(){
  'use strict';
  const cfg = window.SANGITA_CONFIG || {};
  let existing = window.SANGITA_EXISTING || null;
  const csrf = window.SANGITA_CSRF || '';
  const prizes = Array.isArray(cfg.prizes) ? cfg.prizes : [];
  const reduceMotion = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  const $ = (id) => document.getElementById(id);
  const spinBtn = $('spinBtn'), spinHubBtn = $('spinHubBtn'), spinLabel = $('spinBtnLabel');
  const detailsModal = $('detailsModal'), resultModal = $('resultModal');
  const nameInput = $('nameInput'), phoneInput = $('phoneInput'), consentInput = $('consentInput');
  const detailsError = $('detailsError');
  const termsToggle = $('termsToggle'), termsPanel = $('termsPanel');
  const soundToggle = $('soundToggle'), soundLabel = $('soundLabel');
  const canvas = $('wheelCanvas');

  let currentResult = null;
  let spinning = false;
  let audioCtx = null;

  function getStorage(key, fallback){
    try { const v = localStorage.getItem(key); return v === null ? fallback : JSON.parse(v); }
    catch(e){ return fallback; }
  }
  function setStorage(key, value){
    try { localStorage.setItem(key, JSON.stringify(value)); } catch(e){}
  }

  let soundOn = getStorage('sangita_sound', false) === true;
  if (cfg.soundEnabled === false) soundOn = false;

  function setSoundUI(){
    if (!soundToggle) return;
    soundToggle.setAttribute('aria-pressed', soundOn ? 'true' : 'false');
    if (soundLabel) soundLabel.textContent = soundOn ? 'Sound on' : 'Sound off';
  }
  setSoundUI();
  if (soundToggle) soundToggle.addEventListener('click', function(){
    soundOn = !soundOn;
    setStorage('sangita_sound', soundOn);
    setSoundUI();
    if (soundOn) initAudio();
  });

  function initAudio(){
    if (!soundOn) return null;
    try {
      if (!audioCtx) audioCtx = new (window.AudioContext || window.webkitAudioContext)();
      if (audioCtx.state === 'suspended') audioCtx.resume();
      return audioCtx;
    } catch(e){ return null; }
  }
  function tick(vol){
    const ctx = initAudio();
    if (!ctx) return;
    const o = ctx.createOscillator(), g = ctx.createGain();
    o.type = 'square'; o.frequency.value = 900 + Math.random()*300;
    g.gain.setValueAtTime(Math.max(0.01, Math.min(0.08, vol || 0.035)), ctx.currentTime);
    g.gain.exponentialRampToValueAtTime(0.0001, ctx.currentTime + 0.04);
    o.connect(g); g.connect(ctx.destination); o.start(); o.stop(ctx.currentTime + 0.05);
  }
  function chime(){
    const ctx = initAudio();
    if (!ctx) return;
    [523.25, 659.25, 783.99].forEach(function(f, i){
      const o = ctx.createOscillator(), g = ctx.createGain();
      o.type = 'sine'; o.frequency.value = f;
      const start = ctx.currentTime + i*0.09;
      g.gain.setValueAtTime(0.0001, start);
      g.gain.exponentialRampToValueAtTime(0.09, start + 0.02);
      g.gain.exponentialRampToValueAtTime(0.0001, start + 0.45);
      o.connect(g); g.connect(ctx.destination); o.start(start); o.stop(start + 0.5);
    });
  }

  function openModal(el){
    if (!el) return;
    el.dataset.prevFocus = document.activeElement ? (document.activeElement.id || '') : '';
    el.classList.add('is-open'); el.setAttribute('aria-hidden', 'false');
    document.body.style.overflow = 'hidden';
    window.setTimeout(function(){
      const focusable = el.querySelectorAll('input,button,a[href]');
      if (focusable.length) focusable[0].focus();
    }, 40);
  }
  function closeModal(el){
    if (!el) return;
    el.classList.remove('is-open'); el.setAttribute('aria-hidden', 'true');
    document.body.style.overflow = '';
    const prev = el.dataset.prevFocus ? $(el.dataset.prevFocus) : null;
    if (prev) prev.focus(); else if (spinBtn) spinBtn.focus();
  }
  document.querySelectorAll('[data-close]').forEach(function(btn){
    btn.addEventListener('click', function(){
      const which = btn.getAttribute('data-close');
      const modal = which === 'details' ? detailsModal : resultModal;
      if (modal) closeModal(modal);
      if (which === 'details') resetDetails(false);
    });
  });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape'){
      if (detailsModal && detailsModal.classList.contains('is-open')) { closeModal(detailsModal); resetDetails(false); }
      else if (resultModal && resultModal.classList.contains('is-open')) closeModal(resultModal);
    }
    if (e.key === 'Tab'){
      const open = document.querySelector('.modal.is-open');
      if (!open) return;
      const nodes = Array.prototype.slice.call(open.querySelectorAll('input,button,a[href]')).filter(function(n){ return !n.disabled && n.offsetParent !== null; });
      if (!nodes.length) return;
      const first = nodes[0], last = nodes[nodes.length-1];
      if (e.shiftKey && document.activeElement === first){ e.preventDefault(); last.focus(); }
      else if (!e.shiftKey && document.activeElement === last){ e.preventDefault(); first.focus(); }
    }
  });

  function resetDetails(clear){
    if (!clear) return;
    nameInput.value = ''; phoneInput.value = ''; consentInput.checked = true;
    updateConsentUI();
    detailsError.textContent = '';
  }
  function validateDetails(){
    nameInput.value = nameInput.value.trim();
    phoneInput.value = (phoneInput.value.match(/\d/g)||[]).join('').slice(0,10);
    detailsError.textContent = '';
    const hasName = nameInput.value.length > 0;
    const hasPhone = phoneInput.value.length > 0;
    if (hasPhone && !/^[6-9]\d{9}$/.test(phoneInput.value)){
      detailsError.textContent = 'Enter a valid 10-digit mobile number beginning with 6, 7, 8, or 9.';
      phoneInput.focus(); return false;
    }
    if ((hasName || hasPhone) && !consentInput.checked){
      detailsError.textContent = 'Please agree to the use of your details, or skip and spin without them.';
      consentInput.focus(); return false;
    }
    return true;
  }
  function updateConsentUI(){
    const label = $('continueSpinLabel');
    if (label) label.textContent = (nameInput.value.trim() && consentInput.checked)
      ? 'Spin & Share First Name' : 'Continue & Spin';
  }
  if (consentInput) consentInput.addEventListener('change', updateConsentUI);
  if (nameInput) nameInput.addEventListener('input', updateConsentUI);
  if (phoneInput) phoneInput.addEventListener('input', function(){ phoneInput.value = (phoneInput.value.match(/\d/g)||[]).join('').slice(0,10); updateConsentUI(); });
  updateConsentUI();

  function openDetails(){
    if (!cfg.isActive || cfg.status === 'ended' || !prizes.length){
      showMessage('Spins are currently closed. ' + (cfg.status === 'ended' ? 'Existing coupons remain valid until expiry.' : 'Please check back later.'));
      return;
    }
    openModal(detailsModal);
  }
  function showMessage(msg){
    if (!resultModal) return;
    $('resultBadge').textContent = 'Notice';
    $('resultTitle').textContent = 'Unable to spin';
    $('prizeReveal').textContent = '—';
    $('prizeDetails').textContent = msg;
    $('couponCard').hidden = true;
    $('copyCodeBtn').hidden = true;
    $('downloadCouponBtn').hidden = true;
    $('resultNote').textContent = '';
    openModal(resultModal);
  }

  function startSpin(payload, skip){
    if (spinning) return;
    spinning = true;
    setBusy(true);
    if (detailsModal && detailsModal.classList.contains('is-open')) closeModal(detailsModal);

    if (payload && payload.existing){
      showCoupon(payload, true);
      spinning = false; setBusy(false);
      return;
    }
    if (prizes.length === 0 || !payload){
      showMessage(payload && payload.error ? payload.error : 'Unable to spin right now.');
      spinning = false; setBusy(false);
      return;
    }
    let winnerIndex = Number.isInteger(payload.segmentIndex) ? payload.segmentIndex : -1;
    if (winnerIndex < 0 || winnerIndex >= prizes.length) winnerIndex = prizes.findIndex(function(p){ return p.label === payload.label; });
    animateTo(winnerIndex >= 0 ? winnerIndex : 0, payload);
  }

  function setBusy(busy){
    [spinBtn, spinHubBtn].forEach(function(b){ if (b) b.disabled = busy || !cfg.isActive || cfg.status === 'ended' || !prizes.length; });
    if (spinLabel) spinLabel.textContent = busy ? 'Spinning...' : ((cfg.isActive && cfg.status !== 'ended' && prizes.length) ? (cfg.ctaLabel || 'Spin to Win') : 'Spins Closed');
  }

  let rotation = 0;
  function drawWheel(){
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const size = canvas.width, r = size/2;
    ctx.clearRect(0,0,size,size);
    ctx.save(); ctx.translate(r,r);
    ctx.rotate(-Math.PI/2 - rotation);
    const n = prizes.length || 1;
    const seg = (Math.PI*2)/n;
    prizes.forEach(function(p,i){
      const start = i*seg, end = (i+1)*seg;
      ctx.beginPath(); ctx.moveTo(0,0); ctx.arc(0,0,r-4,start,end); ctx.closePath();
      ctx.fillStyle = p.color || '#E5BD75'; ctx.fill();
      ctx.strokeStyle = 'rgba(16,14,12,.55)'; ctx.lineWidth = 3; ctx.stroke();
      ctx.save(); ctx.rotate((start+end)/2);
      ctx.textAlign = 'right'; ctx.textBaseline = 'middle';
      const maxW = r*0.64;
      let label = String(p.label || '');
      ctx.font = '700 ' + Math.max(26, Math.min(46, Math.floor(520/n))) + 'px Georgia, serif';
      if (ctx.measureText(label).width > maxW){
        ctx.font = '700 ' + Math.max(20, Math.min(36, Math.floor(360/n))) + 'px Georgia, serif';
      }
      while (ctx.measureText(label).width > maxW && label.length > 3) label = label.slice(0,-2).trim() + '…';
      ctx.fillStyle = isLight(p.color) ? '#171411' : '#F8EDDA';
      ctx.shadowColor = 'rgba(0,0,0,.35)'; ctx.shadowBlur = 4;
      ctx.fillText(label, r-34, 0);
      ctx.restore();
    });
    ctx.restore();
    const g = ctx.createRadialGradient(r,r,10,r,r,r);
    g.addColorStop(0,'rgba(16,14,12,.62)'); g.addColorStop(.72,'rgba(16,14,12,0)'); g.addColorStop(1,'rgba(0,0,0,.45)');
    ctx.fillStyle = g; ctx.beginPath(); ctx.arc(r,r,r-2,0,Math.PI*2); ctx.fill();
    ctx.strokeStyle = 'rgba(248,237,218,.55)'; ctx.lineWidth = 8; ctx.beginPath(); ctx.arc(r,r,r-8,0,Math.PI*2); ctx.stroke();
  }
  function isLight(hex){
    const m = /^#?([0-9a-f]{6})$/i.exec(String(hex||'')); if (!m) return false;
    const v = parseInt(m[1],16), rr=(v>>16)&255, gg=(v>>8)&255, bb=v&255;
    return (rr*299+gg*587+bb*114)/1000 > 160;
  }
  drawWheel();

  function animateTo(index, result){
    const n = prizes.length;
    const seg = (Math.PI*2)/n;
    const targetCenter = index*seg + seg/2;
    const currentMod = ((rotation % (Math.PI*2)) + Math.PI*2) % (Math.PI*2);
    const desiredMod = ((targetCenter % (Math.PI*2)) + Math.PI*2) % (Math.PI*2);
    let delta = desiredMod - currentMod;
    while (delta <= 0) delta += Math.PI*2;
    delta += Math.PI*2 * 5;
    const start = rotation;
    const duration = reduceMotion ? 120 : 4600;
    const t0 = performance.now();
    let lastCross = -1;
    function frame(now){
      const p = Math.min(1,(now-t0)/duration);
      const eased = 1 - Math.pow(1-p, 4);
      rotation = start + delta*eased;
      drawWheel();
      const crossings = Math.floor(rotation/seg);
      if (crossings !== lastCross){
        lastCross = crossings;
        if (p < .96) tick(Math.max(.012,.04*(1-p)));
      }
      if (p < 1) requestAnimationFrame(frame);
      else {
        rotation = start + delta;
        while (rotation > Math.PI*2*1000) rotation -= Math.PI*2;
        drawWheel();
        if (soundOn) chime();
        currentResult = result;

        spinning = false; setBusy(false);
        showCoupon(result, false);
        try { if (window.SANGITA_NOTIFY_WIN) window.SANGITA_NOTIFY_WIN(result.label || ''); } catch(e){}
      }
    }
    requestAnimationFrame(frame);
  }

  function showCoupon(data, isExisting){
    if (!resultModal) return;
    $('resultBadge').textContent = isExisting ? 'Your coupon' : '🎉 Congratulations';
    $('resultTitle').textContent = isExisting ? 'Your reward' : 'You won';
    $('prizeReveal').textContent = data.label || 'Reward';
    $('prizeDetails').textContent = data.details || '';
    $('couponCard').hidden = false;
    $('copyCodeBtn').hidden = false;
    $('downloadCouponBtn').hidden = false;
    $('couponCode').textContent = data.code || '';
    $('couponExpiry').textContent = data.expiresAtIst || (data.expiresAtUtc || '');
    $('couponMin').textContent = data.minSpendLabel || ('₹' + ((data.minSpend||0)/100).toFixed(2));
    const status = String(data.status || 'valid');
    const statusEl = $('couponStatus');
    statusEl.textContent = status.charAt(0).toUpperCase()+status.slice(1);
    statusEl.className = 'coupon-status status-'+status;
    $('resultNote').textContent = status === 'redeemed' ? 'This coupon has already been redeemed.' : (status === 'expired' ? 'This coupon has expired and cannot be redeemed.' : 'Show this coupon at the store before billing. One-time use on eligible purchases.');
    $('copyFeedback').textContent = '';
    currentResult = data;
    openModal(resultModal);
    if (!isExisting && !reduceMotion) confetti();
  }
  function confetti(){
    const layer = $('confettiLayer'); if (!layer) return;
    const colors = ['#E5BD75','#F8EDDA','#96703E','#815C30'];
    for (let i=0;i<42;i++){
      const el = document.createElement('span');
      el.className='confetti-piece';
      el.style.left = (Math.random()*100)+'%';
      el.style.background = colors[i%colors.length];
      el.style.animationDelay = (Math.random()*0.35)+'s';
      el.style.transform = 'rotate('+(Math.random()*360)+'deg)';
      layer.appendChild(el);
      window.setTimeout(function(){ el.remove(); }, 2200);
    }
  }

  async function submitSpin(skip){
    const body = new URLSearchParams({ _csrf:csrf, config_revision:String(cfg.configRevision||0), skip: skip?'1':'0' });
    if (!skip){
      body.set('name', nameInput.value.trim());
      body.set('phone', phoneInput.value.trim());
      body.set('consent', consentInput.checked ? '1':'0');
      body.set('public_winner_consent', (consentInput.checked && nameInput.value.trim()) ? '1':'0');
    }
    setBusy(true);
    try {
      const res = await fetch('spin.php', { method:'POST', credentials:'same-origin', headers:{'Content-Type':'application/x-www-form-urlencoded'}, body:body.toString() });
      let data = {};
      try { data = await res.json(); } catch(e){ data = {ok:false,error:'Unexpected server response.'}; }
      if (!res.ok && !data.existing){
        const err = data.error || 'Unable to spin right now.';
        detailsError.textContent = err;
        if (detailsModal.classList.contains('is-open')) { detailsError.textContent = err; }
        else { showMessage(err); }
        setBusy(false);
        return;
      }
      if (data.existing || (data.ok && data.code)){
        const mapped = Object.assign({}, data, {
          winnerId: data.winnerId || data.prizeId || (data.id ? null : null),
          label: data.label,
          details: data.details,
          minSpendLabel: data.minSpendLabel,
          expiresAtIst: data.expiresAtIst,
          expiresAtUtc: data.expiresAtUtc,
          status: data.status
        });
        if (data.existing){ showCoupon(mapped, true); setBusy(false); }
        else startSpin(mapped, skip);
      } else {
        showMessage(data.error || 'Unable to spin right now.');
        setBusy(false);
      }
    } catch(e){
      showMessage('Network error. Please try again. Your coupon, if created, will be restored when you reopen this page.');
      setBusy(false);
    }
  }

  if (spinBtn) spinBtn.addEventListener('click', openDetails);
  if (spinHubBtn) spinHubBtn.addEventListener('click', openDetails);
  if ($('skipSpinBtn')) $('skipSpinBtn').addEventListener('click', function(){ resetDetails(true); submitSpin(true); });
  if ($('detailsForm')) $('detailsForm').addEventListener('submit', function(e){
    e.preventDefault();
    if (!validateDetails()) return;
    submitSpin(false);
  });

  if (termsToggle) termsToggle.addEventListener('click', function(){
    const open = termsPanel.hidden;
    termsPanel.hidden = !open;
    termsToggle.setAttribute('aria-expanded', open?'true':'false');
  });

  if ($('copyCodeBtn')) $('copyCodeBtn').addEventListener('click', async function(){
    const code = currentResult ? String(currentResult.code||'') : '';
    if (!code) return;
    try { await navigator.clipboard.writeText(code); $('copyFeedback').textContent = 'Code copied.'; }
    catch(e){
      $('copyFeedback').textContent = 'Copy this code manually: ' + code;
    }
  });
  if ($('downloadCouponBtn')) $('downloadCouponBtn').addEventListener('click', function(){
    if (currentResult) window.location.href = 'coupon.php?code=' + encodeURIComponent(currentResult.code||'') + '&download=1';
  });

  function updateCountdown(){
    const cd = $('countdown'); if (!cd) return;
    const end = new Date(cd.dataset.end.replace(' ','T')+'Z').getTime();
    const serverNow = new Date(cd.dataset.serverNow).getTime();
    const now = Date.now();
    const effective = Math.max(end - (serverNow + (now - performance.timeOrigin)), 0);
    if (effective <= 0){
      cd.classList.add('is-ended');
      ['cdDays','cdHours','cdMins','cdSecs'].forEach(function(id){ const el=$(id); if(el) el.textContent='00'; });
      const note = $('countdownNote'); if (note) note.textContent = 'This campaign has ended.';
      const status = $('wheelStatus'); if (status && !existing) status.textContent = 'This campaign has ended. Existing coupons remain valid until expiry.';
      if (!existing){ setBusy(true); }
      return;
    }
    const s = Math.floor(effective/1000);
    const d = Math.floor(s/86400), h = Math.floor((s%86400)/3600), m = Math.floor((s%3600)/60), sec = s%60;
    const p2 = function(v){ return String(v).padStart(2,'0'); };
    $('cdDays').textContent = p2(d); $('cdHours').textContent = p2(h); $('cdMins').textContent = p2(m); $('cdSecs').textContent = p2(sec);
    if (d>99) $('cdDays').textContent = String(d);
  }
  updateCountdown();
  window.setInterval(updateCountdown, 1000);
  document.addEventListener('visibilitychange', function(){ if (!document.hidden) updateCountdown(); });

  if (existing && !cfg.allowMultipleSpins){
    if (spinLabel) spinLabel.textContent = 'View Your Coupon';
    if (spinHubBtn) spinHubBtn.setAttribute('aria-label','View your coupon');
    const st = $('wheelStatus'); if (st) st.textContent = 'You already have a coupon for this campaign. Tap to view it.';
  }
})();
