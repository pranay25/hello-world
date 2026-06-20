<?php
defined('JM_LINE_ESTIMATOR') || die(''); ?>

<div class="vm-topbar">
  <div class="vm-topbar-left">
    <div class="vm-logo-icon">⚡</div>
    <div>
      <h3 class="vm-title">VidyutMitra — Reverse Estimator</h3>
      <p class="vm-subtitle">Enter poles · budget · transformers → back-calculate quantities</p>
    </div>
  </div>
  <div class="vm-topbar-right">
    <button type="button" class="vm-btn-rates" onclick="vmOpenRateModal()">📋 Edit Rates</button>
    <span class="vm-badge">REVERSE MODE</span>
  </div>
</div>

<div class="vm-panel">
  <div class="vm-panel-stripe vm-stripe-amber"></div>
  <div class="vm-panel-title"><span class="vm-dot"></span> Known Inputs</div>

  <div style="margin-bottom:14px">
    <label class="vm-field-label">Voltage Level</label>
    <div class="vm-kv-row">
      <button type="button" class="vm-kv-btn vm-kv-active-11" id="vmBtn11" onclick="vmSelKV(11)">11 kV</button>
      <button type="button" class="vm-kv-btn" id="vmBtn33" onclick="vmSelKV(33)">33 kV</button>
    </div>
  </div>

  <div class="vm-input-grid">
    <div class="vm-field">
      <label class="vm-field-label">PCC Pole Type</label>
      <select id="vmPoleType">
        <option value="9m-200kg">PCC 9m / 200 kg — 11 kV Standard</option>
        <option value="9m-400kg">PCC 9m / 400 kg — 33 kV Standard</option>
        <option value="8m-200kg">PCC 8m / 200 kg — LT Line</option>
        <option value="11m-300kg">PCC 11m / 300 kg — 11 kV Heavy</option>
      </select>
    </div>
    <div class="vm-field">
      <label class="vm-field-label">Number of Poles (N)</label>
      <input type="number" id="vmPoleCount" placeholder="e.g. 30" min="2" max="5000">
    </div>
    <div class="vm-field">
      <label class="vm-field-label">Total Estimated Amount (₹)</label>
      <input type="number" id="vmBudget" class="vm-budget-input" placeholder="e.g. 850000" min="1">
    </div>
  </div>

  <div class="vm-panel-title" style="margin-top:16px;margin-bottom:10px">
    <span class="vm-dot vm-dot-v"></span> Distribution Transformers
    <span class="vm-panel-subtitle">(add capacitywise — optional)</span>
  </div>
  <div class="vm-tx-rows" id="vmTxRows"></div>
  <button type="button" class="vm-btn-add-tx" onclick="vmAddTx()">+ Add Distribution Transformer</button>
  <div id="vmTxChips" style="display:none;margin-top:10px"></div>

  <button type="button" class="vm-btn-solve" onclick="vmSolve()">⟵ EXTRAPOLATE QUANTITIES</button>
</div>

<div class="vm-recon-banner" id="vmReconBanner" style="display:none">
  <div class="vm-recon-icon" id="vmReconIcon"></div>
  <div class="vm-recon-body">
    <strong id="vmReconTitle"></strong>
    <p id="vmReconDesc"></p>
  </div>
  <div class="vm-recon-gap">
    <div class="vm-gap-label">BUDGET GAP</div>
    <div class="vm-gap-val" id="vmReconGap"></div>
  </div>
</div>

<div class="vm-var-grid" id="vmVarGrid">
  <div class="vm-var-card">
    <div class="vm-var-label">Budget Entered</div>
    <div class="vm-var-val vm-amber" id="vmVcBudget">—</div>
    <div class="vm-var-sub">Your estimate</div>
  </div>
  <div class="vm-var-card">
    <div class="vm-var-label">Baseline Cost</div>
    <div class="vm-var-val vm-cyan" id="vmVcBase">—</div>
    <div class="vm-var-sub">Minimum standard qty</div>
  </div>
  <div class="vm-var-card">
    <div class="vm-var-label">Absorbed Gap</div>
    <div class="vm-var-val vm-green" id="vmVcAbsorbed">—</div>
    <div class="vm-var-sub">Distributed to variable items</div>
  </div>
</div>

<div class="vm-adj-legend" id="vmAdjLegend" style="display:none">
  <strong>How quantities are adjusted:</strong>
  Fixed items (poles, insulators, cross arms) are governed by pole count — they cannot change.
  Variable items — <span class="vm-tag vm-tag-up">▲ INCREASED</span> stay sets, conductor buffer,
  earthing pits, binding wire — absorb the budget gap proportionally based on unit cost weight.
  If budget is below baseline, variable items are <span class="vm-tag vm-tag-dn">▼ REDUCED</span> to minimums and the shortfall is flagged.
</div>

<div id="vmAdjSection">
  <div id="vmResultsContainer">
    <div class="vm-empty">
      <div class="vm-empty-icon">🔌</div>
      <p>Enter poles, budget and click <strong>Extrapolate</strong> to back-calculate quantities.</p>
    </div>
  </div>

  <div class="vm-grand-bar" id="vmGrandBar" style="display:none">
    <div>
      <div class="vm-grand-label">Extrapolated Total</div>
      <div class="vm-grand-val" id="vmGrandVal">₹ —</div>
    </div>
    <div style="text-align:right">
      <div class="vm-grand-label">vs Budget</div>
      <div class="vm-grand-vs" id="vmGrandVs"></div>
    </div>
  </div>

  <div class="vm-action-row" id="vmActionRow" style="display:none">
    <button type="button" class="vm-btn-ghost" onclick="window.print()">🖨 Print</button>
    <button type="button" class="vm-btn-ghost" onclick="vmCopyBOQ()">📋 Copy BOQ</button>
    <button type="button" class="vm-btn-save" id="vmSaveBtn" onclick="vmSaveEstimate()">💾 Save Estimate</button>
  </div>
</div>

<div class="vm-history-section" id="vmHistorySection">
  <div class="vm-panel-title" style="margin-bottom:14px"><span class="vm-dot vm-dot-c"></span> Saved Estimates</div>
  <div id="vmHistoryList"><p class="vm-muted">Loading…</p></div>
</div>

<div class="vm-modal-overlay" id="vmRateModal" style="display:none" onclick="vmCloseIfOutside(event)">
  <div class="vm-modal" onclick="event.stopPropagation()">
    <div class="vm-modal-head">
      <span class="vm-modal-title">📋 Rate List</span>
      <div class="vm-modal-head-right">
        <span class="vm-saved-flash" id="vmSavedFlash">✓ Saved</span>
        <button type="button" class="vm-btn-ghost" onclick="vmResetRates()">↺ Reset</button>
        <button type="button" class="vm-modal-close" onclick="vmCloseRateModal()">✕</button>
      </div>
    </div>
    <div class="vm-modal-toolbar">
      <input type="search" class="vm-modal-search" id="vmRateSearch" placeholder="Search items…" autocomplete="off">
    </div>
    <div class="vm-modal-tab-bar" id="vmModalTabBar"></div>
    <div class="vm-modal-body">
      <table class="vm-rate-table">
        <thead>
          <tr>
            <th>Item</th>
            <th style="text-align:right;width:60px">Unit</th>
            <th style="text-align:right;width:130px">Rate (₹)</th>
          </tr>
        </thead>
        <tbody id="vmRateTableBody"></tbody>
      </table>
    </div>
    <div class="vm-modal-footer">
      <span class="vm-modal-note">Rates saved in browser. Apply on next Extrapolate.</span>
      <button type="button" class="vm-btn-solve vm-modal-save" onclick="vmSaveRates()">Save Rates</button>
    </div>
  </div>
</div>
