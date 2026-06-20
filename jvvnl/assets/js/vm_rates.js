/**
 * VidyutMitra Reverse Estimator — rates + localStorage (vm_ prefix only).
 */
const VM_DEFAULT_RATES = {
  pole_9m_200kg: { name: 'PCC Pole 9m / 200 kg', spec: '11kV Std, IS 1678', unit: 'Nos', rate: 4200, fixed: true },
  pole_9m_400kg: { name: 'PCC Pole 9m / 400 kg', spec: '33kV Std, IS 1678', unit: 'Nos', rate: 6800, fixed: true },
  pole_8m_200kg: { name: 'PCC Pole 8m / 200 kg', spec: 'LT Line, IS 1678', unit: 'Nos', rate: 3500, fixed: true },
  pole_11m_300kg: { name: 'PCC Pole 11m / 300 kg', spec: '11kV Heavy, IS 1678', unit: 'Nos', rate: 7200, fixed: true },
  pin_ins_11kv: { name: 'Pin Insulator 11 kV', spec: 'Porcelain/Polymer IS 731', unit: 'Nos', rate: 185, fixed: true },
  disc_ins_11kv: { name: 'Disc Insulator 11 kV', spec: '70 kN Cap & Pin IS 731', unit: 'Nos', rate: 210, fixed: true },
  disc_ins_33kv: { name: 'Disc Insulator 33 kV', spec: '120 kN Cap & Pin IS 731', unit: 'Nos', rate: 390, fixed: true },
  cross_arm: { name: 'MS Cross Arm (Channel)', spec: '75×40 mm 1.8m IS 2062', unit: 'Nos', rate: 680, fixed: true },
  cross_arm_clamp: { name: 'Cross Arm Clamp (U-Bolt)', spec: 'GI Hot-Dip, M16', unit: 'Nos', rate: 95, fixed: true },
  cross_arm_brace: { name: 'Cross Arm Brace', spec: 'MS Flat 40×6mm', unit: 'Nos', rate: 155, fixed: true },
  gi_bolts: { name: 'GI Nuts & Bolts Assorted', spec: 'Per pole hardware set', unit: 'Set', rate: 120, fixed: true },
  stay_set: {
    name: 'Stay Set (GI Rod + Anchor)', spec: '12mm dia 2.5m + plate', unit: 'Set', rate: 1450, fixed: false,
    minFn: function (n) { return Math.floor(n / 6); },
    baseFn: function (n) { return Math.round(Math.floor(n / 6) * 1.5); },
    maxFn: function (n) { return Math.floor(n / 6) * 2; },
  },
  stay_clamp: { name: 'Stay Clamp', spec: 'GI Hot-Dip', unit: 'Nos', rate: 145, fixed: false, pairOf: 'stay_set' },
  stay_insulator: { name: 'Stay Insulator (Egg Type)', spec: '11/33 kV', unit: 'Nos', rate: 75, fixed: false, pairOf: 'stay_set' },
  gi_wire_stay: { name: 'GI Wire for Stay', spec: '4mm Stranded IS 280', unit: 'kg', rate: 90, fixed: false, pairOf: 'stay_set', mult: 8 },
  conductor_rabbit: {
    name: 'Rabbit ACSR Conductor', spec: '7/3.35mm 50sqmm IS 398', unit: 'm', rate: 62, fixed: false,
    minFn: function (n) { return Math.ceil((n - 1) * 50 * 1.00 * 3); },
    baseFn: function (n) { return Math.ceil((n - 1) * 50 * 1.08 * 3); },
    maxFn: function (n) { return Math.ceil((n - 1) * 50 * 1.15 * 3); },
  },
  conductor_fog: {
    name: 'FOG ACSR Conductor', spec: '7/4.09mm 100sqmm IS 398', unit: 'm', rate: 118, fixed: false,
    minFn: function (n) { return Math.ceil((n - 1) * 50 * 1.00 * 3); },
    baseFn: function (n) { return Math.ceil((n - 1) * 50 * 1.08 * 3); },
    maxFn: function (n) { return Math.ceil((n - 1) * 50 * 1.15 * 3); },
  },
  earth_wire: {
    name: 'Earth Wire / Ground Wire', spec: '7/3.15mm GI IS 1835', unit: 'm', rate: 38, fixed: false,
    minFn: function (n) { return Math.ceil((n - 1) * 50 * 1.00); },
    baseFn: function (n) { return Math.ceil((n - 1) * 50 * 1.05); },
    maxFn: function (n) { return Math.ceil((n - 1) * 50 * 1.12); },
  },
  earthing_pit: {
    name: 'Earthing Pit (Line Pole)', spec: 'GI Rod+Plate+Salt+Charcoal', unit: 'Nos', rate: 2800, fixed: false,
    minFn: function (n, kv) { return Math.ceil(n / (kv === 33 ? 10 : 20)); },
    baseFn: function (n, kv) { return Math.ceil(n / (kv === 33 ? 10 : 20)); },
    maxFn: function (n, kv) { return Math.ceil(n / (kv === 33 ? 6 : 12)); },
  },
  binding_wire: {
    name: 'Binding Wire GI', spec: '3mm Annealed IS 280', unit: 'kg', rate: 85, fixed: false,
    minFn: function (n) { return Math.ceil(n * 3 * 0.4); },
    baseFn: function (n) { return Math.ceil(n * 3 * 0.5); },
    maxFn: function (n) { return Math.ceil(n * 3 * 0.7); },
  },
  danger_plate: { name: 'Danger Plate', spec: 'MS Enamel Painted', unit: 'Nos', rate: 120, fixed: true },
  pole_tag: { name: 'Pole Number Tag', spec: 'Aluminium Stamped', unit: 'Nos', rate: 35, fixed: true },
  earth_rod_gi: { name: 'GI Earth Rod (DT Earthing)', spec: '40mm dia 2m IS 3043', unit: 'Nos', rate: 850, fixed: false },
  earth_plate_gi: { name: 'GI Earth Electrode Plate', spec: '600×600×6mm IS 3043', unit: 'Nos', rate: 1200, fixed: false },
  gi_wire_earth: { name: 'GI Wire for DT Earthing', spec: '8 SWG IS 280', unit: 'kg', rate: 90, fixed: false },
  do_fuse: { name: 'Drop-Out (DO) Fuse Set', spec: '11kV 100A IS 9385', unit: 'Set', rate: 2800, fixed: true },
  lightning_arr: { name: 'Lightning Arrestor (LA)', spec: '9kV/30kV Polymer IS 3070', unit: 'Nos', rate: 1450, fixed: true },
  dt_3ph_25kva: { name: '3-Phase DT 25 kVA', spec: '11kV/433V ONAN IS 2026', unit: 'Nos', rate: 62000 },
  dt_3ph_63kva: { name: '3-Phase DT 63 kVA', spec: '11kV/433V ONAN IS 2026', unit: 'Nos', rate: 88000 },
  dt_3ph_100kva: { name: '3-Phase DT 100 kVA', spec: '11kV/433V ONAN IS 2026', unit: 'Nos', rate: 125000 },
  dt_3ph_200kva: { name: '3-Phase DT 200 kVA', spec: '11kV/433V ONAN IS 2026', unit: 'Nos', rate: 195000 },
  dt_3ph_315kva: { name: '3-Phase DT 315 kVA', spec: '11kV/433V ONAN IS 2026', unit: 'Nos', rate: 285000 },
  dt_3ph_500kva: { name: '3-Phase DT 500 kVA', spec: '11kV/433V ONAN IS 2026', unit: 'Nos', rate: 420000 },
  dt_1ph_25kva: { name: '1-Phase DT 25 kVA', spec: '11kV/240V ONAN IS 2026', unit: 'Nos', rate: 38000 },
  dt_1ph_63kva: { name: '1-Phase DT 63 kVA', spec: '11kV/240V ONAN IS 2026', unit: 'Nos', rate: 55000 },
  dt_1ph_100kva: { name: '1-Phase DT 100 kVA', spec: '11kV/240V ONAN IS 2026', unit: 'Nos', rate: 75000 },
};

let vmRates = {};

function vmLoadRates() {
  try {
    const saved = JSON.parse(localStorage.getItem('vm_rev_rates') || '{}');
    vmRates = {};
    for (const k in VM_DEFAULT_RATES) {
      vmRates[k] = Object.assign({}, VM_DEFAULT_RATES[k]);
      if (saved[k] !== undefined && saved[k] !== null) {
        vmRates[k].rate = Number(saved[k]);
      }
    }
  } catch (e) {
    vmRates = JSON.parse(JSON.stringify(VM_DEFAULT_RATES));
  }
}

function vmPersistRates() {
  const out = {};
  for (const k in vmRates) {
    out[k] = vmRates[k].rate;
  }
  localStorage.setItem('vm_rev_rates', JSON.stringify(out));
}

function vmResetRates() {
  if (!window.confirm('Reset all rates to default values?')) return;
  localStorage.removeItem('vm_rev_rates');
  vmLoadRates();
  if (typeof vmRenderRateTable === 'function') vmRenderRateTable();
}

function vmR(key) {
  return vmRates[key] && vmRates[key].rate ? Number(vmRates[key].rate) : 0;
}

function vmFmt(n) {
  return Number(n).toLocaleString('en-IN');
}

function vmFmtRs(n) {
  return '₹\u202f' + Number(Math.round(n)).toLocaleString('en-IN');
}

function vmCapKey(ph, cap) {
  return 'dt_' + ph + '_' + cap.replace(' kVA', 'kva').toLowerCase();
}

function vmPoleKey(v) {
  const m = {
    '9m-200kg': 'pole_9m_200kg',
    '9m-400kg': 'pole_9m_400kg',
    '8m-200kg': 'pole_8m_200kg',
    '11m-300kg': 'pole_11m_300kg',
  };
  return m[v] || 'pole_9m_200kg';
}

vmLoadRates();
