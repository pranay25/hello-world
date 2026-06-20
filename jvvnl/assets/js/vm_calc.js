/**
 * vmCalcReverse — reverse extrapolation (pure functions, vm_ prefix).
 */
function vmCalcReverse(n, kv, poleTypeVal, budget, txData) {
  vmLoadRates();
  const err = function (msg) {
    return { error: msg, sections: [], total: 0, baseline: 0, fixedCost: 0, gap: 0, actualGap: 0, txData: txData || {} };
  };

  if (n < 2 || n > 5000) return err('Pole count must be between 2 and 5000.');
  if (!(budget > 0)) return err('Enter a valid budget amount.');

  const poleKey = vmPoleKey(poleTypeVal);
  const condKey = kv === 33 ? 'conductor_fog' : 'conductor_rabbit';
  const tx = txData || { count1ph: 0, count3ph: 0, totalDTs: 0, details: [] };
  const c1 = tx.count1ph || 0;
  const c3 = tx.count3ph || 0;
  const totalDTs = typeof tx.totalDTs === 'number' ? tx.totalDTs : (c1 + c3);

  const spare = Math.ceil(n * 0.03);
  const pinQty = kv === 11 ? n * 3 : 0;
  const discQty = kv === 33 ? n * 9 : Math.ceil(n / 6) * 3;

  const stayMin = VM_DEFAULT_RATES.stay_set.minFn(n);
  const stayBase = VM_DEFAULT_RATES.stay_set.baseFn(n);
  const stayMax = VM_DEFAULT_RATES.stay_set.maxFn(n);

  const condMin = VM_DEFAULT_RATES[condKey].minFn(n);
  const condBase = VM_DEFAULT_RATES[condKey].baseFn(n);
  const condMax = VM_DEFAULT_RATES[condKey].maxFn(n);

  let ewMin = 0;
  let ewBase = 0;
  let ewMax = 0;
  if (kv === 33) {
    ewMin = VM_DEFAULT_RATES.earth_wire.minFn(n);
    ewBase = VM_DEFAULT_RATES.earth_wire.baseFn(n);
    ewMax = VM_DEFAULT_RATES.earth_wire.maxFn(n);
  }

  const pitMin = VM_DEFAULT_RATES.earthing_pit.minFn(n, kv);
  const pitBase = VM_DEFAULT_RATES.earthing_pit.baseFn(n, kv);
  const pitMax = VM_DEFAULT_RATES.earthing_pit.maxFn(n, kv);

  const bindMin = VM_DEFAULT_RATES.binding_wire.minFn(n);
  const bindBase = VM_DEFAULT_RATES.binding_wire.baseFn(n);
  const bindMax = VM_DEFAULT_RATES.binding_wire.maxFn(n);

  const rodsBase = c3 * 3 + c1 * 4;
  const rodsMax = rodsBase + Math.ceil(totalDTs * 0.5);
  const giEarthMin = Math.max(0, totalDTs * 2);
  const giEarthBase = totalDTs * 3;
  const giEarthMax = totalDTs * 5;

  const laQty = c3 * 3 + c1 * 1;
  const doQty = totalDTs;

  function rc(key, qty, mult) {
    mult = mult || 1;
    return vmR(key) * qty * mult;
  }

  let fixedCost = 0;
  fixedCost += rc(poleKey, n);
  fixedCost += rc(poleKey, spare);
  if (kv === 11) fixedCost += rc('pin_ins_11kv', pinQty);
  fixedCost += rc(kv === 33 ? 'disc_ins_33kv' : 'disc_ins_11kv', discQty);
  fixedCost += rc('cross_arm', n);
  fixedCost += rc('cross_arm_clamp', n * 2);
  fixedCost += rc('cross_arm_brace', Math.ceil(n * 0.5));
  fixedCost += rc('gi_bolts', n);
  fixedCost += rc('danger_plate', Math.ceil(n / 10));
  fixedCost += rc('pole_tag', n);

  (tx.details || []).forEach(function (d) {
    if (d.key) fixedCost += rc(d.key, d.qty || 1);
  });

  fixedCost += rc('do_fuse', doQty);
  fixedCost += rc('lightning_arr', laQty);

  const qtyAdj = {
    stay_set: stayBase,
    conductor: condBase,
    earth_wire: kv === 33 ? ewBase : 0,
    earthing_pit: pitBase,
    binding_wire: bindBase,
    earth_rod_gi: rodsBase,
    gi_wire_earth: giEarthBase,
  };

  function variableCost(q) {
    let t = 0;
    const st = q.stay_set;
    t += rc('stay_set', st);
    t += rc('stay_clamp', st);
    t += rc('stay_insulator', st);
    t += rc('gi_wire_stay', st * 8);
    t += rc(condKey, q.conductor);
    if (kv === 33) t += rc('earth_wire', q.earth_wire);
    t += rc('earthing_pit', q.earthing_pit);
    t += rc('binding_wire', q.binding_wire);
    t += rc('earth_rod_gi', q.earth_rod_gi);
    t += rc('earth_plate_gi', q.earth_rod_gi);
    t += rc('gi_wire_earth', q.gi_wire_earth);
    return t;
  }

  const baseline = fixedCost + variableCost(qtyAdj);
  let gap = budget - baseline;

  const adjustables = [
    { rateKey: 'stay_set', qtyMin: stayMin, qtyBase: stayBase, qtyMax: stayMax, qk: 'stay_set' },
    { rateKey: condKey, qtyMin: condMin, qtyBase: condBase, qtyMax: condMax, qk: 'conductor' },
  ];
  if (kv === 33) {
    adjustables.push({ rateKey: 'earth_wire', qtyMin: ewMin, qtyBase: ewBase, qtyMax: ewMax, qk: 'earth_wire' });
  }
  adjustables.push(
    { rateKey: 'earthing_pit', qtyMin: pitMin, qtyBase: pitBase, qtyMax: pitMax, qk: 'earthing_pit' },
    { rateKey: 'binding_wire', qtyMin: bindMin, qtyBase: bindBase, qtyMax: bindMax, qk: 'binding_wire' },
    { rateKey: 'earth_rod_gi', qtyMin: rodsBase, qtyBase: rodsBase, qtyMax: rodsMax, qk: 'earth_rod_gi' },
    { rateKey: 'gi_wire_earth', qtyMin: giEarthMin, qtyBase: giEarthBase, qtyMax: giEarthMax, qk: 'gi_wire_earth' }
  );

  function readQ() {
    return {
      stay_set: qtyAdj.stay_set,
      conductor: qtyAdj.conductor,
      earth_wire: kv === 33 ? qtyAdj.earth_wire : 0,
      earthing_pit: qtyAdj.earthing_pit,
      binding_wire: qtyAdj.binding_wire,
      earth_rod_gi: qtyAdj.earth_rod_gi,
      gi_wire_earth: qtyAdj.gi_wire_earth,
    };
  }

  function getQty(a) {
    return qtyAdj[a.qk];
  }

  function setQty(a, nv) {
    qtyAdj[a.qk] = nv;
  }

  for (let iter = 0; iter < 28; iter++) {
    const q = readQ();
    const currentTotal = fixedCost + variableCost(q);
    const remaining = budget - currentTotal;
    if (Math.abs(remaining) < 0.5) break;

    let weights = [];
    adjustables.forEach(function (a) {
      const cur = getQty(a);
      const rate = vmR(a.rateKey);
      if (remaining > 0) {
        const head = a.qtyMax - cur;
        if (head > 1e-6) weights.push({ a: a, head: head, rate: rate });
      } else {
        const head = cur - a.qtyMin;
        if (head > 1e-6) weights.push({ a: a, head: head, rate: rate });
      }
    });

    const sumW = weights.reduce(function (s, w) {
      return s + w.rate * w.head;
    }, 0);
    if (sumW <= 0) break;

    weights.forEach(function (w) {
      const share = (w.rate * w.head) / sumW;
      const deltaMoney = remaining * share;
      const deltaQty = deltaMoney / vmR(w.a.rateKey);
      let nv = getQty(w.a) + deltaQty;
      nv = Math.max(w.a.qtyMin, Math.min(w.a.qtyMax, nv));
      nv = Math.round(nv * 1000) / 1000;
      setQty(w.a, nv);
    });
  }

  let qf = readQ();
  let finalTotal = fixedCost + variableCost(qf);
  let resGap = budget - finalTotal;
  if (Math.abs(resGap) > 0.25 && vmR('earthing_pit') > 0) {
    let np = qtyAdj.earthing_pit + resGap / vmR('earthing_pit');
    np = Math.max(pitMin, Math.min(pitMax, np));
    qtyAdj.earthing_pit = Math.round(np * 1000) / 1000;
    qf = readQ();
    finalTotal = fixedCost + variableCost(qf);
    resGap = budget - finalTotal;
  }

  const baseQtyMap = {
    stay_set: stayBase,
    conductor: condBase,
    earth_wire: ewBase,
    earthing_pit: pitBase,
    binding_wire: bindBase,
    earth_rod_gi: rodsBase,
    gi_wire_earth: giEarthBase,
  };

  function itemRow(key, baseQty, adjQty, fixedFlag) {
    const meta = vmRates[key] || VM_DEFAULT_RATES[key];
    const amt = vmR(key) * adjQty;
    return {
      key: key,
      name: meta ? meta.name : key,
      spec: meta ? meta.spec : '',
      unit: meta ? meta.unit : '',
      baseQty: baseQty,
      adjQty: adjQty,
      rate: vmR(key),
      amount: amt,
      fixed: !!fixedFlag,
      mult: 1,
    };
  }

  const sections = [];

  const poleRows = [
    itemRow(poleKey, n, n, true),
    itemRow(poleKey, spare, spare, true),
  ];
  sections.push({ id: 'poles', title: 'Poles & spare', icon: '📍', color: 'amber', items: poleRows });

  const insRows = [];
  if (kv === 11) insRows.push(itemRow('pin_ins_11kv', pinQty, pinQty, true));
  insRows.push(itemRow(kv === 33 ? 'disc_ins_33kv' : 'disc_ins_11kv', discQty, discQty, true));
  sections.push({ id: 'ins', title: 'Insulators', icon: '🔗', color: 'cyan', items: insRows });

  sections.push({
    id: 'cross',
    title: 'Cross arms & hardware',
    icon: '⚙️',
    color: 'violet',
    items: [
      itemRow('cross_arm', n, n, true),
      itemRow('cross_arm_clamp', n * 2, n * 2, true),
      itemRow('cross_arm_brace', Math.ceil(n * 0.5), Math.ceil(n * 0.5), true),
      itemRow('gi_bolts', n, n, true),
    ],
  });

  const stAdj = qtyAdj.stay_set;
  sections.push({
    id: 'stay',
    title: 'Stay sets',
    icon: '🔗',
    color: 'green',
    items: [
      itemRow('stay_set', stayBase, stAdj, false),
      itemRow('stay_clamp', stayBase, stAdj, false),
      itemRow('stay_insulator', stayBase, stAdj, false),
      itemRow('gi_wire_stay', stayBase * 8, stAdj * 8, false),
    ],
  });

  const condAdj = qtyAdj.conductor;
  sections.push({
    id: 'cond',
    title: 'Conductor',
    icon: '〰️',
    color: 'amber',
    items: [itemRow(condKey, condBase, condAdj, false)],
  });

  if (kv === 33) {
    sections.push({
      id: 'earthline',
      title: 'Earth wire (33 kV)',
      icon: '🌍',
      color: 'cyan',
      items: [itemRow('earth_wire', ewBase, qtyAdj.earth_wire, false)],
    });
  }

  sections.push({
    id: 'misc',
    title: 'Earthing pits & misc',
    icon: '🕳️',
    color: 'green',
    items: [
      itemRow('earthing_pit', pitBase, qtyAdj.earthing_pit, false),
      itemRow('binding_wire', bindBase, qtyAdj.binding_wire, false),
      itemRow('danger_plate', Math.ceil(n / 10), Math.ceil(n / 10), true),
      itemRow('pole_tag', n, n, true),
    ],
  });

  const dtRows = [];
  (tx.details || []).forEach(function (d) {
    const meta = vmRates[d.key] || VM_DEFAULT_RATES[d.key];
    const q = d.qty || 1;
    dtRows.push({
      key: d.key,
      name: meta ? meta.name : d.key,
      spec: meta ? meta.spec : '',
      unit: meta ? meta.unit : 'Nos',
      baseQty: q,
      adjQty: q,
      rate: vmR(d.key),
      amount: vmR(d.key) * q,
      fixed: true,
      mult: 1,
    });
  });
  if (dtRows.length > 0) {
    sections.push({ id: 'dt', title: 'Distribution transformers', icon: '🏭', color: 'blue', items: dtRows });
  }

  sections.push({
    id: 'dtprot',
    title: 'DT protection',
    icon: '🛡️',
    color: 'violet',
    items: [
      itemRow('do_fuse', doQty, doQty, true),
      itemRow('lightning_arr', laQty, laQty, true),
    ],
  });

  const rodAdj = qtyAdj.earth_rod_gi;
  sections.push({
    id: 'dtearth',
    title: 'DT earthing',
    icon: '⚡',
    color: 'amber',
    items: [
      itemRow('earth_rod_gi', rodsBase, rodAdj, false),
      itemRow('earth_plate_gi', rodsBase, rodAdj, false),
      itemRow('gi_wire_earth', giEarthBase, qtyAdj.gi_wire_earth, false),
    ],
  });

  sections.forEach(function (sec) {
    sec.items = sec.items.filter(function (it) {
      return it.key !== '_skip';
    });
    let st = 0;
    sec.items.forEach(function (it) {
      st += it.amount;
    });
    sec.sectionTotal = st;
  });

  let grand = 0;
  sections.forEach(function (s) {
    grand += s.sectionTotal;
  });

  const recon = {
    match: Math.abs(budget - grand) < 2,
    surplus: grand < budget - 1,
    deficit: grand > budget + 1,
    gapAmount: budget - grand,
  };

  return {
    sections: sections,
    total: grand,
    baseline: baseline,
    fixedCost: fixedCost,
    gap: gap,
    actualGap: budget - grand,
    budget: budget,
    n: n,
    kv: kv,
    poleType: poleTypeVal,
    lineLength: (n - 1) * 50,
    conductorType: condKey,
    recon: recon,
    baseQtyMap: baseQtyMap,
    txData: tx,
    condKey: condKey,
    poleKey: poleKey,
  };
}
