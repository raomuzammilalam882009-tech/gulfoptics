// ---------------- Helpers ----------------
function esc(s){ return String(s ?? "").replace(/[&<>"']/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;","\"":"&quot;","'":"&#39;"}[c])); }
function money(n){ return "PKR " + Number(n || 0).toLocaleString(undefined, {minimumFractionDigits:2, maximumFractionDigits:2}); }
// ---------------- Karachi time (Asia/Karachi, PKT = UTC+5) ----------------
// The browser's own clock/time zone is NOT trusted. On load we ask the server
// for the real Karachi time, remember how far the device clock is off, and
// from then on every date/time shown in the app comes from that corrected clock.
const APP_TZ = 'Asia/Karachi';
let clockOffsetMs = 0;           // serverTime - deviceTime
function pkNow(){ return new Date(Date.now() + clockOffsetMs); }
const pkParts = new Intl.DateTimeFormat('en-GB', {
  timeZone: APP_TZ, year:'numeric', month:'2-digit', day:'2-digit',
  hour:'2-digit', minute:'2-digit', second:'2-digit', hour12:false
});
function pkGet(d){
  const o = {};
  pkParts.formatToParts(d || pkNow()).forEach(x => { o[x.type] = x.value; });
  if(o.hour === '24') o.hour = '00';
  return o;
}
function todayDMY(){ const p = pkGet(); return `${p.day}-${p.month}-${p.year}`; }
function to12h(h, m){
  const hh = Number(h), ap = hh >= 12 ? 'PM' : 'AM';
  return `${String(((hh + 11) % 12) + 1).padStart(2,'0')}:${m} ${ap}`;
}
// Dates from MySQL are plain 'YYYY-MM-DD' strings — format them as text so no
// time-zone conversion can ever shift them by a day.
function fmtDate(d){
  if(!d) return "—";
  const m = String(d).match(/^(\d{4})-(\d{2})-(\d{2})/);
  return m ? `${m[3]}-${m[2]}-${m[1]}` : String(d);
}
// MySQL TIME 'HH:MM:SS' -> '05:42 PM' (empty string for old rows with no time)
function fmtTime(t){
  const m = String(t || '').match(/^(\d{1,2}):(\d{2})/);
  return m ? to12h(m[1], m[2]) : '';
}
function fmtDateTime(d, t){
  const time = fmtTime(t);
  return fmtDate(d) + (time ? ' · ' + time : '');
}
function tickClock(){
  const p = pkGet();
  const dEl = document.getElementById('clock-date'), tEl = document.getElementById('clock-time');
  if(!dEl || !tEl) return;
  const days = ['Sun','Mon','Tue','Wed','Thu','Fri','Sat'];
  const wd = days[new Date(Date.UTC(+p.year, +p.month-1, +p.day)).getUTCDay()];
  dEl.textContent = `${wd}, ${p.day}-${p.month}-${p.year}`;
  const hh = Number(p.hour);
  tEl.textContent = `${String(((hh + 11) % 12) + 1).padStart(2,'0')}:${p.minute}:${p.second} ${hh >= 12 ? 'PM' : 'AM'}`;
}
let lastPkDay = null;
async function syncClock(){
  try{
    const t0 = Date.now();
    const r = await fetch('api/server_time.php', {cache:'no-store'});
    const j = await r.json();
    const t1 = Date.now();
    clockOffsetMs = j.epoch_ms + (t1 - t0) / 2 - t1;   // compensate for network delay
  }catch(e){ /* keep last offset; Intl still gives correct Karachi time if device clock is right */ }
  tickClock();
}
setInterval(()=>{
  tickClock();
  // Midnight rollover: if the Karachi day changed, refresh the default order date.
  const day = todayDMY();
  if(lastPkDay && lastPkDay !== day){
    const od = document.getElementById('f-orderDate');
    if(od && od.value === lastPkDay) od.value = day;
  }
  lastPkDay = day;
}, 1000);
setInterval(syncClock, 5 * 60 * 1000);   // re-sync every 5 minutes
syncClock().then(()=>{ const od = document.getElementById('f-orderDate'); if(od) od.value = todayDMY(); });

function dmyToIso(s){
  const m = String(s||'').trim().match(/^(\d{1,2})[-/](\d{1,2})[-/](\d{4})$/);
  if(!m) return null;
  const dd = m[1].padStart(2,'0'), mm = m[2].padStart(2,'0'), yyyy = m[3];
  return `${yyyy}-${mm}-${dd}`;
}

async function api(url, opts){
  const res = await fetch(url, opts);
  if(res.status === 401){ window.location.href = 'login.php'; return null; }
  return res.json();
}

// ---------------- Tabs ----------------
document.querySelectorAll('.tab-btn').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
    if(btn.dataset.tab === 'records') loadRecords();
    if(btn.dataset.tab === 'reports') loadReports();
    if(btn.dataset.tab === 'settings') loadSettings();
  });
});

// ---------------- New order form ----------------
const form = document.getElementById('order-form');
document.getElementById('f-orderDate').value = todayDMY();

function wireCalendarPicker(textId, nativeId){
  const text = document.getElementById(textId);
  const native = document.getElementById(nativeId);
  native.addEventListener('change', ()=>{
    if(native.value){
      text.value = isoToDmy(native.value);
    }
  });
}
function isoToDmy(iso){
  const m = String(iso).match(/^(\d{4})-(\d{2})-(\d{2})/);
  return m ? `${m[3]}-${m[2]}-${m[1]}` : iso;
}
wireCalendarPicker('f-orderDate', 'f-orderDate-native');
wireCalendarPicker('f-deliveryDate', 'f-deliveryDate-native');

let MASTER_DATA = {};

function lensNeedsDistNear(lensType){
  const t = (lensType || '').toLowerCase();
  return t.includes('progressive') || t.includes('bifocal');
}

function rxRow(prefix, label, withAdd){
  const addField = withAdd ? `<div class="field"><label>${label} Add</label><input name="${prefix}_add" placeholder="e.g. +2.00" /></div>` : '';
  return `
    <div class="grid c3">
      <div class="field"><label>${label} Spherical</label><input name="${prefix}_sph" placeholder="e.g. -1.25" /></div>
      <div class="field"><label>${label} Cylinder</label><input name="${prefix}_cyl" placeholder="e.g. -0.50" /></div>
      <div class="field"><label>${label} Axis</label><input name="${prefix}_axis" placeholder="e.g. 90" /></div>
    </div>${addField}`;
}

function itemTemplate(idx){
  const opt = (cat) => `<option value="">Select</option>` + (MASTER_DATA[cat]||[]).map(i=>`<option>${esc(i.name)}</option>`).join('');
  return `
  <div class="panel item-block" data-idx="${idx}" style="margin-top:16px;border:1px dashed var(--line,#d8d8e2);">
    <h3 style="margin-top:0;">Frame ${idx+1}</h3>
    <div class="grid c3">
      <div class="field brand-field"><label>Brand / Frame company <span class="opt">(optional)</span></label>
        <div class="brand-autocomplete">
          <input class="i-brand" type="text" autocomplete="off" placeholder="Type to search brands…" />
          <div class="brand-suggestions hidden"></div>
        </div>
      </div>
      <div class="field"><label>Frame type <span class="req">*</span></label>
        <select class="i-frameType">${opt('frame_type')}</select></div>
      <div class="field"><label>Frame model number <span class="opt">(optional)</span></label>
        <input class="i-frameModel" placeholder="e.g. RB-2140-901" /></div>
      <div class="field"><label>Lens type <span class="req">*</span></label>
        <select class="i-lensType">${opt('lens_type')}</select></div>
      <div class="field"><label>Lens colour <span class="opt">(optional)</span></label>
        <select class="i-lensColour">${opt('color')}</select></div>
      <div class="field"><label>Product quality <span class="opt">(optional)</span></label>
        <select class="i-quality">${opt('quality')}</select></div>
      <div class="field"><label>Total price (PKR) <span class="req">*</span></label>
        <input class="i-sellingPrice" type="number" step="0.01" placeholder="What customer pays" /></div>
      <div class="field i-advance-field"><label>Advance payment (PKR) <span class="opt">(optional)</span></label>
        <input class="i-advance" type="number" step="0.01" placeholder="0.00" /></div>
    </div>

    <div class="field frame-photo-field" style="margin-top:14px;">
      <label>Frame photo <span class="opt">(optional)</span></label>
      <div class="photo-dropzone">
        <div class="dz-empty">
          <div class="dz-text">Drag &amp; drop frame photo here</div>
          <div class="dz-or">or</div>
          <button type="button" class="btn sm dz-choose">Choose photo</button>
          <div class="dz-hint">JPG, JPEG, PNG or WEBP</div>
        </div>
        <div class="dz-preview hidden">
          <img class="dz-img" alt="Frame photo preview" />
          <button type="button" class="btn sm dz-remove">✕ Remove</button>
        </div>
        <input type="file" class="i-framePhotoInput" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden />
      </div>
      <div class="dz-status"></div>
      <input type="hidden" class="i-framePhotoFilename" value="" />
    </div>

    <div class="grid c2" style="margin-top:14px;">
      <div class="rx-block">
        <div class="eye-label">Right eye (OD)</div>
        <div class="eye-sub">Distance</div>${rxRow('r_dist','')}
        <div class="eye-sub">Near</div>${rxRow('r_near','', true)}
      </div>
      <div class="rx-block">
        <div class="eye-label">Left eye (OS)</div>
        <div class="eye-sub">Distance</div>${rxRow('l_dist','')}
        <div class="eye-sub">Near</div>${rxRow('l_near','', true)}
      </div>
    </div>

    <div class="field" style="margin-top:14px;">
      <label>Special requirements / remarks <span class="opt">(optional — shown on receipt &amp; invoice)</span></label>
      <textarea class="i-remarks" rows="2" placeholder="e.g. Customer wants extra scratch-resistant coating, thinner lens, etc."></textarea>
    </div>
  </div>`;
}

function renderItemBlocks(){
  const count = Math.max(1, Math.min(10, parseInt(document.getElementById('f-orderCount').value) || 1));
  const wrap = document.getElementById('items-wrap');
  wrap.innerHTML = Array.from({length: count}, (_, i) => itemTemplate(i)).join('');
  syncAdvanceVisibility();
}

function syncAdvanceVisibility(){
  const pending = document.getElementById('f-status').value === 'Pending';
  document.querySelectorAll('.i-advance-field').forEach(f=>{
    f.style.display = pending ? '' : 'none';
  });
}
document.getElementById('f-status').addEventListener('change', syncAdvanceVisibility);
document.getElementById('f-orderCount').addEventListener('input', renderItemBlocks);

form.addEventListener('submit', async (e)=>{
  e.preventDefault();
  const msgEl = document.getElementById('save-msg');

  const orderDateIso = dmyToIso(document.getElementById('f-orderDate').value);
  const deliveryDateIso = dmyToIso(document.getElementById('f-deliveryDate').value);
  if(!orderDateIso || !deliveryDateIso){
    msgEl.textContent = 'Dates must be in DD-MM-YYYY format.';
    return;
  }

  const items = Array.from(document.querySelectorAll('.item-block')).map(block=>{
    const val = sel => block.querySelector(sel)?.value?.trim() || '';
    return {
      brand: val('.i-brand'),
      frame_type: val('.i-frameType'),
      frame_model: val('.i-frameModel'),
      frame_photo: val('.i-framePhotoFilename'),
      lens_type: val('.i-lensType'),
      lens_colour: val('.i-lensColour'),
      product_quality: val('.i-quality'),
      remarks: block.querySelector('.i-remarks')?.value?.trim() || '',
      selling_price: val('.i-sellingPrice'),
      advance_amount: val('.i-advance') || 0,
      r_dist_sph: val('[name=r_dist_sph]'), r_dist_cyl: val('[name=r_dist_cyl]'), r_dist_axis: val('[name=r_dist_axis]'),
      r_near_sph: val('[name=r_near_sph]'), r_near_cyl: val('[name=r_near_cyl]'), r_near_axis: val('[name=r_near_axis]'), r_near_add: val('[name=r_near_add]'),
      l_dist_sph: val('[name=l_dist_sph]'), l_dist_cyl: val('[name=l_dist_cyl]'), l_dist_axis: val('[name=l_dist_axis]'),
      l_near_sph: val('[name=l_near_sph]'), l_near_cyl: val('[name=l_near_cyl]'), l_near_axis: val('[name=l_near_axis]'), l_near_add: val('[name=l_near_add]'),
    };
  });

  const payload = {
    customer_name: document.getElementById('f-customerName').value.trim(),
    contact_number: document.getElementById('f-contactNumber').value.trim(),
    email: document.getElementById('f-email').value.trim(),
    order_date: orderDateIso,
    delivery_date: deliveryDateIso,
    status: document.getElementById('f-status').value,
    items,
  };

  msgEl.textContent = 'Saving...';
  const res = await api('api/orders_create.php', {
    method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify(payload)
  });
  if(res && res.ok){
    msgEl.textContent = `Saved ${res.orders.length} order${res.orders.length===1?'':'s'}.`;
    form.reset();
    document.getElementById('f-orderDate').value = todayDMY();
    document.getElementById('f-orderCount').value = 1;
    renderItemBlocks();
    document.getElementById('history-panel').classList.add('hidden');
  } else {
    msgEl.textContent = res && res.error ? res.error : 'Could not save order.';
  }
});
document.getElementById('clear-btn').addEventListener('click', ()=>{
  setTimeout(()=>{
    document.getElementById('f-orderDate').value = todayDMY();
    document.getElementById('f-orderCount').value = 1;
    document.getElementById('save-msg').textContent = '';
    document.getElementById('history-panel').classList.add('hidden');
    renderItemBlocks();
  }, 0);
});

// ---------------- Brand / Frame company autocomplete ----------------
// Works independently per frame block via event delegation on #items-wrap,
// so it keeps working no matter how many frame blocks are re-rendered.
const itemsWrap = document.getElementById('items-wrap');

function matchingBrands(query){
  const list = MASTER_DATA.brand || [];
  const q = query.trim().toLowerCase();
  if(!q) return list.slice(0, 8);
  const starts = [], contains = [];
  list.forEach(b=>{
    const name = b.name.toLowerCase();
    if(name.startsWith(q)) starts.push(b);
    else if(name.includes(q)) contains.push(b);
  });
  return [...starts, ...contains].slice(0, 8);
}

function brandExists(name){
  const q = name.trim().toLowerCase();
  return (MASTER_DATA.brand || []).some(b => b.name.toLowerCase() === q);
}

function renderBrandSuggestions(field, query){
  const box = field.querySelector('.brand-suggestions');
  const matches = matchingBrands(query);
  const trimmed = query.trim();
  let html = matches.map((b,i)=>
    `<div class="brand-suggestion" data-name="${esc(b.name)}" data-idx="${i}">${esc(b.name)}</div>`
  ).join('');

  if(trimmed && !brandExists(trimmed)){
    html += `<div class="brand-suggestion brand-add-new" data-add="1" data-idx="${matches.length}">+ Add new brand "${esc(trimmed)}"</div>`;
  }

  if(!html){
    box.innerHTML = '';
    box.classList.add('hidden');
    return;
  }
  box.innerHTML = html;
  box.classList.remove('hidden');
  box.dataset.activeIdx = '-1';
}

function hideBrandSuggestions(field){
  const box = field.querySelector('.brand-suggestions');
  box.classList.add('hidden');
  box.innerHTML = '';
}

async function chooseBrandSuggestion(field, el){
  const input = field.querySelector('.i-brand');
  if(el.dataset.add === '1'){
    const name = input.value.trim();
    if(!name) return;
    const res = await api('api/settings_save.php', {
      method:'POST', headers:{'Content-Type':'application/json'},
      body: JSON.stringify({ category: 'brand', name })
    });
    const finalName = (res && res.ok && res.name) ? res.name : name;
    if(!brandExists(finalName)){
      MASTER_DATA.brand = MASTER_DATA.brand || [];
      MASTER_DATA.brand.push({ name: finalName });
    }
    input.value = finalName;
  } else {
    input.value = el.dataset.name;
  }
  hideBrandSuggestions(field);
}

itemsWrap.addEventListener('input', (e)=>{
  if(!e.target.matches('.i-brand')) return;
  const field = e.target.closest('.brand-field');
  renderBrandSuggestions(field, e.target.value);
});

itemsWrap.addEventListener('focus', (e)=>{
  if(!e.target.matches('.i-brand')) return;
  const field = e.target.closest('.brand-field');
  renderBrandSuggestions(field, e.target.value);
}, true);

itemsWrap.addEventListener('keydown', (e)=>{
  if(!e.target.matches('.i-brand')) return;
  const field = e.target.closest('.brand-field');
  const box = field.querySelector('.brand-suggestions');
  if(box.classList.contains('hidden')) return;
  const options = Array.from(box.querySelectorAll('.brand-suggestion'));
  if(!options.length) return;
  let active = parseInt(box.dataset.activeIdx || '-1');

  if(e.key === 'ArrowDown'){
    e.preventDefault();
    active = (active + 1) % options.length;
  } else if(e.key === 'ArrowUp'){
    e.preventDefault();
    active = (active - 1 + options.length) % options.length;
  } else if(e.key === 'Enter'){
    e.preventDefault();
    const pick = active >= 0 ? options[active] : options[0];
    chooseBrandSuggestion(field, pick);
    return;
  } else if(e.key === 'Escape'){
    hideBrandSuggestions(field);
    return;
  } else {
    return;
  }
  options.forEach(o=>o.classList.remove('active'));
  options[active].classList.add('active');
  options[active].scrollIntoView({ block: 'nearest' });
  box.dataset.activeIdx = String(active);
});

// mousedown (not click) fires before the input's blur handler hides the box.
itemsWrap.addEventListener('mousedown', (e)=>{
  const el = e.target.closest('.brand-suggestion');
  if(!el) return;
  e.preventDefault();
  const field = el.closest('.brand-field');
  chooseBrandSuggestion(field, el);
});

itemsWrap.addEventListener('focusout', (e)=>{
  if(!e.target.matches('.i-brand')) return;
  const field = e.target.closest('.brand-field');
  setTimeout(()=> hideBrandSuggestions(field), 120);
});

// ---------------- Frame photo upload (optional, per frame) ----------------
const ALLOWED_PHOTO_TYPES = ['image/jpeg','image/png','image/webp'];
const MAX_PHOTO_BYTES = 8 * 1024 * 1024;

function setDropzoneStatus(dz, text, isError){
  const status = dz.closest('.frame-photo-field').querySelector('.dz-status');
  status.textContent = text || '';
  status.style.color = isError ? 'var(--red)' : 'var(--muted)';
}

function showPhotoPreview(dz, url){
  dz.querySelector('.dz-empty').classList.add('hidden');
  const preview = dz.querySelector('.dz-preview');
  preview.classList.remove('hidden');
  preview.querySelector('.dz-img').src = url;
}

function clearPhotoPreview(dz){
  dz.querySelector('.dz-empty').classList.remove('hidden');
  const preview = dz.querySelector('.dz-preview');
  preview.classList.add('hidden');
  preview.querySelector('.dz-img').src = '';
}

async function uploadFramePhoto(dz, file){
  const field = dz.closest('.frame-photo-field');
  const filenameInput = field.querySelector('.i-framePhotoFilename');

  if(!ALLOWED_PHOTO_TYPES.includes(file.type)){
    setDropzoneStatus(dz, 'Only JPG, PNG, or WEBP images are allowed.', true);
    return;
  }
  if(file.size > MAX_PHOTO_BYTES){
    setDropzoneStatus(dz, 'Image is too large (max 8 MB).', true);
    return;
  }

  // Preview immediately from the local file while the upload runs.
  const localUrl = URL.createObjectURL(file);
  showPhotoPreview(dz, localUrl);
  setDropzoneStatus(dz, 'Uploading…', false);

  const formData = new FormData();
  formData.append('photo', file);
  try{
    const res = await fetch('api/upload_frame_photo.php', { method:'POST', body: formData });
    if(res.status === 401){ window.location.href = 'login.php'; return; }
    const data = await res.json();
    if(data && data.ok){
      filenameInput.value = data.filename;
      setDropzoneStatus(dz, 'Photo attached.', false);
    } else {
      clearPhotoPreview(dz);
      filenameInput.value = '';
      setDropzoneStatus(dz, (data && data.error) || 'Upload failed.', true);
    }
  } catch(err){
    clearPhotoPreview(dz);
    filenameInput.value = '';
    setDropzoneStatus(dz, 'Upload failed. Please try again.', true);
  }
}

itemsWrap.addEventListener('click', (e)=>{
  const chooseBtn = e.target.closest('.dz-choose');
  if(chooseBtn){
    chooseBtn.closest('.photo-dropzone').querySelector('.i-framePhotoInput').click();
    return;
  }
  const removeBtn = e.target.closest('.dz-remove');
  if(removeBtn){
    const dz = removeBtn.closest('.photo-dropzone');
    clearPhotoPreview(dz);
    dz.closest('.frame-photo-field').querySelector('.i-framePhotoFilename').value = '';
    dz.querySelector('.i-framePhotoInput').value = '';
    setDropzoneStatus(dz, '', false);
  }
});

itemsWrap.addEventListener('change', (e)=>{
  if(!e.target.matches('.i-framePhotoInput')) return;
  const file = e.target.files && e.target.files[0];
  if(file) uploadFramePhoto(e.target.closest('.photo-dropzone'), file);
});

['dragover','dragenter'].forEach(evt=>{
  itemsWrap.addEventListener(evt, (e)=>{
    const dz = e.target.closest('.photo-dropzone');
    if(!dz) return;
    e.preventDefault();
    dz.classList.add('dz-active');
  });
});
['dragleave','dragend'].forEach(evt=>{
  itemsWrap.addEventListener(evt, (e)=>{
    const dz = e.target.closest('.photo-dropzone');
    if(!dz) return;
    dz.classList.remove('dz-active');
  });
});
itemsWrap.addEventListener('drop', (e)=>{
  const dz = e.target.closest('.photo-dropzone');
  if(!dz) return;
  e.preventDefault();
  dz.classList.remove('dz-active');
  const file = e.dataTransfer.files && e.dataTransfer.files[0];
  if(file) uploadFramePhoto(dz, file);
});

// ---------------- WhatsApp click-to-chat ----------------
// Normalizes common Pakistani phone number formats to 923XXXXXXXXX and
// opens the standard wa.me click-to-chat link — no personal WhatsApp
// credentials, no message sent automatically, no data saved by this action.
function normalizePakistaniNumber(raw){
  let digits = String(raw || '').replace(/[^\d+]/g, '');
  digits = digits.replace(/(?!^)\+/g, ''); // keep only a leading +
  const plus = digits.startsWith('+');
  digits = digits.replace(/\+/g, '');

  if(plus && digits.startsWith('92') && digits.length === 12) return digits;
  if(!plus && digits.startsWith('92') && digits.length === 12) return digits;
  if(digits.startsWith('0') && digits.length === 11) return '92' + digits.slice(1);
  if(digits.length === 10 && digits.startsWith('3')) return '92' + digits;

  return null; // not a recognizable Pakistani number
}

function isValidWhatsappNumber(normalized){
  return !!normalized && /^923\d{9}$/.test(normalized);
}

function updateWhatsappButton(){
  const raw = document.getElementById('f-contactNumber').value;
  const btn = document.getElementById('whatsapp-btn');
  const normalized = normalizePakistaniNumber(raw);
  if(isValidWhatsappNumber(normalized)){
    btn.disabled = false;
    btn.dataset.number = normalized;
    btn.title = 'Open WhatsApp chat';
  } else {
    btn.disabled = true;
    btn.removeAttribute('data-number');
    btn.title = 'Enter a valid number to open WhatsApp';
  }
}
document.getElementById('f-contactNumber').addEventListener('input', updateWhatsappButton);
document.getElementById('whatsapp-btn').addEventListener('click', ()=>{
  const number = document.getElementById('whatsapp-btn').dataset.number;
  if(!number) return; // extra guard — never build the URL from unvalidated input
  window.open('https://wa.me/' + number, '_blank', 'noopener');
});
updateWhatsappButton();

// ---------------- Master-data dropdowns ----------------
async function loadFormOptions(){
  const grouped = await api('api/settings_list.php');
  if(!grouped) return;
  MASTER_DATA = grouped;
  renderItemBlocks();
}
loadFormOptions();

// ---------------- Customer purchase history ----------------
let historyTimer = null;
document.getElementById('f-contactNumber').addEventListener('input', (e)=>{
  clearTimeout(historyTimer);
  const val = e.target.value.trim();
  const panel = document.getElementById('history-panel');
  if(val.length < 4){ panel.classList.add('hidden'); return; }
  historyTimer = setTimeout(()=> lookupCustomerHistory(val), 400);
});

async function lookupCustomerHistory(contact){
  const panel = document.getElementById('history-panel');
  const data = await api('api/customer_history.php?contact=' + encodeURIComponent(contact));
  if(!data || !data.found){ panel.classList.add('hidden'); return; }

  const rows = data.invoices.slice(0, 8).map(o => `
    <tr class="hist-row" data-id="${o.id}">
      <td><strong>${esc(o.order_number)}</strong></td>
      <td>${fmtDateTime(o.order_date, o.order_time)}</td>
      <td>${esc(o.frame_type)} · ${esc(o.frame_model||'')}</td>
      <td>${esc(o.lens_type)}</td>
      <td>${money(o.selling_price)}</td>
      <td><span class="badge ${o.status==='Delivered'?'delivered':'pending'}">${esc(o.status)}${o.is_returned==1?' · Returned':''}</span></td>
    </tr>
  `).join('');

  panel.innerHTML = `
    <div class="history-head">
      <div class="history-title">Returning customer — ${esc(data.customer_name)}</div>
      <div class="history-stats">
        <span><strong>${data.total_purchases}</strong> previous order${data.total_purchases===1?'':'s'}</span>
        <span><strong>${money(data.total_spent)}</strong> lifetime spend</span>
        <span>Last purchase <strong>${fmtDate(data.last_purchase_date)}</strong></span>
      </div>
    </div>
    <div class="table-wrap">
      <table class="history-table">
        <thead><tr><th>Order #</th><th>Date</th><th>Frame</th><th>Lens</th><th>Price</th><th>Status</th></tr></thead>
        <tbody>${rows}</tbody>
      </table>
    </div>
  `;
  panel.classList.remove('hidden');
  panel.querySelectorAll('.hist-row').forEach(tr=>{
    tr.addEventListener('click', ()=> openReceipt(tr.dataset.id));
  });
}

// ---------------- Records ----------------
let currentStatus = 'Pending';
let searchTerm = '';

document.querySelectorAll('.sub-tab-btn').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    document.querySelectorAll('.sub-tab-btn').forEach(b=>b.classList.remove('active'));
    btn.classList.add('active');
    currentStatus = btn.dataset.status;
    loadRecords();
  });
});
document.getElementById('search-input').addEventListener('input', (e)=>{
  searchTerm = e.target.value;
  loadRecords();
});
document.getElementById('export-date-picker').addEventListener('change', (e)=>{
  const d = e.target.value;
  document.getElementById('export-today-btn').href = d
    ? 'api/orders_export.php?date=' + encodeURIComponent(d)
    : 'api/orders_export.php?date=today';
});

async function loadRecords(){
  const params = new URLSearchParams({ status: currentStatus, search: searchTerm });
  const list = await api('api/orders_list.php?' + params.toString());
  renderRecords(list || []);
}

function renderRecords(list){
  const container = document.getElementById('records-table');
  if(!list.length){
    container.innerHTML = `<div class="empty">No orders found.</div>`;
    return;
  }
  const rows = list.map(o => `
    <tr data-id="${o.id}">
      <td><strong>${esc(o.order_number)}</strong>${o.group_count > 1 ? `<div class="csub">1 of ${o.group_count} frames</div>` : ''}</td>
      <td class="name-cell">
        <div class="cname">${esc(o.customer_name)}</div>
        <div class="csub">${esc(o.contact_number||'')}${o.contact_number&&o.email?' · ':''}${esc(o.email||'')}</div>
      </td>
      <td>${fmtDate(o.order_date)}${o.order_time ? `<div class="csub">${fmtTime(o.order_time)}</div>` : ''}</td>
      <td>${fmtDate(o.delivery_date)}</td>
      <td>${esc(o.frame_type)}<div class="csub">${esc(o.frame_model||'—')}${o.brand?' · '+esc(o.brand):''}</div></td>
      <td>${esc(o.lens_type)}<div class="csub">${esc(o.lens_colour||'—')}</div></td>
      <td class="price-cell">
        ${money(o.total_amount)}
        <div class="csub">Adv ${money(o.advance_amount)} · Pend ${money(o.pending_amount)}</div>
      </td>
      <td>
        <span class="badge ${o.status==='Delivered'?'delivered':'pending'}">${esc(o.status)}</span>
        ${o.is_returned == 1 ? '<div style="margin-top:4px;"><span class="badge returned">Returned</span></div>' : ''}
      </td>
    </tr>
  `).join('');

  container.innerHTML = `
    <table>
      <thead><tr>
        <th>Order #</th><th>Customer</th><th>Order date &amp; time</th><th>Delivery date</th>
        <th>Frame</th><th>Lens</th><th>Amounts (PKR)</th><th>Status</th>
      </tr></thead>
      <tbody>${rows}</tbody>
    </table>
  `;
  container.querySelectorAll('tbody tr').forEach(tr=>{
    tr.addEventListener('click', ()=> openReceipt(tr.dataset.id));
  });
}

// ---------------- Receipt modal ----------------
const overlay = document.getElementById('receipt-overlay');
document.getElementById('close-receipt').addEventListener('click', ()=> overlay.classList.add('hidden'));
overlay.addEventListener('click', (e)=>{ if(e.target === overlay) overlay.classList.add('hidden'); });

function rxCardHtml(o){
  const cell = (v) => esc(v || '—');
  return `
  <div class="rx-card-visual">
    <div class="rx-card-title">GULF OPTICS</div>
    <div class="rx-card-sub">PRECISION EYE TEST</div>
    <div class="rx-card-meta">
      <div>Name: ${cell(o.customer_name)}</div>
      <div>Age: &nbsp;&nbsp;&nbsp; Sex: &nbsp;&nbsp;&nbsp; Date: ${fmtDateTime(o.order_date, o.order_time)}</div>
    </div>
    <table class="rx-card-table">
      <thead>
        <tr><th rowspan="2" class="rx-label">Rx</th><th colspan="5">Right eye</th><th colspan="5">Left eye</th></tr>
        <tr><th>SPH</th><th>CYL</th><th>AXIS</th><th>ADD</th><th>Vn</th><th>SPH</th><th>CYL</th><th>AXIS</th><th>ADD</th><th>Vn</th></tr>
      </thead>
      <tbody>
        <tr>
          <td>Dist</td>
          <td>${cell(o.r_dist_sph)}</td><td>${cell(o.r_dist_cyl)}</td><td>${cell(o.r_dist_axis)}</td><td></td><td></td>
          <td>${cell(o.l_dist_sph)}</td><td>${cell(o.l_dist_cyl)}</td><td>${cell(o.l_dist_axis)}</td><td></td><td></td>
        </tr>
        <tr>
          <td>Near</td>
          <td>${cell(o.r_near_sph)}</td><td>${cell(o.r_near_cyl)}</td><td>${cell(o.r_near_axis)}</td><td>${cell(o.r_near_add)}</td><td></td>
          <td>${cell(o.l_near_sph)}</td><td>${cell(o.l_near_cyl)}</td><td>${cell(o.l_near_axis)}</td><td>${cell(o.l_near_add)}</td><td></td>
        </tr>
      </tbody>
    </table>
    <div class="rx-card-footer">Ophthalmologist</div>
  </div>`;
}

async function openReceipt(id){
  const o = await api('api/orders_get.php?id=' + id);
  if(!o) return;
  const body = document.getElementById('receipt-body');
  body.innerHTML = `
    <h2>Receipt — ${esc(o.order_number)}</h2>
    <div class="rc-sub">Order date ${fmtDate(o.order_date)}${o.order_time ? ' · ' + fmtTime(o.order_time) + ' PKT' : ''} · Delivery ${fmtDate(o.delivery_date)}</div>
    <div class="rc-row"><span class="k">Customer</span><span>${esc(o.customer_name)}</span></div>
    <div class="rc-row"><span class="k">Contact</span><span>${esc(o.contact_number || '—')}</span></div>
    <div class="rc-row"><span class="k">Email</span><span>${esc(o.email || '—')}</span></div>
    ${o.brand ? `<div class="rc-row"><span class="k">Brand</span><span>${esc(o.brand)}</span></div>` : ''}
    <div class="rc-row"><span class="k">Frame</span><span>${esc(o.frame_type)}${o.frame_model?' · '+esc(o.frame_model):''}</span></div>
    ${o.frame_photo ? `<div class="rc-frame-photo"><img src="uploads/frames/${encodeURIComponent(o.frame_photo)}" alt="Frame photo" /></div>` : ''}
    <div class="rc-row"><span class="k">Lens</span><span>${esc(o.lens_type)}${o.lens_colour?' · '+esc(o.lens_colour):''}</span></div>
    ${o.product_quality ? `<div class="rc-row"><span class="k">Quality</span><span>${esc(o.product_quality)}</span></div>` : ''}
    ${o.remarks ? `<div class="rc-remarks"><span class="k">Remarks</span><p>${esc(o.remarks)}</p></div>` : ''}
    <div class="rc-row"><span class="k">Status</span><span>${esc(o.status)}${o.is_returned==1 ? ' (Returned '+fmtDateTime(o.return_date, o.return_time)+')' : ''}</span></div>
    <div class="rc-row"><span class="k">Advance paid</span><span>${money(o.advance_amount)}</span></div>
    <div class="rc-row"><span class="k">Pending</span><span>${money(o.pending_amount)}</span></div>
    <div class="rc-total"><span>Total</span><span>${money(o.total_amount)}</span></div>

    <div id="rx-card-wrap">${rxCardHtml(o)}</div>

    <div class="receipt-actions">
      <button class="btn" id="toggle-status-btn">Mark as ${o.status==='Pending'?'Delivered':'Pending'}</button>
      ${o.is_returned == 0 ? '<button class="btn" id="return-btn" style="color:#b0453c;border-color:#f0c9c4;">Mark returned</button>' : ''}
      <button class="btn" id="print-btn">Quick print</button>
      <a class="btn primary" id="invoice-link" href="invoice.php?token=${encodeURIComponent(o.public_token || '')}" target="_blank" rel="noopener">Full invoice + QR</a>
      ${isValidWhatsappNumber(normalizePakistaniNumber(o.contact_number)) ? `<button type="button" class="btn" id="receipt-whatsapp-btn" style="color:#1ebe58;border-color:#25D366;">Share via WhatsApp</button>` : ''}
      <button class="btn" id="delete-btn" style="color:#b0453c;">Delete</button>
    </div>
  `;
  overlay.classList.remove('hidden');

  document.getElementById('toggle-status-btn').addEventListener('click', async ()=>{
    const newStatus = o.status === 'Pending' ? 'Delivered' : 'Pending';
    await api('api/orders_update_status.php', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({id:o.id, status:newStatus})});
    overlay.classList.add('hidden');
    loadRecords();
  });
  const returnBtn = document.getElementById('return-btn');
  if(returnBtn){
    returnBtn.addEventListener('click', async ()=>{
      if(!confirm('Mark this order as returned? This will remove it from revenue totals.')) return;
      await api('api/orders_return.php', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({id:o.id})});
      overlay.classList.add('hidden');
      loadRecords();
    });
  }
  document.getElementById('print-btn').addEventListener('click', ()=> window.print());
  const receiptWaBtn = document.getElementById('receipt-whatsapp-btn');
  if(receiptWaBtn){
    receiptWaBtn.addEventListener('click', ()=>{
      const number = normalizePakistaniNumber(o.contact_number);
      if(!isValidWhatsappNumber(number)) return; // guard — never build the link from an unvalidated number
      const invoiceLink = new URL('invoice.php?token=' + encodeURIComponent(o.public_token || ''), window.location.href).href;
      const message = `Hi ${o.customer_name}, here is your Gulf Optics receipt for order ${o.order_number}: ${invoiceLink}`;
      // wa.me only pre-fills the message box — the customer's staff member still has
      // to press Send inside WhatsApp themselves, nothing is sent automatically here.
      window.open('https://wa.me/' + number + '?text=' + encodeURIComponent(message), '_blank', 'noopener');
    });
  }
  document.getElementById('delete-btn').addEventListener('click', async ()=>{
    if(!confirm('Delete this order permanently?')) return;
    await api('api/orders_delete.php', {method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({id:o.id})});
    overlay.classList.add('hidden');
    loadRecords();
  });
}

// ---------------- Reports ----------------
let currentRange = 'day';
let trendChart = null;

document.querySelectorAll('.range-btn').forEach(btn=>{
  btn.addEventListener('click', ()=>{
    document.querySelectorAll('.range-btn').forEach(b=>b.classList.remove('active'));
    btn.classList.add('active');
    currentRange = btn.dataset.range;
    loadReports();
  });
});

async function loadReports(){
  const data = await api('api/reports.php?range=' + currentRange);
  if(!data) return;

  const pk = (d)=> fmtDate(d);
  const periodTxt = data.start === data.end ? pk(data.start) : `${pk(data.start)} to ${pk(data.end)}`;
  const asOf = document.getElementById('report-asof');
  if(asOf) asOf.textContent = `Period: ${periodTxt} · Updated ${pk(data.as_of_date)} ${fmtTime(data.as_of_time)} PKT (Karachi)`;

  document.getElementById('report-stats').innerHTML = `
    <div class="stat"><div class="label">Revenue</div><div class="value">${money(data.revenue)}</div></div>
    <div class="stat"><div class="label">Advance collected</div><div class="value">${money(data.advance_collected)}</div></div>
    <div class="stat"><div class="label">Pending amount</div><div class="value">${money(data.pending_amount)}</div></div>
    <div class="stat"><div class="label">Orders</div><div class="value">${data.orders_count}</div></div>
    <div class="stat returns"><div class="label">Returns (${data.returns_count})</div><div class="value">${money(data.returns_amount)}</div></div>
  `;

  const ctx = document.getElementById('trend-chart').getContext('2d');
  const labels = data.trend.map(t=>t.label);
  const values = data.trend.map(t=>t.value);
  if(trendChart) trendChart.destroy();
  trendChart = new Chart(ctx, {
    type: 'line',
    data: { labels, datasets: [{ label:'Revenue (PKR)', data: values, borderColor:'#2f6f62', backgroundColor:'rgba(47,111,98,.12)', fill:true, tension:.3 }] },
    options: { plugins:{legend:{display:false}}, scales:{ y:{ beginAtZero:true } } }
  });

  const sellList = document.getElementById('selling-lists');
  const row = (r) => `<div class="sell-row"><span class="model">${esc(r.frame_model)}</span><span class="units">${r.units} sold · ${money(r.revenue)}</span></div>`;
  sellList.innerHTML = `
    <div class="sell-list-title">Best selling</div>
    ${data.best.length ? data.best.map(row).join('') : '<div class="empty" style="padding:10px 0;">No data yet</div>'}
    <div class="sell-list-title">Low selling</div>
    ${data.low.length ? data.low.map(row).join('') : '<div class="empty" style="padding:10px 0;">No data yet</div>'}
  `;
}

// ---------------- Settings (master data) ----------------
const CATEGORY_LABELS = {
  brand: 'Brands', frame_type: 'Frame Types', lens_type: 'Lens Types', color: 'Colors',
  quality: 'Product Quality',
};

async function loadSettings(){
  const grouped = await api('api/settings_list.php?active_only=0');
  if(!grouped) return;
  const grid = document.getElementById('settings-grid');
  grid.innerHTML = Object.entries(CATEGORY_LABELS).map(([cat, label]) => {
    const items = grouped[cat] || [];
    const rows = items.map(i => `
      <li class="settings-item ${i.is_active ? '' : 'inactive'}" data-id="${i.id}">
        <span>${esc(i.name)}${i.is_active ? '' : ' <em>(hidden)</em>'}</span>
        ${i.is_active ? `<button class="mini-btn del" data-id="${i.id}" title="Remove from dropdown">✕</button>` : ''}
      </li>
    `).join('') || `<li class="empty" style="padding:14px 0;">Nothing added yet.</li>`;
    return `
      <div class="settings-card" data-category="${cat}">
        <h3>${label}</h3>
        <ul class="settings-list">${rows}</ul>
        <form class="settings-add-form">
          <input type="text" placeholder="Add ${label.toLowerCase().replace(/s$/,'')}" required />
          <button type="submit" class="btn primary sm">Add</button>
        </form>
      </div>
    `;
  }).join('');

  grid.querySelectorAll('.settings-add-form').forEach(f => {
    f.addEventListener('submit', async (e) => {
      e.preventDefault();
      const card = f.closest('.settings-card');
      const category = card.dataset.category;
      const input = f.querySelector('input');
      const name = input.value.trim();
      if(!name) return;
      const res = await api('api/settings_save.php', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify({ category, name })
      });
      if(res && res.ok){ input.value=''; loadSettings(); loadFormOptions(); }
    });
  });
  grid.querySelectorAll('.mini-btn.del').forEach(btn => {
    btn.addEventListener('click', async () => {
      if(!confirm('Remove this option from new-order dropdowns? Past orders keep their saved value.')) return;
      await api('api/settings_delete.php', {
        method:'POST', headers:{'Content-Type':'application/json'},
        body: JSON.stringify({ id: btn.dataset.id })
      });
      loadSettings(); loadFormOptions();
    });
  });
}

// ---------------- Change password ----------------
document.getElementById('password-form').addEventListener('submit', async (e)=>{
  e.preventDefault();
  const msg = document.getElementById('pw-msg');
  const current = document.getElementById('pw-current').value;
  const next = document.getElementById('pw-new').value;
  const confirmPw = document.getElementById('pw-confirm').value;
  if(next !== confirmPw){ msg.textContent = 'New passwords do not match.'; return; }
  msg.textContent = 'Saving...';
  const res = await api('api/settings_password.php', {
    method:'POST', headers:{'Content-Type':'application/json'},
    body: JSON.stringify({ current_password: current, new_password: next })
  });
  if(res && res.ok){
    msg.textContent = 'Password updated.';
    e.target.reset();
  } else {
    msg.textContent = res && res.error ? res.error : 'Could not update password.';
  }
});

// initial load
loadRecords();
