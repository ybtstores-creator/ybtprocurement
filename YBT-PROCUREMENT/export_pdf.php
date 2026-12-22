<?php
require_once 'config.php';
requireAuth();
$invoice_id = (int)($_GET['id'] ?? 0);
$stmt = $pdo->prepare("
    SELECT i.*, c.name as client_name, c.email, c.phone, c.address as client_address
    FROM invoices i
    LEFT JOIN clients c ON i.client_id = c.id
    WHERE i.id = ?
");
$stmt->execute([$invoice_id]);
$invoice = $stmt->fetch(PDO::FETCH_ASSOC);
if (!$invoice) {
    header("Location: index.php");
    exit;
}

$specQtySelect = hasColumn('product_specifications', 'quantity') ? 'ps.quantity AS spec_quantity' : '1 AS spec_quantity';
$sql = "
    SELECT ii.*, ps.description, ps.price, $specQtySelect
    FROM invoice_items ii
    LEFT JOIN product_specifications ps ON ii.id = ps.item_id
    WHERE ii.invoice_id = ?
    ORDER BY ii.id, ps.id
";
$stmt = $pdo->prepare($sql);
$stmt->execute([$invoice_id]);
$items_data = $stmt->fetchAll(PDO::FETCH_ASSOC);

$items = [];
$total_units = 0;
foreach ($items_data as $row) {
    $item_id = $row['id'];
    if (!isset($items[$item_id])) {
        $items[$item_id] = [
            'id' => $row['id'],
            'product_image' => $row['product_image'],
            'product_url' => $row['product_url'] ?? '',
            'quantity' => (int)$row['quantity'],
            'express_fee' => (float)$row['express_fee'],
            'specifications' => []
        ];
    }
    if ($row['description']) {
        $specQty = (int)($row['spec_quantity'] ?: 1);
        $items[$item_id]['specifications'][] = [
            'description' => $row['description'],
            'price' => (float)$row['price'],
            'spec_quantity' => $specQty
        ];
        $total_units += ((int)$row['quantity'] * $specQty);
    }
}

$item_count = count($items);
$settings = getSettings();
$status = in_array($invoice['status'], ['paid', 'sent', 'draft'], true) ? $invoice['status'] : 'draft';
$autoload = __DIR__ . '/vendor/autoload.php';
$useDompdf = file_exists($autoload);

function formatProductUrl($url) {
    $url = trim((string)$url);
    if ($url === '') return '';
    if (!preg_match('#^https?://#i', $url)) {
        $url = 'https://' . ltrim($url, '/');
    }
    return $url;
}

// File name: client name + the date the invoice was made (DD-MM-YYYY)
$pdf_client_name = trim((string)($invoice['client_name'] ?? ''));
if ($pdf_client_name === '') $pdf_client_name = 'Walk-in Client';
$pdf_made_date = date('d-m-Y', strtotime($invoice['created_at']));
$pdf_base_name = preg_replace('/[<>:"\/\\\\|?*\x00-\x1F]+/', '-', $pdf_client_name . ' ' . $pdf_made_date);
$pdf_base_name = trim(preg_replace('/\s+/', ' ', $pdf_base_name));
$pdf_file_name = $pdf_base_name . '.pdf';

$status_colors = [
    'paid'  => ['bg' => '#E7F6EE', 'text' => '#146C43', 'border' => '#A8DEC0'],
    'sent'  => ['bg' => '#FDF4E0', 'text' => '#92630E', 'border' => '#EED08B'],
    'draft' => ['bg' => '#EDF1EF', 'text' => '#4A5A53', 'border' => '#C9D3CE'],
];
$sc = $status_colors[$status];

ob_start();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Invoice <?= htmlspecialchars($invoice['invoice_number']) ?> — YBT Procurement</title>
  <?php if (!$useDompdf): ?>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@700;800&display=swap" rel="stylesheet">
  <?php endif; ?>
  <style>
    @page {
      size: A4 portrait;
      margin: 10mm 9mm 10mm 9mm;
    }

    * {
      box-sizing: border-box;
    }

    body {
      font-family: <?= $useDompdf ? "'DejaVu Sans', Arial, sans-serif" : "'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Arial, sans-serif" ?>;
      margin: 0;
      padding: 0;
      color: #111C18;
      font-size: 11px;
      line-height: 1.42;
      background: <?= $useDompdf ? '#FFFFFF' : '#EBF0ED' ?>;
      -webkit-print-color-adjust: exact;
      print-color-adjust: exact;
    }

    <?php if (!$useDompdf): ?>
    /* Screen-only toolbar for instant browser Print / Save as PDF */
    .pdf-toolbar {
      background: #0B3D2E;
      color: #FFFFFF;
      padding: 10px 24px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 14px;
      flex-wrap: wrap;
      position: sticky;
      top: 0;
      z-index: 100;
      box-shadow: 0 2px 10px rgba(7, 43, 32, 0.25);
    }
    .pdf-toolbar-left {
      display: flex;
      align-items: center;
      gap: 12px;
      font-size: 12.5px;
    }
    .pdf-toolbar-hint {
      color: rgba(255, 255, 255, 0.72);
      font-size: 11.5px;
    }
    .pdf-toolbar-actions {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .tb-btn {
      display: inline-block;
      padding: 7px 14px;
      border-radius: 7px;
      font-size: 12px;
      font-weight: 600;
      text-decoration: none;
      cursor: pointer;
      border: 1px solid transparent;
      font-family: inherit;
    }
    .tb-btn-back {
      background: rgba(255, 255, 255, 0.12);
      color: #FFFFFF;
      border-color: rgba(255, 255, 255, 0.22);
    }
    .tb-btn-back:hover {
      background: rgba(255, 255, 255, 0.2);
    }
    .tb-btn-print {
      background: #C99A2E;
      color: #1A1405;
    }
    .tb-btn-print:hover {
      background: #B28622;
    }
    .page-shell {
      max-width: 820px;
      margin: 22px auto 34px;
      background: #FFFFFF;
      border-radius: 10px;
      box-shadow: 0 12px 34px rgba(11, 61, 46, 0.12);
      overflow: hidden;
    }
    <?php else: ?>
    .page-shell {
      width: 100%;
      background: #FFFFFF;
    }
    <?php endif; ?>

    .accent-bar {
      height: 5px;
      background: #C99A2E;
      width: 100%;
    }

    /* Executive Masthead */
    .masthead {
      background: #0B3D2E;
      color: #FFFFFF;
      padding: 18px 24px 16px;
    }

    .masthead table {
      width: 100%;
      border-collapse: collapse;
    }

    .masthead td {
      border: none;
      padding: 0;
      vertical-align: top;
    }

    .logo-wrap {
      display: inline-block;
      vertical-align: middle;
      background: #FFFFFF;
      border-radius: 6px;
      padding: 4px;
      margin-right: 12px;
    }

    .company-logo {
      height: 50px;
      width: auto;
      display: block;
    }

    .brand-block {
      display: inline-block;
      vertical-align: middle;
    }

    .company-name {
      font-family: <?= $useDompdf ? "'DejaVu Sans', Arial, sans-serif" : "'Plus Jakarta Sans', 'Inter', sans-serif" ?>;
      margin: 0;
      font-size: 20px;
      font-weight: 800;
      letter-spacing: 0.5px;
      color: #FFFFFF;
      line-height: 1.1;
    }

    .company-tagline {
      margin: 3px 0 0 0;
      font-size: 9.5px;
      text-transform: uppercase;
      letter-spacing: 1.2px;
      color: #F4CE6A;
      font-weight: bold;
    }

    .company-address {
      margin: 10px 0 0 0;
      font-size: 10px;
      color: #D6E4DE;
      line-height: 1.45;
    }

    .invoice-card-head {
      background: #104C3A;
      border: 1px solid #C99A2E;
      border-radius: 6px;
      padding: 10px 16px;
      text-align: right;
      display: inline-block;
      min-width: 225px;
    }

    .invoice-eyebrow {
      font-size: 8.5px;
      text-transform: uppercase;
      letter-spacing: 1.4px;
      color: #F4CE6A;
      font-weight: bold;
      margin-bottom: 3px;
    }

    .invoice-number {
      font-family: <?= $useDompdf ? "'DejaVu Sans Mono', monospace" : "'JetBrains Mono', monospace" ?>;
      font-size: 15px;
      font-weight: 700;
      color: #FFFFFF;
      margin-bottom: 6px;
      letter-spacing: 0.3px;
    }

    .status-badge {
      display: inline-block;
      padding: 3px 10px;
      border-radius: 999px;
      font-size: 8.5px;
      font-weight: bold;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      background: <?= $sc['bg'] ?>;
      color: <?= $sc['text'] ?>;
      border: 1px solid <?= $sc['border'] ?>;
    }

    /* Quick Summary Strip */
    .summary-strip {
      width: 100%;
      border-collapse: collapse;
      background: #F4F7F5;
      border-bottom: 1px solid #D9E2DD;
    }

    .summary-strip td {
      width: 25%;
      padding: 9px 18px;
      border-right: 1px solid #D9E2DD;
      vertical-align: middle;
    }

    .summary-strip td:last-child {
      border-right: none;
      background: #FBF5E6;
    }

    .strip-label {
      font-size: 8.5px;
      text-transform: uppercase;
      letter-spacing: 0.8px;
      color: #5C6E66;
      font-weight: bold;
      margin-bottom: 2px;
    }

    .strip-value {
      font-family: <?= $useDompdf ? "'DejaVu Sans Mono', monospace" : "'JetBrains Mono', monospace" ?>;
      font-size: 12.5px;
      font-weight: 700;
      color: #0B3D2E;
    }

    .summary-strip td:last-child .strip-label {
      color: #876311;
    }

    .summary-strip td:last-child .strip-value {
      color: #0B3D2E;
      font-size: 13.5px;
    }

    /* Content Area */
    .doc-body {
      padding: 18px 24px 20px;
    }

    /* Two-column Metadata Grid */
    .meta-table {
      width: 100%;
      border-collapse: separate;
      border-spacing: 0;
      margin-bottom: 16px;
    }

    .meta-table td {
      width: 49%;
      vertical-align: top;
      padding: 11px 14px;
      border: 1px solid #DDE5E0;
      background: #FAFBFB;
      font-size: 10.5px;
      line-height: 1.5;
    }

    .meta-table td.spacer {
      width: 2%;
      border: none;
      background: transparent;
      padding: 0;
    }

    .meta-heading {
      font-size: 8.5px;
      text-transform: uppercase;
      letter-spacing: 1px;
      color: #0B3D2E;
      font-weight: bold;
      border-bottom: 1.5px solid #C99A2E;
      padding-bottom: 4px;
      margin-bottom: 7px;
    }

    .meta-line {
      margin: 0 0 2px 0;
      color: #34443E;
    }

    .meta-client-name {
      font-size: 12.5px;
      font-weight: 700;
      color: #111C18;
      margin: 0 0 3px 0;
    }

    .section-heading {
      font-size: 9.5px;
      text-transform: uppercase;
      letter-spacing: 1px;
      color: #0B3D2E;
      font-weight: bold;
      margin: 0 0 8px 0;
      padding-bottom: 4px;
      border-bottom: 2px solid #0B3D2E;
    }

    .section-heading span {
      color: #C99A2E;
      margin-right: 4px;
    }

    /* Items Table */
    table.items-table {
      width: 100%;
      border-collapse: collapse;
      margin-bottom: 16px;
      table-layout: fixed;
    }

    table.items-table thead {
      display: table-header-group;
    }

    table.items-table th {
      background-color: #0B3D2E;
      color: #FFFFFF;
      font-weight: 700;
      font-size: 9px;
      text-transform: uppercase;
      letter-spacing: 0.55px;
      padding: 8px 9px;
      border: 0.7px solid #0B3D2E;
      text-align: left;
    }

    table.items-table td {
      border: 0.7px solid #DDE5E0;
      padding: 8px 9px;
      text-align: left;
      vertical-align: top;
      font-size: 10.5px;
      color: #1D2B25;
    }

    table.items-table tr.item-group-end td {
      border-bottom: 1.5px solid #B7C6BF;
    }

    table.items-table tr.alt-row td {
      background-color: #FAFBFB;
    }

    .item-num-cell {
      text-align: center !important;
      font-family: <?= $useDompdf ? "'DejaVu Sans Mono', monospace" : "'JetBrains Mono', monospace" ?>;
      font-weight: 700;
      color: #0B3D2E;
      background: #F4F7F5 !important;
      font-size: 10px;
    }

    .img-cell {
      text-align: center !important;
      background: #FFFFFF !important;
      padding: 6px !important;
    }

    .product-image {
      width: 56px;
      height: 56px;
      object-fit: cover;
      display: block;
      margin: 0 auto;
      border-radius: 5px;
      border: 1px solid #DDE5E0;
    }

    .no-img {
      width: 56px;
      height: 56px;
      margin: 0 auto;
      background: #F4F6F5;
      border: 1px dashed #C7D2CC;
      border-radius: 5px;
      text-align: center;
      line-height: 56px;
      font-size: 8.5px;
      color: #6B7C75;
    }

    .pdf-product-link {
      display: inline-block;
      margin-top: 5px;
      padding: 2px 6px;
      font-size: 8px;
      font-weight: 700;
      color: #0B3D2E !important;
      background: #EAF3EF;
      border: 1px solid #B7D4C7;
      border-radius: 4px;
      text-decoration: underline;
      white-space: nowrap;
    }

    .pdf-img-link {
      display: inline-block;
      text-decoration: none;
    }

    .col-num { width: 4.5%; }
    .col-image { width: 13.5%; }
    .col-desc { width: 34%; }
    .col-price { width: 12%; }
    .col-qty { width: 7%; }
    .col-subtotal { width: 14.5%; }
    .col-express { width: 14.5%; }

    .text-right { text-align: right !important; }
    .text-center { text-align: center !important; }
    .nowrap { white-space: nowrap; }
    .mono {
      font-family: <?= $useDompdf ? "'DejaVu Sans Mono', monospace" : "'JetBrains Mono', monospace" ?>;
    }
    .desc {
      word-break: break-word;
      overflow-wrap: anywhere;
    }

    .express-cell {
      background: #FBFBF9 !important;
      font-weight: 600;
      color: #34443E;
    }

    /* Bottom Two-Column Section: Notes/Signature + Totals Ledger */
    .bottom-grid {
      width: 100%;
      border-collapse: collapse;
      margin-top: 6px;
      page-break-inside: avoid;
      break-inside: avoid;
    }

    .bottom-grid > tbody > tr > td {
      vertical-align: top;
      padding: 0;
      border: none;
    }

    .notes-col {
      width: 53%;
      padding-right: 18px !important;
    }

    .totals-col {
      width: 47%;
    }

    .notes-box {
      border: 1px solid #DDE5E0;
      background: #FAFBFB;
      border-left: 3px solid #C99A2E;
      padding: 11px 14px;
      margin-bottom: 14px;
      font-size: 9.5px;
      color: #465750;
      line-height: 1.5;
    }

    .notes-box strong {
      color: #0B3D2E;
      text-transform: uppercase;
      font-size: 8.5px;
      letter-spacing: 0.7px;
      display: block;
      margin-bottom: 4px;
    }

    .sig-table {
      width: 100%;
      border-collapse: collapse;
      margin-top: 22px;
    }

    .sig-table td {
      width: 48%;
      border: none;
      padding: 0;
      vertical-align: bottom;
    }

    .sig-line {
      border-top: 1px solid #8DA097;
      padding-top: 4px;
      font-size: 8.5px;
      text-transform: uppercase;
      letter-spacing: 0.6px;
      color: #5C6E66;
      font-weight: bold;
    }

    /* Totals Ledger Card */
    table.totals-table {
      width: 100%;
      border-collapse: collapse;
      border: 1px solid #CBD5D0;
    }

    table.totals-table th,
    table.totals-table td {
      border-bottom: 0.7px solid #DDE5E0;
      padding: 8px 12px;
      font-size: 10.5px;
    }

    table.totals-table th {
      background-color: #FFFFFF;
      color: #3E4F48;
      text-align: left;
      font-weight: 500;
    }

    table.totals-table td {
      background-color: #FFFFFF;
      color: #111C18;
      font-weight: 600;
      text-align: right;
    }

    table.totals-table tr.row-yuan th,
    table.totals-table tr.row-yuan td {
      background-color: #FBF5E6;
      color: #876311;
      font-weight: 700;
      font-size: 11px;
      border-top: 1px solid #E5CE91;
      border-bottom: 1px solid #E5CE91;
    }

    table.totals-table tr.row-naira th,
    table.totals-table tr.row-naira td {
      background-color: #0B3D2E;
      color: #FFFFFF;
      font-weight: 800;
      font-size: 13px;
      padding: 11px 12px;
      border-bottom: none;
    }

    table.totals-table tr.row-naira th {
      font-size: 10.5px;
      text-transform: uppercase;
      letter-spacing: 0.7px;
      color: #F4CE6A;
    }

    .rate-footnote {
      font-size: 8.8px;
      color: #667770;
      text-align: right;
      margin-top: 6px;
    }

    /* Footer */
    .doc-footer {
      background: #F4F7F5;
      border-top: 1px solid #D9E2DD;
      padding: 10px 24px;
      margin-top: 14px;
    }

    .doc-footer table {
      width: 100%;
      border-collapse: collapse;
    }

    .doc-footer td {
      border: none;
      padding: 0;
      font-size: 9px;
      color: #5C6E66;
      vertical-align: middle;
    }

    .doc-footer strong {
      color: #0B3D2E;
    }

    tr {
      page-break-inside: avoid;
      break-inside: avoid;
    }

    @media print {
      body {
        background: #FFFFFF !important;
      }
      .pdf-toolbar {
        display: none !important;
      }
      .page-shell {
        max-width: none !important;
        margin: 0 !important;
        border-radius: 0 !important;
        box-shadow: none !important;
        overflow: visible !important;
      }
    }
  </style>
</head>
<body data-pdf-filename="<?= htmlspecialchars($pdf_file_name, ENT_QUOTES) ?>">
  <?php if (!$useDompdf): ?>
  <div class="pdf-toolbar">
    <div class="pdf-toolbar-left">
      <strong>PDF Export Preview &middot; #<?= htmlspecialchars($invoice['invoice_number']) ?></strong>
      <span class="pdf-toolbar-hint"><?= (stripos($_SERVER['HTTP_USER_AGENT'] ?? '', 'Electron') !== false) ? 'Click <em>Download PDF</em> to save the invoice. Product links stay clickable.' : 'Tip: Select <em>Save as PDF</em> (not <em>Microsoft Print to PDF</em>), <em>Portrait</em>, and enable <em>Background graphics</em> so product links stay clickable.' ?></span>
    </div>
    <div class="pdf-toolbar-actions">
      <a href="view_invoice.php?id=<?= (int)$invoice['id'] ?>" class="tb-btn tb-btn-back">&larr; Back to invoice</a>
      <button type="button" id="downloadPdfBtn" onclick="exportPdfDocument()" class="tb-btn tb-btn-print">Download PDF</button>
    </div>
  </div>
  <script>
    async function exportPdfDocument() {
      const btn = document.getElementById('downloadPdfBtn');
      const fileName = <?= json_encode($pdf_file_name, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
      if (window.ybtDesktop && typeof window.ybtDesktop.savePDF === 'function') {
        const origText = btn ? btn.textContent : '';
        if (btn) { btn.disabled = true; btn.textContent = 'Saving PDF...'; }
        try {
          await window.ybtDesktop.savePDF(fileName);
        } finally {
          if (btn) { btn.disabled = false; btn.textContent = origText; }
        }
      } else {
        window.print();
      }
    }
    <?php if (!empty($_GET['autosave'])): ?>
    window.addEventListener('load', function () {
      if (window.ybtDesktop && typeof window.ybtDesktop.savePDF === 'function') {
        setTimeout(exportPdfDocument, 300);
      }
    });
    <?php endif; ?>
  </script>
  <?php endif; ?>

  <div class="page-shell">
    <div class="accent-bar"></div>

    <!-- Masthead -->
    <div class="masthead">
      <table>
        <tr>
          <td>
            <div>
              <?php if (!empty($settings['company_logo'])): ?>
                <div class="logo-wrap">
                  <img src="<?= htmlspecialchars($settings['company_logo']) ?>" alt="Logo" class="company-logo">
                </div>
              <?php endif; ?>
              <div class="brand-block">
                <h1 class="company-name">YBT PROCUREMENT</h1>
                <p class="company-tagline">China &rarr; Nigeria Sourcing &amp; Logistics</p>
              </div>
            </div>
            <p class="company-address"><?= nl2br(htmlspecialchars($settings['company_address'])) ?></p>
          </td>
          <td style="text-align:right; width:250px;">
            <div class="invoice-card-head">
              <div class="invoice-eyebrow">Commercial Invoice</div>
              <div class="invoice-number">#<?= htmlspecialchars($invoice['invoice_number']) ?></div>
              <span class="status-badge"><?= ucfirst($status) ?></span>
            </div>
          </td>
        </tr>
      </table>
    </div>

    <!-- Quick Summary Strip -->
    <table class="summary-strip">
      <tr>
        <td>
          <div class="strip-label">Products</div>
          <div class="strip-value"><?= $item_count ?> item<?= $item_count === 1 ? '' : 's' ?></div>
        </td>
        <td>
          <div class="strip-label">Total Units</div>
          <div class="strip-value"><?= number_format($total_units) ?> pcs</div>
        </td>
        <td>
          <div class="strip-label">FX Rate Locked</div>
          <div class="strip-value">¥1 = ₦<?= number_format((float)$invoice['exchange_rate'], 2) ?></div>
        </td>
        <td>
          <div class="strip-label">Total Payable (NGN)</div>
          <div class="strip-value">₦<?= number_format((float)$invoice['total_naira'], 2) ?></div>
        </td>
      </tr>
    </table>

    <div class="doc-body">
      <!-- Metadata Cards -->
      <table class="meta-table">
        <tr>
          <td>
            <div class="meta-heading">Bill To</div>
            <?php if ($invoice['client_name']): ?>
              <p class="meta-client-name"><?= htmlspecialchars($invoice['client_name']) ?></p>
              <?php if ($invoice['email']): ?><p class="meta-line"><?= htmlspecialchars($invoice['email']) ?></p><?php endif; ?>
              <?php if ($invoice['phone']): ?><p class="meta-line mono"><?= htmlspecialchars($invoice['phone']) ?></p><?php endif; ?>
              <?php if ($invoice['client_address']): ?><p class="meta-line" style="color:#5C6E66;"><?= nl2br(htmlspecialchars($invoice['client_address'])) ?></p><?php endif; ?>
            <?php else: ?>
              <p class="meta-line" style="color:#667770;">Walk-in / unassigned client</p>
            <?php endif; ?>
          </td>
          <td class="spacer"></td>
          <td>
            <div class="meta-heading">Invoice Summary</div>
            <p class="meta-line"><strong>Issue Date:</strong> <?= date('F d, Y', strtotime($invoice['created_at'])) ?></p>
            <p class="meta-line"><strong>Invoice Reference:</strong> <span class="mono">#<?= htmlspecialchars($invoice['invoice_number']) ?></span></p>
            <p class="meta-line"><strong>Procurement Fee:</strong> <span class="mono"><?= number_format((float)$settings['procurement_rate'], 2) ?>%</span> of goods total</p>
            <p class="meta-line"><strong>Exchange Rate:</strong> <span class="mono">₦<?= number_format((float)$invoice['exchange_rate'], 2) ?></span> per ¥1.00</p>
          </td>
        </tr>
      </table>

      <!-- Line Items Table -->
      <div class="section-heading"><span>&#9632;</span>Products &amp; Specifications</div>
      <table class="items-table">
        <thead>
          <tr>
            <th class="col-num text-center">#</th>
            <th class="col-image text-center">Image</th>
            <th class="col-desc">Specification / Description</th>
            <th class="col-price text-right nowrap">Unit Price (¥)</th>
            <th class="col-qty text-right nowrap">Qty</th>
            <th class="col-subtotal text-right nowrap">Subtotal (¥)</th>
            <th class="col-express text-right nowrap">Express Fee (¥)</th>
          </tr>
        </thead>
        <tbody>
          <?php if (empty($items)): ?>
            <tr>
              <td colspan="7" class="text-center" style="padding:18px; color:#667770;">No product items recorded on this invoice.</td>
            </tr>
          <?php else: ?>
            <?php $itemCounter = 0; foreach ($items as $item): $itemCounter++; ?>
              <?php
                $specCount = count($item['specifications']);
                $rowspan = max(1, $specCount);
                $safeProductUrl = formatProductUrl($item['product_url'] ?? '');
                $itemGoods = 0.0;
                foreach ($item['specifications'] as $s) {
                    $itemGoods += $s['price'] * ($item['quantity'] * $s['spec_quantity']);
                }
                $itemProcFee = $itemGoods * ((float)$settings['procurement_rate'] / 100);
                $itemTotalYuan = $itemGoods + $itemProcFee + $item['express_fee'];
                $itemTotalNaira = $itemTotalYuan * (float)$invoice['exchange_rate'];
              ?>
              <?php if ($specCount === 0): ?>
                <tr>
                  <td class="item-num-cell"><?= $itemCounter ?></td>
                  <td class="img-cell">
                    <?php if ($safeProductUrl !== ''): ?>
                      <a href="<?= htmlspecialchars($safeProductUrl) ?>" target="_blank" rel="noopener noreferrer" class="pdf-img-link" title="Open product page">
                        <?php if ($item['product_image']): ?>
                          <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-image" alt="Product">
                        <?php else: ?>
                          <div class="no-img">No Image</div>
                        <?php endif; ?>
                      </a>
                      <div>
                        <a href="<?= htmlspecialchars($safeProductUrl) ?>" target="_blank" rel="noopener noreferrer" class="pdf-product-link">Open Link &#8599;</a>
                      </div>
                    <?php else: ?>
                      <?php if ($item['product_image']): ?>
                        <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-image" alt="Product">
                      <?php else: ?>
                        <div class="no-img">No Image</div>
                      <?php endif; ?>
                    <?php endif; ?>
                  </td>
                  <td class="desc" colspan="4" style="color:#667770;">No specifications listed</td>
                  <td class="text-right nowrap mono express-cell">¥<?= number_format($item['express_fee'], 2) ?></td>
                </tr>
              <?php else: ?>
                <?php foreach ($item['specifications'] as $idx => $spec):
                  $combinedQty = $item['quantity'] * $spec['spec_quantity'];
                  $lineSubtotal = $spec['price'] * $combinedQty;
                  $rowClasses = [];
                  if ($idx % 2 === 1) $rowClasses[] = 'alt-row';
                ?>
                  <tr class="<?= implode(' ', $rowClasses) ?>">
                    <?php if ($idx === 0): ?>
                      <td rowspan="<?= $rowspan ?>" class="item-num-cell"><?= $itemCounter ?></td>
                      <td rowspan="<?= $rowspan ?>" class="img-cell">
                        <?php if ($safeProductUrl !== ''): ?>
                          <a href="<?= htmlspecialchars($safeProductUrl) ?>" target="_blank" rel="noopener noreferrer" class="pdf-img-link" title="Open product page">
                            <?php if ($item['product_image']): ?>
                              <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-image" alt="Product">
                            <?php else: ?>
                              <div class="no-img">No Image</div>
                            <?php endif; ?>
                          </a>
                          <div>
                            <a href="<?= htmlspecialchars($safeProductUrl) ?>" target="_blank" rel="noopener noreferrer" class="pdf-product-link">Open Link &#8599;</a>
                          </div>
                        <?php else: ?>
                          <?php if ($item['product_image']): ?>
                            <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-image" alt="Product">
                          <?php else: ?>
                            <div class="no-img">No Image</div>
                          <?php endif; ?>
                        <?php endif; ?>
                      </td>
                    <?php endif; ?>
                    <td class="desc"><?= htmlspecialchars($spec['description']) ?></td>
                    <td class="text-right nowrap mono">¥<?= number_format($spec['price'], 2) ?></td>
                    <td class="text-right nowrap mono"><?= number_format($combinedQty) ?></td>
                    <td class="text-right nowrap mono"><strong>¥<?= number_format($lineSubtotal, 2) ?></strong></td>
                    <?php if ($idx === 0): ?>
                      <td rowspan="<?= $rowspan ?>" class="text-right nowrap mono express-cell">¥<?= number_format($item['express_fee'], 2) ?></td>
                    <?php endif; ?>
                  </tr>
                <?php endforeach; ?>
              <?php endif; ?>
              <tr class="item-group-end" style="background-color:#EEF3F0;">
                <td colspan="5" class="text-right" style="background-color:#EEF3F0; padding:6px 9px; font-size:9.2px; color:#34443E;">
                  <strong style="color:#0B3D2E;">Product #<?= $itemCounter ?> Total</strong>
                  <span class="mono" style="color:#5C6E66; margin-left:6px;">
                    (Goods ¥<?= number_format($itemGoods, 2) ?> + Fee ¥<?= number_format($itemProcFee, 2) ?> + Express ¥<?= number_format($item['express_fee'], 2) ?>)
                  </span>
                </td>
                <td class="text-right nowrap mono" style="background-color:#EEF3F0; padding:6px 9px; font-size:10px; font-weight:bold; color:#0B3D2E;">
                  ¥<?= number_format($itemTotalYuan, 2) ?>
                </td>
                <td class="text-right nowrap mono" style="background-color:#FBF5E6; padding:6px 9px; font-size:9.5px; font-weight:bold; color:#876311;">
                  ₦<?= number_format($itemTotalNaira, 2) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>

      <!-- Notes/Signature + Dual-Currency Totals Ledger -->
      <table class="bottom-grid">
        <tr>
          <td class="notes-col">
            <div class="notes-box">
              <strong>Notes &amp; Terms</strong>
              All item costs, procurement service fees, and domestic China express charges are calculated in Chinese Yuan (¥) and converted to Nigerian Naira (₦) at the locked rate above. Please verify product specifications, quantities, and totals before making payment.
            </div>
            <table class="sig-table">
              <tr>
                <td><div class="sig-line">Prepared By &middot; YBT Procurement</div></td>
                <td style="width:8%;"></td>
                <td><div class="sig-line">Client Acknowledgement</div></td>
              </tr>
            </table>
          </td>
          <td class="totals-col">
            <table class="totals-table">
              <tr>
                <th>Goods Subtotal</th>
                <td class="mono nowrap">¥<?= number_format((float)$invoice['total_goods'], 2) ?></td>
              </tr>
              <tr>
                <th>Procurement Fee (<?= number_format((float)$settings['procurement_rate'], 2) ?>%)</th>
                <td class="mono nowrap">¥<?= number_format((float)$invoice['total_procurement_fee'], 2) ?></td>
              </tr>
              <tr>
                <th>Express Shipping Fee</th>
                <td class="mono nowrap">¥<?= number_format((float)$invoice['total_express_fee'], 2) ?></td>
              </tr>
              <tr class="row-yuan">
                <th>Total (Chinese Yuan)</th>
                <td class="mono nowrap">¥<?= number_format((float)$invoice['total_yuan'], 2) ?></td>
              </tr>
              <tr class="row-naira">
                <th>Total Due (Naira)</th>
                <td class="mono nowrap">₦<?= number_format((float)$invoice['total_naira'], 2) ?></td>
              </tr>
            </table>
            <div class="rate-footnote">
              Conversion: ¥<?= number_format((float)$invoice['total_yuan'], 2) ?> &times; ₦<?= number_format((float)$invoice['exchange_rate'], 2) ?> = ₦<?= number_format((float)$invoice['total_naira'], 2) ?>
            </div>
          </td>
        </tr>
      </table>
    </div>

    <!-- Footer -->
    <div class="doc-footer">
      <table>
        <tr>
          <td><strong>Thank you for your business!</strong> &middot; YBT Procurement Trade &amp; Invoicing Desk</td>
          <td style="text-align:right;" class="mono">Ref #<?= htmlspecialchars($invoice['invoice_number']) ?> &middot; Generated <?= date('M d, Y H:i') ?></td>
        </tr>
      </table>
    </div>
  </div>
</body>
</html>
<?php
$html = ob_get_clean();
if ($useDompdf) {
  require $autoload;
  $options = new Dompdf\Options();
  $options->set('isRemoteEnabled', true);
  $options->setChroot(__DIR__);
  $dompdf = new Dompdf\Dompdf($options);
  $dompdf->loadHtml($html, 'UTF-8');
  $dompdf->setPaper('A4', 'portrait');
  $dompdf->render();
  $dompdf->stream($pdf_file_name, ['Attachment' => true]);
  exit;
}
echo $html;
