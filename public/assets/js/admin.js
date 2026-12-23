(function(){
  'use strict';
  const toggle = document.querySelector('[data-toggle-pass]');
  if (toggle){
    toggle.addEventListener('click', function(){
      const input = document.getElementById('adminPass');
      if (!input) return;
      const show = input.type === 'password';
      input.type = show ? 'text' : 'password';
      toggle.textContent = show ? 'Hide' : 'Show';
      toggle.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    });
  }
  const menuBtn = document.getElementById('menuBtn'), sidebar = document.getElementById('sidebar');
  if (menuBtn && sidebar){
    menuBtn.addEventListener('click', function(){
      const open = sidebar.classList.toggle('is-open');
      menuBtn.setAttribute('aria-expanded', open ? 'true':'false');
    });
    sidebar.addEventListener('click', function(e){
      if (e.target.tagName === 'A' && window.innerWidth <= 900) sidebar.classList.remove('is-open');
    });
  }
  const total = document.getElementById('weightTotal');
  const weights = Array.prototype.slice.call(document.querySelectorAll('[data-weight]'));
  function updateTotal(){
    if (!total) return;
    const sum = weights.reduce(function(a,el){ return a + (parseFloat(el.value)||0); },0);
    const hasAny = weights.some(function(el){ return (parseFloat(el.value)||0) > 0; });
    total.textContent = 'Total: ' + sum.toFixed(2) + '%';
    total.classList.toggle('bad', !hasAny || Math.abs(sum-100) > 0.001);
  }
  weights.forEach(function(el){ el.addEventListener('input', updateTotal); });
  updateTotal();
  const weightsForm = document.getElementById('weightsForm');
  if (weightsForm) weightsForm.addEventListener('submit', function(e){
    const sum = weights.reduce(function(a,el){ return a + (parseFloat(el.value)||0); },0);
    const hasAny = weights.some(function(el){ return (parseFloat(el.value)||0) > 0; });
    if (!hasAny || Math.abs(sum-100) > 0.001){
      e.preventDefault();
      alert('Weights must total exactly 100.00% (individual prizes can be 0%). Current total: ' + sum.toFixed(2) + '%.');
    }
  });
  const redeemCode = document.getElementById('redeemCode'), lookup = document.getElementById('redeemLookup');
  async function checkCoupon(){
    if (!redeemCode || !lookup) return;
    const code = redeemCode.value.trim().toUpperCase();
    if (!/^SC-[A-Z0-9-]{4,24}$/.test(code)){ lookup.textContent=''; return; }
    lookup.textContent = 'Checking code...';
    try{
      const res = await fetch('coupon-check.php?code='+encodeURIComponent(code), {credentials:'same-origin'});
      const data = await res.json();
      if (!res.ok || !data.ok){ lookup.textContent = data.error || 'Coupon not found.'; return; }
      lookup.textContent = data.label + ' | ' + data.status + ' | Minimum ' + data.minSpendLabel + ' | Issued ' + data.createdAtIst;
    }catch(err){ lookup.textContent = 'Lookup unavailable. Confirm manually in the records list.'; }
  }
  if (redeemCode) redeemCode.addEventListener('blur', checkCoupon);
})();
