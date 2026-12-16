<?php
require_once __DIR__ . '/config.php';
// Public by design: anyone with the exact token (from the QR code / receipt link)
// can view this one invoice. No session/login required, so a customer can open
// it on their own phone by scanning the printed QR code.

$token = $_GET['token'] ?? '';
$pdo = get_db();
$order = null;

if ($token !== '') {
    $stmt = $pdo->prepare('SELECT * FROM orders WHERE public_token = ?');
    $stmt->execute([$token]);
    $order = $stmt->fetch();
}

$totalAmount = 0; $advanceAmount = 0; $pendingAmount = 0;
if ($order) {
    $totalAmount = (float)$order['selling_price'];
    $advanceAmount = $order['status'] === 'Delivered' ? $totalAmount : (float)$order['advance_amount'];
    $pendingAmount = max(0, $totalAmount - $advanceAmount);
}

function money($n) { return 'PKR ' . number_format((float)$n, 2); }
function e($v) { return htmlspecialchars($v ?? '', ENT_QUOTES, 'UTF-8'); }

$selfUrl = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off' ? 'https://' : 'http://')
    . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8" />
<meta name="viewport" content="width=device-width, initial-scale=1" />
<title><?= $order ? 'Invoice ' . e($order['order_number']) : 'Invoice not found' ?> — Gulf Optics</title>
<style>
  :root{
    --g-green:#7cbb3f; --g-green-dark:#5b9424; --g-purple:#453a8f; --g-ink:#26262f;
    --g-muted:#767686; --g-line:#e4e2ec;
  }
  *{box-sizing:border-box;}
  body{margin:0;font-family:"Segoe UI",Arial,sans-serif;background:#e9e9ee;color:var(--g-ink);}
  .toolbar{max-width:820px;margin:0 auto;padding:16px 0 0;display:flex;justify-content:flex-end;gap:10px;}
  .toolbar button, .toolbar a{
    border:1px solid var(--g-purple);background:var(--g-purple);color:#fff;padding:9px 18px;
    border-radius:8px;font-size:13px;font-weight:600;cursor:pointer;text-decoration:none;
  }
  .toolbar button.ghost{background:#fff;color:var(--g-purple);}

  .page{
    width:210mm;min-height:297mm;margin:16px auto 40px;background:#fff;position:relative;
    box-shadow:0 10px 40px rgba(30,20,60,.18);padding:0 0 0 14mm;overflow:hidden;
  }
  .side-strip{
    position:absolute;left:0;top:0;bottom:0;width:14mm;
    background:linear-gradient(180deg,var(--g-green),var(--g-green-dark));
  }
  .content{padding:14mm 14mm 12mm;}

  .head{display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid var(--g-green);padding-bottom:14px;margin-bottom:18px;}
  .brand{display:flex;align-items:center;gap:12px;}
  .brand .wordmark{line-height:1;}
  .brand .wordmark .gulf{color:var(--g-green);font-size:26px;font-weight:800;letter-spacing:.5px;}
  .brand .wordmark .optics{color:var(--g-purple);font-size:20px;font-weight:800;letter-spacing:3px;margin-top:-2px;}
  .brand .tag{font-size:10.5px;color:var(--g-muted);margin-top:4px;max-width:260px;font-style:italic;}

  .qr-block{text-align:center;font-size:10px;color:var(--g-muted);}
  .qr-block .qrcode{padding:6px;border:1px solid var(--g-line);border-radius:8px;display:inline-block;}
  .qr-block .cap{margin-top:5px;font-weight:600;color:var(--g-ink);}

  .meta-row{display:flex;justify-content:space-between;gap:24px;margin-bottom:22px;}
  .meta-col h4{margin:0 0 8px;font-size:10.5px;text-transform:uppercase;letter-spacing:.6px;color:var(--g-purple);}
  .meta-col div{font-size:13px;margin-bottom:3px;}
  .meta-col .muted{color:var(--g-muted);font-size:11.5px;}
  .invoice-id{font-size:22px;font-weight:800;color:var(--g-ink);}
  .status-pill{display:inline-block;margin-top:6px;padding:3px 12px;border-radius:20px;font-size:11px;font-weight:700;
    background:<?= (isset($order['status']) && $order['status']==='Delivered') ? '#e7f4e0' : '#fdf1de' ?>;
    color:<?= (isset($order['status']) && $order['status']==='Delivered') ? 'var(--g-green-dark)' : '#9a6a12' ?>;}

  table.items{width:100%;border-collapse:collapse;margin-bottom:18px;}
  table.items th{background:var(--g-purple);color:#fff;font-size:10.5px;text-transform:uppercase;letter-spacing:.4px;padding:9px 10px;text-align:left;}
  table.items td{padding:9px 10px;border-bottom:1px solid var(--g-line);font-size:12.5px;vertical-align:top;}
  table.items td.num{text-align:right;white-space:nowrap;}
  table.items tr:last-child td{border-bottom:none;}

  .frame-photo-box{margin-bottom:18px;}
  .frame-photo-box img{max-width:220px;max-height:220px;width:auto;height:auto;border:1px solid var(--g-line);border-radius:8px;display:block;object-fit:contain;}

  .rx-card{border:2px solid var(--g-ink);border-radius:8px;padding:12px 14px;margin-bottom:18px;max-width:480px;}
  .remarks-box{border:1px dashed var(--g-line);border-radius:8px;padding:10px 14px;margin:14px 0;background:#fcfbf8;}
  .remarks-label{font-size:10.5px;font-weight:700;text-transform:uppercase;letter-spacing:.4px;color:var(--g-purple);margin-bottom:4px;}
  .remarks-box p{margin:0;font-size:12.5px;}
  .rx-card-h1{text-align:center;font-weight:800;font-size:17px;letter-spacing:1px;color:var(--g-purple);}
  .rx-card-h2{text-align:center;font-weight:700;font-size:12px;letter-spacing:1.5px;margin-bottom:8px;}
  .rx-card-meta-row{display:flex;justify-content:space-between;font-size:11.5px;margin-bottom:8px;}
  .rx-card-tbl{width:100%;border-collapse:collapse;font-size:11px;}
  .rx-card-tbl th,.rx-card-tbl td{border:1px solid var(--g-ink);padding:5px 3px;text-align:center;}
  .rx-card-tbl thead tr:first-child th:first-child{background:var(--g-purple);color:#fff;}
  .rx-card-foot{text-align:right;font-size:10.5px;color:var(--g-muted);margin-top:6px;}

  .totals{display:flex;justify-content:flex-end;margin-bottom:26px;}
  .totals table{border-collapse:collapse;min-width:260px;}
  .totals td{padding:6px 4px;font-size:13px;}
  .totals td.k{color:var(--g-muted);}
  .totals td.v{text-align:right;font-variant-numeric:tabular-nums;}
  .totals tr.grand td{border-top:2px solid var(--g-ink);font-size:16px;font-weight:800;padding-top:10px;}

  .footer{border-top:1px solid var(--g-line);padding-top:14px;text-align:center;}
  .footer .tagline{color:var(--g-purple);font-weight:700;font-size:13px;margin-bottom:8px;}
  .footer .people{font-size:11px;color:var(--g-ink);margin-bottom:4px;}
  .footer .people b{color:var(--g-purple);}
  .footer .addr{font-size:10.5px;color:var(--g-muted);}

  .notfound{max-width:520px;margin:80px auto;background:#fff;border-radius:12px;padding:40px;text-align:center;box-shadow:0 10px 40px rgba(30,20,60,.12);}

  @media print{
    body{background:#fff;}
    .toolbar{display:none;}
    .page{box-shadow:none;margin:0;width:auto;min-height:auto;}
    @page{size:A4;margin:0;}
  }
</style>
</head>
<body>

<?php if (!$order): ?>
  <div class="notfound">
    <h2>Invoice not found</h2>
    <p style="color:#767686;">This invoice link is invalid or the token is missing. Please check the link or ask Gulf Optics to resend it.</p>
  </div>
<?php else: ?>

  <div class="toolbar">
    <button class="ghost" onclick="window.close()">Close</button>
    <button onclick="window.print()">Print / Save as PDF</button>
  </div>

  <div class="page">
    <div class="side-strip"></div>
    <div class="content">

      <div class="head">
        <div class="brand">
          <svg width="52" height="52" viewBox="0 0 52 52" aria-hidden="true">
            <circle cx="26" cy="26" r="19" fill="none" stroke="#7cbb3f" stroke-width="7" stroke-dasharray="88 30" stroke-linecap="round" transform="rotate(-52 26 26)"/>
            <circle cx="31" cy="26" r="8" fill="#453a8f"/>
          </svg>
          <div class="wordmark">
            <div class="gulf">GULF</div>
            <div class="optics">OPTICS</div>
            <div class="tag">Deals in: All kind of Frames &amp; Sun Glasses</div>
          </div>
        </div>
        <div class="qr-block">
          <div class="qrcode" id="qrcode"></div>
          <div class="cap">Scan to reopen this invoice</div>
        </div>
      </div>

      <div class="meta-row">
        <div class="meta-col">
          <h4>Billed to</h4>
          <div style="font-weight:700;"><?= e($order['customer_name']) ?></div>
          <?php if ($order['contact_number']): ?><div class="muted"><?= e($order['contact_number']) ?></div><?php endif; ?>
          <?php if ($order['email']): ?><div class="muted"><?= e($order['email']) ?></div><?php endif; ?>
        </div>
        <div class="meta-col" style="text-align:right;">
          <div class="invoice-id">#<?= e($order['order_number']) ?></div>
          <div class="muted">Order date: <?= e(date('d-m-Y', strtotime($order['order_date']))) ?></div>
          <?php if (!empty($order['order_time'])): ?><div class="muted">Order time: <?= e(fmt_time12($order['order_time'])) ?> (PKT)</div><?php endif; ?>
          <div class="muted">Delivery date: <?= e(date('d-m-Y', strtotime($order['delivery_date']))) ?></div>
          <div class="status-pill"><?= e($order['status']) ?><?= $order['is_returned'] ? ' · Returned' : '' ?></div>
        </div>
      </div>

      <table class="items">
        <thead><tr><th>Item</th><th>Details</th><th class="num">Amount</th></tr></thead>
        <tbody>
          <tr>
            <td><strong>Frame &amp; Lens</strong></td>
            <td>
              <?= e($order['frame_type']) ?><?= $order['frame_model'] ? ' · '.e($order['frame_model']) : '' ?><?= $order['brand'] ? ' · '.e($order['brand']) : '' ?><br/>
              <span style="color:var(--g-muted);">
                <?= e($order['lens_type']) ?><?= $order['lens_colour'] ? ' · '.e($order['lens_colour']) : '' ?><?= $order['product_quality'] ? ' · '.e($order['product_quality']) : '' ?>
              </span>
            </td>
            <td class="num"><?= money($order['selling_price']) ?></td>
          </tr>
        </tbody>
      </table>

      <?php if (!empty($order['frame_photo'])): ?>
      <div class="frame-photo-box">
        <img src="uploads/frames/<?= e($order['frame_photo']) ?>" alt="Frame photo" />
      </div>
      <?php endif; ?>

      <?php if (!empty($order['remarks'])): ?>
      <div class="remarks-box">
        <div class="remarks-label">Special requirements / remarks</div>
        <p><?= nl2br(e($order['remarks'])) ?></p>
      </div>
      <?php endif; ?>

      <div class="rx-card">
        <div class="rx-card-h1">GULF OPTICS</div>
        <div class="rx-card-h2">PRECISION EYE TEST</div>
        <div class="rx-card-meta-row">
          <span>Name: <?= e($order['customer_name']) ?></span>
          <span>Date: <?= e(date('d-m-Y', strtotime($order['order_date']))) ?><?= !empty($order['order_time']) ? ' · ' . e(fmt_time12($order['order_time'])) : '' ?></span>
        </div>
        <table class="rx-card-tbl">
          <thead>
            <tr><th rowspan="2">Rx</th><th colspan="5">Right eye</th><th colspan="5">Left eye</th></tr>
            <tr><th>SPH</th><th>CYL</th><th>AXIS</th><th>ADD</th><th>Vn</th><th>SPH</th><th>CYL</th><th>AXIS</th><th>ADD</th><th>Vn</th></tr>
          </thead>
          <tbody>
            <tr>
              <td>Dist</td>
              <td><?= e($order['r_dist_sph'] ?: '—') ?></td>
              <td><?= e($order['r_dist_cyl'] ?: '—') ?></td>
              <td><?= e($order['r_dist_axis'] ?: '—') ?></td>
              <td></td><td></td>
              <td><?= e($order['l_dist_sph'] ?: '—') ?></td>
              <td><?= e($order['l_dist_cyl'] ?: '—') ?></td>
              <td><?= e($order['l_dist_axis'] ?: '—') ?></td>
              <td></td><td></td>
            </tr>
            <tr>
              <td>Near</td>
              <td><?= e($order['r_near_sph'] ?: '—') ?></td>
              <td><?= e($order['r_near_cyl'] ?: '—') ?></td>
              <td><?= e($order['r_near_axis'] ?: '—') ?></td>
              <td><?= e($order['r_near_add'] ?: '—') ?></td><td></td>
              <td><?= e($order['l_near_sph'] ?: '—') ?></td>
              <td><?= e($order['l_near_cyl'] ?: '—') ?></td>
              <td><?= e($order['l_near_axis'] ?: '—') ?></td>
              <td><?= e($order['l_near_add'] ?: '—') ?></td><td></td>
            </tr>
          </tbody>
        </table>
        <div class="rx-card-foot">Ophthalmologist</div>
      </div>

      <div class="totals">
        <table>
          <tr><td class="k">Total</td><td class="v"><?= money($totalAmount) ?></td></tr>
          <tr><td class="k">Advance paid</td><td class="v"><?= money($advanceAmount) ?></td></tr>
          <tr><td class="k">Pending</td><td class="v"><?= money($pendingAmount) ?></td></tr>
          <tr class="grand"><td>Balance due</td><td class="v"><?= money($pendingAmount) ?></td></tr>
        </table>
      </div>

      <div class="footer">
        <div class="tagline"><?= e(SHOP_TAGLINE) ?></div>
        <div class="people">Founder: <b><?= e(SHOP_FOUNDER) ?></b> &nbsp;·&nbsp; Co-Founder: <b><?= e(SHOP_COFOUNDER) ?></b> &nbsp;·&nbsp; <?= e(SHOP_PHONE) ?></div>
        <div class="addr"><?= e(SHOP_ADDRESS) ?></div>
      </div>

    </div>
  </div>

  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
  <script>
    new QRCode(document.getElementById("qrcode"), {
      text: <?= json_encode($selfUrl) ?>,
      width: 90, height: 90,
      colorDark: "#26262f", colorLight: "#ffffff",
    });
  </script>

<?php endif; ?>
</body>
</html>
