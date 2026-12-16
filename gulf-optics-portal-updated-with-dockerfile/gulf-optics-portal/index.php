<?php
session_start();
require_once __DIR__ . '/config.php';
if (empty($_SESSION['gulf_optics_logged_in'])) {
    header('Location: login.php');
    exit;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Gulf Optics — Order & Billing Portal</title>
<link rel="stylesheet" href="assets/style.css">
<script src="https://cdnjs.cloudflare.com/ajax/libs/Chart.js/4.4.4/chart.umd.min.js"></script>
</head>
<body>
<header class="topbar">
  <div class="brand-row">
    <div class="dot"></div>
    <div>
      <div class="name">Gulf Optics</div>
      <div class="sub">Order &amp; billing portal</div>
    </div>
  </div>
  <div class="topbar-right">
    <div class="pk-clock" title="Karachi, Pakistan time (PKT, UTC+5)">
      <div class="pk-time" id="clock-time">--:--:--</div>
      <div class="pk-date"><span id="clock-date">—</span> · Karachi</div>
    </div>
    <a class="logout-btn" href="api/logout.php">Sign out</a>
  </div>
</header>

<nav class="tabs">
  <button class="tab-btn active" data-tab="new-order">+ New order</button>
  <button class="tab-btn" data-tab="records">Records</button>
  <button class="tab-btn" data-tab="reports">Reports</button>
  <button class="tab-btn" data-tab="settings">Settings</button>
</nav>

<main>

  <!-- ===================== NEW ORDER ===================== -->
  <section id="tab-new-order" class="tab-panel active">
    <div class="panel">
      <h2>New order</h2>
      <form id="order-form">
        <div class="grid c3">
          <div class="field"><label>Customer name <span class="req">*</span></label>
            <input id="f-customerName" name="customer_name" placeholder="Full name" /></div>
          <div class="field"><label>Contact number <span class="opt">(optional)</span></label>
            <div class="contact-with-whatsapp">
              <input id="f-contactNumber" name="contact_number" placeholder="03xx xxxxxxx" autocomplete="off" />
              <button type="button" id="whatsapp-btn" class="whatsapp-btn" disabled title="Enter a valid number to open WhatsApp">
                <svg viewBox="0 0 24 24" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2 22l5.29-1.39a9.9 9.9 0 0 0 4.75 1.21h.01c5.46 0 9.9-4.45 9.9-9.91C21.96 6.45 17.5 2 12.04 2Zm0 18.06h-.01a8.2 8.2 0 0 1-4.19-1.15l-.3-.18-3.14.82.84-3.06-.2-.31a8.17 8.17 0 0 1-1.26-4.36c0-4.53 3.69-8.22 8.24-8.22 2.2 0 4.27.86 5.82 2.42a8.15 8.15 0 0 1 2.41 5.81c0 4.53-3.7 8.23-8.21 8.23Zm4.51-6.16c-.25-.12-1.46-.72-1.68-.8-.23-.08-.39-.12-.56.12-.16.25-.64.8-.78.96-.15.16-.29.18-.54.06-.25-.12-1.04-.38-1.99-1.23-.73-.66-1.23-1.46-1.37-1.71-.14-.25-.02-.38.11-.51.11-.11.25-.29.37-.43.12-.15.16-.25.24-.41.08-.16.04-.31-.02-.43-.06-.12-.56-1.35-.77-1.85-.2-.48-.41-.42-.56-.43h-.48c-.16 0-.42.06-.64.31-.22.25-.85.83-.85 2.03s.87 2.36.99 2.52c.12.16 1.71 2.61 4.15 3.66.58.25 1.03.4 1.38.51.58.18 1.11.16 1.53.1.47-.07 1.46-.6 1.66-1.18.21-.58.21-1.07.15-1.18-.07-.11-.23-.17-.48-.29Z"/></svg>
                WhatsApp
              </button>
            </div>
          </div>
          <div class="field"><label>Email <span class="opt">(optional)</span></label>
            <input id="f-email" type="email" name="email" placeholder="name@example.com" /></div>
          <div class="field"><label>Order date <span class="req">*</span></label>
            <div class="date-with-cal">
              <input id="f-orderDate" type="text" name="order_date" placeholder="DD-MM-YYYY" maxlength="10" />
              <input id="f-orderDate-native" type="date" class="cal-native" tabindex="-1" />
            </div></div>
          <div class="field"><label>Delivery date <span class="req">*</span></label>
            <div class="date-with-cal">
              <input id="f-deliveryDate" type="text" name="delivery_date" placeholder="DD-MM-YYYY" maxlength="10" />
              <input id="f-deliveryDate-native" type="date" class="cal-native" tabindex="-1" />
            </div></div>
          <div class="field"><label>Status <span class="req">*</span></label>
            <select id="f-status" name="status">
              <option value="Pending">Pending</option>
              <option value="Delivered">Delivered</option>
            </select></div>
          <div class="field"><label>Number of frames in this order <span class="req">*</span></label>
            <input id="f-orderCount" type="number" min="1" max="10" value="1" /></div>
        </div>

        <div id="history-panel" class="history-panel hidden"></div>

        <div id="items-wrap"></div>

        <div class="save-row">
          <span class="save-msg" id="save-msg"></span>
          <button type="reset" class="btn" id="clear-btn">Clear form</button>
          <button type="submit" class="btn primary">Save order</button>
        </div>
      </form>
    </div>
  </section>

  <!-- ===================== RECORDS ===================== -->
  <section id="tab-records" class="tab-panel">
    <div class="panel">
      <h2>Records</h2>
      <div class="sub-tabs">
        <button class="sub-tab-btn active" data-status="Pending">Pending glasses</button>
        <button class="sub-tab-btn" data-status="Delivered">Delivered glasses</button>
        <button class="sub-tab-btn" data-status="all">All</button>
      </div>
      <div class="search-row">
        <input id="search-input" placeholder="Search by name, order number, contact number, or email" />
        <a class="btn sm" id="export-today-btn" href="api/orders_export.php?date=today" target="_blank" rel="noopener">Download today's orders (CSV)</a>
        <input type="date" id="export-date-picker" title="Pick a different day to export" />
      </div>
      <div id="records-table" class="table-wrap"></div>
    </div>
  </section>

  <!-- ===================== REPORTS ===================== -->
  <section id="tab-reports" class="tab-panel">
    <div class="panel">
      <h2>Reports</h2>
      <div class="report-range">
        <button class="range-btn active" data-range="day">Today</button>
        <button class="range-btn" data-range="month">This month</button>
        <button class="range-btn" data-range="year">This year</button>
      </div>

      <div class="report-asof" id="report-asof"></div>

      <div class="stats-row" id="report-stats"></div>

      <div class="grid c2" style="margin-top:18px;">
        <div class="chart-card">
          <h3>Revenue trend</h3>
          <canvas id="trend-chart" height="220"></canvas>
        </div>
        <div class="chart-card">
          <h3>Best &amp; low selling models</h3>
          <div id="selling-lists"></div>
        </div>
      </div>
    </div>
  </section>

  <!-- ===================== SETTINGS ===================== -->
  <section id="tab-settings" class="tab-panel">
    <div class="panel">
      <h2>Settings — master data</h2>
      <p class="settings-hint">Manage the option lists used across the portal. Everything here is saved to the database permanently — nothing resets when the app restarts.</p>

      <div class="settings-card" style="margin-bottom:18px;max-width:420px;">
        <h3>Change password</h3>
        <form id="password-form" class="password-form">
          <input type="password" id="pw-current" placeholder="Current password" autocomplete="current-password" required />
          <input type="password" id="pw-new" placeholder="New password" autocomplete="new-password" required />
          <input type="password" id="pw-confirm" placeholder="Confirm new password" autocomplete="new-password" required />
          <button type="submit" class="btn primary sm">Update password</button>
          <span class="save-msg" id="pw-msg"></span>
        </form>
      </div>

      <div id="settings-grid" class="settings-grid"></div>
    </div>
  </section>

</main>

<!-- Receipt modal -->
<div id="receipt-overlay" class="overlay hidden">
  <div class="receipt-card">
    <button class="close-btn" id="close-receipt">✕</button>
    <div id="receipt-body"></div>
  </div>
</div>

<script src="assets/app.js"></script>
</body>
</html>
