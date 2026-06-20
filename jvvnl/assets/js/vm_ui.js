/**
 * VidyutMitra estimator UI — vm_ prefix only.
 */
let vmKV = 11;
let vmTxCount = 0;
let vmLastRes = null;

function vmSelKV(v) {
  vmKV = v;
  const b11 = document.getElementById('vmBtn11');
  const b33 = document.getElementById('vmBtn33');
  const sel = document.getElementById('vmPoleType');
  if (b11) {
    b11.classList.toggle('vm-kv-active-11', v === 11);
    b11.classList.toggle('vm-kv-active', v === 11);
  }
  if (b33) {
    b33.classList.toggle('vm-kv-active', v === 33);
    b33.classList.toggle('vm-kv-muted', v !== 33);
  }
  if (sel) {
    if (v === 33) sel.value = '9m-400kg';
    else sel.value = '9m-200kg';
  }
}

function vmAddTx() {
  vmTxCount += 1;
  const id = vmTxCount;
  const wrap = document.getElementById('vmTxRows');
  if (!wrap) return;
  const div = document.createElement('div');
  div.className = 'vm-tx-row';
  div.id = 'vmTx-' + id;
  div.innerHTML =
    '<select class="vm-tx-phase"><option value="3">3-Phase</option><option value="1">1-Phase</option></select>' +
    '<select class="vm-tx-kva">' +
    '<optgroup label="3-Phase">' +
    '<option value="dt_3ph_25kva">25 kVA</option>' +
    '<option value="dt_3ph_63kva">63 kVA</option>' +
    '<option value="dt_3ph_100kva">100 kVA</option>' +
    '<option value="dt_3ph_200kva">200 kVA</option>' +
    '<option value="dt_3ph_315kva">315 kVA</option>' +
    '<option value="dt_3ph_500kva">500 kVA</option>' +
    '</optgroup>' +
    '<optgroup label="1-Phase">' +
    '<option value="dt_1ph_25kva">25 kVA</option>' +
    '<option value="dt_1ph_63kva">63 kVA</option>' +
    '<option value="dt_1ph_100kva">100 kVA</option>' +
    '</optgroup>' +
    '</select>' +
    '<button type="button" class="vm-btn-rm-tx" data-rm="' +
    id +
    '">✕</button>';
  wrap.appendChild(div);
  div.querySelector('.vm-btn-rm-tx').addEventListener('click', function () {
    vmRmTx(id);
  });
  vmRefreshTxChips();
}

function vmRmTx(id) {
  const el = document.getElementById('vmTx-' + id);
  if (el) el.remove();
  vmRefreshTxChips();
}

function vmGetTxData() {
  let count1ph = 0;
  let count3ph = 0;
  const details = [];
  document.querySelectorAll('.vm-tx-row').forEach(function (row) {
    const ph = row.querySelector('.vm-tx-phase');
    const kv = row.querySelector('.vm-tx-kva');
    if (!kv || !kv.value) return;
    const key = kv.value;
    const phase = ph && ph.value === '1' ? '1' : '3';
    if (phase === '1') count1ph += 1;
    else count3ph += 1;
    details.push({ phase: phase, key: key, qty: 1 });
  });
  const totalDTs = count1ph + count3ph;
  return {
    count1ph: count1ph,
    count3ph: count3ph,
    totalDTs: totalDTs,
    details: details,
  };
}

function vmRefreshTxChips() {
  const chips = document.getElementById('vmTxChips');
  const tx = vmGetTxData();
  if (!chips) return;
  if (tx.totalDTs === 0) {
    chips.style.display = 'none';
    chips.innerHTML = '';
    return;
  }
  chips.style.display = 'block';
  chips.innerHTML =
    '<span class="vm-chip">' +
    tx.totalDTs +
    ' DT(s)</span> &nbsp; <span class="vm-chip">3φ: ' +
    tx.count3ph +
    '</span> <span class="vm-chip">1φ: ' +
    tx.count1ph +
    '</span>';
}

function vmSolve() {
  vmLoadRates();
  const n = parseInt(document.getElementById('vmPoleCount').value, 10);
  const budget = parseFloat(String(document.getElementById('vmBudget').value).replace(/,/g, ''));
  const poleType = document.getElementById('vmPoleType').value;
  const tx = vmGetTxData();

  vmLastRes = vmCalcReverse(n, vmKV, poleType, budget, tx);
  if (vmLastRes.error) {
    alert(vmLastRes.error);
    return;
  }
  vmRenderResults(vmLastRes);
}

function vmRenderResults(result) {
  vmLastRes = result;
  const rc = result.recon || {};
  const banner = document.getElementById('vmReconBanner');
  const icon = document.getElementById('vmReconIcon');
  const title = document.getElementById('vmReconTitle');
  const desc = document.getElementById('vmReconDesc');
  const gapEl = document.getElementById('vmReconGap');

  const gapAmt = result.actualGap != null ? result.actualGap : rc.gapAmount;
  if (banner && icon && title && desc && gapEl) {
    banner.style.display = 'flex';
    if (Math.abs(gapAmt) < 2) {
      banner.className = 'vm-recon-banner vm-recon-match';
      icon.textContent = '✓';
      title.textContent = 'Budget reconciled';
      desc.textContent = 'Extrapolated total matches your budget within rounding.';
    } else if (gapAmt > 0) {
      banner.className = 'vm-recon-banner vm-recon-surplus';
      icon.textContent = '▼';
      title.textContent = 'Surplus vs extrapolated total';
      desc.textContent = 'Entered budget is higher than the adjusted BOQ total.';
    } else {
      banner.className = 'vm-recon-banner vm-recon-deficit';
      icon.textContent = '▲';
      title.textContent = 'Deficit vs budget';
      desc.textContent = 'Adjusted quantities exceed the entered budget slightly (check rates/min qty).';
    }
    gapEl.textContent = vmFmtRs(Math.abs(gapAmt));
  }

  document.getElementById('vmVcBudget').textContent = vmFmtRs(result.budget);
  document.getElementById('vmVcBase').textContent = vmFmtRs(result.baseline);
  document.getElementById('vmVcAbsorbed').textContent = vmFmtRs(Math.abs(result.gap || 0));

  const leg = document.getElementById('vmAdjLegend');
  if (leg) leg.style.display = 'block';

  const cont = document.getElementById('vmResultsContainer');
  if (!cont) return;
  let html = '';
  result.sections.forEach(function (sec) {
    if (!sec.items || sec.items.length === 0) return;
    html += '<div class="vm-section-card">';
    html += '<div class="vm-sec-head vm-h-' + sec.color + '"><span>' + sec.icon + '</span> ' + sec.title + '</div>';
    html +=
      '<div class="vm-col-row"><span>Item</span><span>Base Qty</span><span>Adj Qty</span><span>Δ Change</span><span>Rate</span><span>Amount</span></div>';
    html += '<div class="vm-item-list">';
    sec.items.forEach(function (it) {
      const d = Number(it.adjQty) - Number(it.baseQty);
      let dcls = 'eq';
      let dtxt = '—';
      if (Math.abs(d) > 0.001) {
        dcls = d > 0 ? 'up' : 'dn';
        dtxt = (d > 0 ? '+' : '') + vmFmt(d);
      }
      const fixed = it.fixed ? ' <span class="vm-tag-fixed">fixed</span>' : '';
      html += '<div class="vm-item-row">';
      html += '<div><div class="vm-item-name">' + it.name + fixed + '</div><div class="vm-item-spec">' + (it.spec || '') + '</div></div>';
      html += '<div class="vm-cell-base">' + vmFmt(it.baseQty) + '</div>';
      html += '<div class="vm-cell-adj">' + vmFmt(it.adjQty) + '</div>';
      html += '<div><span class="vm-delta vm-delta-' + dcls + '">' + dtxt + '</span></div>';
      html += '<div class="vm-cell-rate">₹' + vmFmt(it.rate) + '/' + it.unit + '</div>';
      html += '<div class="vm-cell-amt">' + vmFmtRs(it.amount) + '</div>';
      html += '</div>';
    });
    html += '</div>';
    html +=
      '<div class="vm-sec-foot"><span>Section Total</span><span class="vm-sec-total">' +
      vmFmtRs(sec.sectionTotal || 0) +
      '</span></div>';
    html += '</div>';
  });
  cont.innerHTML = html;

  document.getElementById('vmGrandVal').textContent = vmFmtRs(result.total);
  const vs = document.getElementById('vmGrandVs');
  if (vs) vs.textContent = vmFmtRs(result.budget - result.total);

  const ar = document.getElementById('vmActionRow');
  const gb = document.getElementById('vmGrandBar');
  if (ar) ar.style.display = 'flex';
  if (gb) gb.style.display = 'flex';

  const hs = document.getElementById('vmHistorySection');
  if (hs) hs.style.display = 'block';
}

function vmCopyBOQ() {
  if (!vmLastRes || !vmLastRes.sections) return;
  let t = 'VIDYUTMITRA — REVERSE ESTIMATE BOQ\n';
  t += 'Voltage: ' + vmLastRes.kv + ' kV | Poles: ' + vmLastRes.n + ' | Budget: ' + vmFmtRs(vmLastRes.budget) + '\n\n';
  vmLastRes.sections.forEach(function (sec) {
    t += '--- ' + sec.title + ' ---\n';
    sec.items.forEach(function (it) {
      t +=
        it.name +
        '\tBase:' +
        vmFmt(it.baseQty) +
        '\tAdj:' +
        vmFmt(it.adjQty) +
        '\t' +
        vmFmtRs(it.amount) +
        '\n';
    });
    t += 'Section: ' + vmFmtRs(sec.sectionTotal) + '\n\n';
  });
  t += 'GRAND: ' + vmFmtRs(vmLastRes.total);
  navigator.clipboard.writeText(t).then(function () {
    alert('BOQ copied to clipboard.');
  });
}

function vmSaveEstimate() {
  if (!vmLastRes || vmLastRes.error) return;
  const payload = {
    config: {
      voltageKV: vmLastRes.kv,
      poleType: vmLastRes.poleType,
      poleCount: vmLastRes.n,
      lineLength: vmLastRes.lineLength,
      conductorType: vmLastRes.condKey || 'conductor_rabbit',
    },
    budget: vmLastRes.budget,
    baseline: vmLastRes.baseline,
    grandTotal: vmLastRes.total,
    actualGap: vmLastRes.actualGap,
    sections: vmLastRes.sections,
    transformers: vmLastRes.txData && vmLastRes.txData.details ? vmLastRes.txData.details : [],
  };

  fetch('/jvvnl/api/save_estimate.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    credentials: 'same-origin',
    body: JSON.stringify(payload),
  })
    .then(function (r) {
      return r.json();
    })
    .then(function (j) {
      if (j.success) {
        alert('Estimate saved (ID #' + j.id + ').');
        vmLoadHistory();
      } else alert(j.error || 'Save failed');
    })
    .catch(function () {
      alert('Save failed — run migrate_vm_estimates.php if table missing.');
    });
}

function vmLoadHistory() {
  fetch('/jvvnl/admin/estimator_history.php', { credentials: 'same-origin' })
    .then(function (r) {
      return r.json();
    })
    .then(function (j) {
      const list = document.getElementById('vmHistoryList');
      if (!list) return;
      if (!j.success) {
        list.innerHTML =
          '<p class="vm-muted">' + escapeHtml(j.error || 'Could not load history — run migrate_vm_estimates.php') + '</p>';
        return;
      }
      if (!j.data) return;
      if (j.data.length === 0) {
        list.innerHTML = '<p class="vm-muted">No saved estimates yet.</p>';
        return;
      }
      let h =
        '<table class="vm-hist-table"><thead><tr><th>#</th><th>Date</th><th>kV</th><th>Poles</th><th>Line (km)</th><th>DTs</th><th>Budget</th><th>Total</th><th>Gap</th><th></th></tr></thead><tbody>';
      j.data.forEach(function (row, idx) {
        const km = (Number(row.line_length || 0) / 1000).toFixed(3);
        const gap = Number(row.budget_gap || 0);
        const st =
          Math.abs(gap) < 2 ? '<span class="vm-hist-ok">OK</span>' : gap > 0 ? '<span class="vm-hist-warn">+</span>' : '<span class="vm-hist-err">−</span>';
        h += '<tr>';
        h += '<td>' + row.id + '</td>';
        h += '<td>' + (row.created_at || '').replace(' ', ' · ') + '</td>';
        h += '<td>' + row.voltage_kv + '</td>';
        h += '<td>' + row.pole_count + '</td>';
        h += '<td>' + km + '</td>';
        h += '<td>' + row.dt_count + '</td>';
        h += '<td>' + vmFmtRs(row.budget_amount) + '</td>';
        h += '<td>' + vmFmtRs(row.extrapolated_total) + '</td>';
        h += '<td>' + vmFmtRs(gap) + ' ' + st + '</td>';
        h +=
          '<td><button type="button" class="vm-btn-ghost vm-btn-xs" data-vm-view="' +
          row.id +
          '">View</button></td>';
        h += '</tr>';
        h +=
          '<tr class="vm-hist-detail-row" id="vmHistDet-' +
          row.id +
          '" style="display:none"><td colspan="10"><pre class="vm-hist-pre">' +
          escapeHtml(row.sections_json || '{}') +
          '</pre></td></tr>';
      });
      h += '</tbody></table>';
      list.innerHTML = h;
      list.querySelectorAll('[data-vm-view]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          const id = btn.getAttribute('data-vm-view');
          const row = document.getElementById('vmHistDet-' + id);
          if (row) row.style.display = row.style.display === 'none' ? 'table-row' : 'none';
        });
      });
      const hs = document.getElementById('vmHistorySection');
      if (hs) hs.style.display = 'block';
    })
    .catch(function () {
      const list = document.getElementById('vmHistoryList');
      if (list) {
        list.innerHTML =
          '<p class="vm-muted">Could not load history — check network or sign in again.</p>';
      }
    });
}

function escapeHtml(s) {
  const d = document.createElement('div');
  d.textContent = s;
  return d.innerHTML;
}

document.addEventListener('DOMContentLoaded', function () {
  vmLoadRates();
  if (document.getElementById('vmBtn11')) vmSelKV(11);
  vmLoadHistory();
});
