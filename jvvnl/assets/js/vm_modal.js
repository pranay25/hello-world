/**
 * Rate list modal — vm_ prefix only.
 */
const VM_RATE_TABS = [
  { id: 'poles', label: 'Poles', keys: ['pole_9m_200kg', 'pole_9m_400kg', 'pole_8m_200kg', 'pole_11m_300kg'] },
  { id: 'insulators', label: 'Insulators', keys: ['pin_ins_11kv', 'disc_ins_11kv', 'disc_ins_33kv'] },
  { id: 'crossarms', label: 'Cross Arms', keys: ['cross_arm', 'cross_arm_clamp', 'cross_arm_brace', 'gi_bolts'] },
  { id: 'stays', label: 'Stay Sets', keys: ['stay_set', 'stay_clamp', 'stay_insulator', 'gi_wire_stay'] },
  { id: 'conductor', label: 'Conductor', keys: ['conductor_rabbit', 'conductor_fog', 'earth_wire'] },
  { id: 'misc', label: 'Earthing/Misc', keys: ['earthing_pit', 'binding_wire', 'danger_plate', 'pole_tag'] },
  { id: 'dt3', label: '3-Ph DT', keys: ['dt_3ph_25kva', 'dt_3ph_63kva', 'dt_3ph_100kva', 'dt_3ph_200kva', 'dt_3ph_315kva', 'dt_3ph_500kva'] },
  { id: 'dt1', label: '1-Ph DT', keys: ['dt_1ph_25kva', 'dt_1ph_63kva', 'dt_1ph_100kva'] },
  { id: 'dtearth', label: 'DT Earth/Prot', keys: ['earth_rod_gi', 'earth_plate_gi', 'gi_wire_earth', 'do_fuse', 'lightning_arr'] },
];

let vmActiveTab = 'poles';

function vmOpenRateModal() {
  vmLoadRates();
  const bar = document.getElementById('vmModalTabBar');
  if (bar) {
    bar.innerHTML = VM_RATE_TABS.map(function (t) {
      const ac = t.id === vmActiveTab ? ' vm-modal-tab-active' : '';
      return '<button type="button" class="vm-modal-tab' + ac + '" data-tab="' + t.id + '">' + t.label + '</button>';
    }).join('');
    bar.querySelectorAll('.vm-modal-tab').forEach(function (btn) {
      btn.addEventListener('click', function () {
        vmFlushInputs();
        vmActiveTab = btn.getAttribute('data-tab');
        bar.querySelectorAll('.vm-modal-tab').forEach(function (b) {
          b.classList.toggle('vm-modal-tab-active', b.getAttribute('data-tab') === vmActiveTab);
        });
        vmRenderRateTable();
      });
    });
  }
  vmRenderRateTable();
  const sr = document.getElementById('vmRateSearch');
  if (sr) {
    sr.oninput = function () {
      vmRenderRateTable();
    };
  }
  const ov = document.getElementById('vmRateModal');
  if (ov) ov.style.display = 'flex';
  document.body.style.overflow = 'hidden';
}

function vmCloseRateModal() {
  const ov = document.getElementById('vmRateModal');
  if (ov) ov.style.display = 'none';
  document.body.style.overflow = '';
}

function vmCloseIfOutside(e) {
  if (e.target.id === 'vmRateModal') vmCloseRateModal();
}

function vmSwitchTab(id) {
  vmFlushInputs();
  vmActiveTab = id;
  vmRenderRateTable();
}

function vmFlushInputs() {
  document.querySelectorAll('#vmRateModal .vm-rate-input').forEach(function (inp) {
    const k = inp.getAttribute('data-key');
    if (k && vmRates[k]) vmRates[k].rate = parseFloat(inp.value) || 0;
  });
}

function vmRenderRateTable() {
  const tbody = document.getElementById('vmRateTableBody');
  if (!tbody) return;
  const q = (document.getElementById('vmRateSearch') && document.getElementById('vmRateSearch').value) || '';
  const qt = q.trim().toLowerCase();
  const tab = VM_RATE_TABS.find(function (t) {
    return t.id === vmActiveTab;
  });
  let keys = tab ? tab.keys : [];
  tbody.innerHTML = '';
  keys.forEach(function (key) {
    const r = vmRates[key];
    if (!r) return;
    const nm = (r.name + ' ' + r.spec).toLowerCase();
    if (qt && nm.indexOf(qt) === -1) return;
    const tr = document.createElement('tr');
    tr.innerHTML =
      '<td><div class="vm-rate-name">' +
      r.name +
      '</div><div class="vm-rate-spec">' +
      r.spec +
      '</div></td>' +
      '<td style="text-align:right">' +
      r.unit +
      '</td>' +
      '<td style="text-align:right"><input type="number" step="0.01" class="vm-rate-input" data-key="' +
      key +
      '" value="' +
      r.rate +
      '"></td>';
    tbody.appendChild(tr);
  });
}

function vmSaveRates() {
  vmFlushInputs();
  vmPersistRates();
  const fl = document.getElementById('vmSavedFlash');
  if (fl) {
    fl.style.opacity = '1';
    setTimeout(function () {
      fl.style.opacity = '0';
    }, 1600);
  }
}

document.addEventListener('keydown', function (e) {
  if (e.key === 'Escape') vmCloseRateModal();
});
