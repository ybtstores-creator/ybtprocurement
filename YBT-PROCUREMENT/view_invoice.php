<?php
require_once 'config.php';
requireAuth();
$invoice_id = (int)($_GET['id'] ?? 0);
$settings = getSettings();
$current_rate = (float)$settings['exchange_rate'];
$current_proc_rate = (float)$settings['procurement_rate'];

// Handle quick status update or explicit rate refresh — always apply current FX rate on update
$feedback_msg = '';
if (isset($_GET['updated'])) {
    $feedback_msg = 'Invoice updated using the active exchange rate (₦' . number_format($current_rate, 2) . ' per ¥1.00).';
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (isset($_POST['update_status'])) {
        $new_status = $_POST['status'] ?? 'draft';
        if (in_array($new_status, ['draft', 'sent', 'paid'], true)) {
            $stmt = $pdo->prepare("
                UPDATE invoices
                SET status = ?,
                    exchange_rate = ?,
                    total_procurement_fee = total_goods * (? / 100.0),
                    total_yuan = total_goods + (total_goods * (? / 100.0)) + total_express_fee,
                    total_naira = (total_goods + (total_goods * (? / 100.0)) + total_express_fee) * ?
                WHERE id = ?
            ");
            $stmt->execute([$new_status, $current_rate, $current_proc_rate, $current_proc_rate, $current_proc_rate, $current_rate, $invoice_id]);
            $feedback_msg = 'Invoice status updated to <strong>' . ucfirst($new_status) . '</strong> at the current rate (₦' . number_format($current_rate, 2) . ' per ¥1.00).';
        }
    } elseif (isset($_POST['apply_new_rate'])) {
        $stmt = $pdo->prepare("
            UPDATE invoices
            SET exchange_rate = ?,
                total_procurement_fee = total_goods * (? / 100.0),
                total_yuan = total_goods + (total_goods * (? / 100.0)) + total_express_fee,
                total_naira = (total_goods + (total_goods * (? / 100.0)) + total_express_fee) * ?
            WHERE id = ?
        ");
        $stmt->execute([$current_rate, $current_proc_rate, $current_proc_rate, $current_proc_rate, $current_rate, $invoice_id]);
        $feedback_msg = 'Invoice recalculated using the current exchange rate (₦' . number_format($current_rate, 2) . ' per ¥1.00).';
    }
}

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
        $items[$item_id]['specifications'][] = [
            'description' => $row['description'],
            'price' => (float)$row['price'],
            'spec_quantity' => (int)($row['spec_quantity'] ?: 1)
        ];
    }
}

$status = in_array($invoice['status'], ['paid', 'sent', 'draft']) ? $invoice['status'] : 'draft';
$saved_rate = (float)$invoice['exchange_rate'];
$rate_outdated = abs($current_rate - $saved_rate) > 0.001;

$page_title = 'Invoice ' . $invoice['invoice_number'];
$page_subtitle = 'Issued ' . date('F d, Y', strtotime($invoice['created_at']));
$header_action_html = '<a href="index.php" class="btn btn-soft btn-sm"><i class="fas fa-arrow-left"></i><span>Dashboard</span></a>'
    . '<a href="edit_invoice.php?id=' . (int)$invoice['id'] . '" class="btn btn-soft btn-sm"><i class="fas fa-pen"></i><span>Edit invoice</span></a>'
    . '<a href="export_pdf.php?id=' . (int)$invoice['id'] . '" class="btn btn-outline-danger btn-sm"><i class="fas fa-file-pdf"></i><span>Export PDF</span></a>'
    . (stripos($_SERVER['HTTP_USER_AGENT'] ?? '', 'Electron') !== false
        ? '<a href="export_pdf.php?id=' . (int)$invoice['id'] . '&autosave=1" class="btn btn-primary btn-sm"><i class="fas fa-print"></i><span>Print</span></a>'
        : '<button type="button" onclick="window.print()" class="btn btn-primary btn-sm"><i class="fas fa-print"></i><span>Print</span></button>');
require_once 'includes/header.php';
?>

<?php if ($feedback_msg !== ''): ?>
    <div class="alert alert-success no-print mb-3" style="max-width:980px; margin:0 auto;">
        <i class="fas fa-circle-check"></i>
        <span><?= $feedback_msg ?></span>
    </div>
<?php endif; ?>

<?php if ($rate_outdated): ?>
    <div class="alert no-print mb-3 d-flex justify-content-between align-items-center flex-wrap gap-2" style="max-width:980px; margin:0 auto; background:var(--brass-tint); border-color:rgba(201,154,46,0.4); color:var(--brass-ink);">
        <div class="d-flex align-items-center gap-2">
            <i class="fas fa-arrow-right-arrow-left"></i>
            <span>
                Saved at <strong class="font-mono">₦<?= number_format($saved_rate, 2) ?></strong>; current active rate is
                <strong class="font-mono">₦<?= number_format($current_rate, 2) ?></strong>.
                Updating this invoice will apply the new rate.
            </span>
        </div>
        <form method="POST" class="m-0">
            <input type="hidden" name="apply_new_rate" value="1">
            <button type="submit" class="btn btn-brass btn-sm">
                <i class="fas fa-rotate"></i> Apply new rate
            </button>
        </form>
    </div>
<?php endif; ?>

<!-- Status Quick Bar (Hidden in Print) -->
<div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-3 no-print" style="max-width:980px; margin:0 auto;">
    <div class="d-flex align-items-center gap-2">
        <span style="font-size:0.82rem; color:var(--ink-muted); font-weight:600;">Status:</span>
        <span class="status-pill status-<?= htmlspecialchars($status) ?>"><?= ucfirst($status) ?></span>
    </div>
    <form method="POST" class="d-flex align-items-center gap-2">
        <input type="hidden" name="update_status" value="1">
        <select name="status" class="form-select form-select-sm" style="width:auto;" aria-label="Change invoice status">
            <option value="draft" <?= $status === 'draft' ? 'selected' : '' ?>>Draft</option>
            <option value="sent" <?= $status === 'sent' ? 'selected' : '' ?>>Sent</option>
            <option value="paid" <?= $status === 'paid' ? 'selected' : '' ?>>Paid</option>
        </select>
        <button type="submit" class="btn btn-soft btn-sm">Update status</button>
    </form>
</div>

<!-- Executive Invoice Paper -->
<article class="invoice-paper">
    <div class="invoice-paper-accent"></div>

    <div class="invoice-masthead">
        <div>
            <div class="invoice-brand">
                <?php if (!empty($settings['company_logo'])): ?>
                    <img src="<?= htmlspecialchars($settings['company_logo']) ?>" alt="Company logo" class="invoice-logo">
                <?php endif; ?>
                <h2>YBT PROCUREMENT</h2>
            </div>
            <p class="invoice-address"><?= nl2br(htmlspecialchars($settings['company_address'])) ?></p>
        </div>
        <div class="invoice-badge-block">
            <div class="invoice-badge-label">Commercial Invoice</div>
            <div class="invoice-badge-number">#<?= htmlspecialchars($invoice['invoice_number']) ?></div>
            <div class="mt-2">
                <span class="status-pill status-<?= htmlspecialchars($status) ?>"><?= ucfirst($status) ?></span>
            </div>
        </div>
    </div>

    <div class="invoice-body">
        <div class="invoice-meta-grid">
            <div class="invoice-meta-box">
                <h6>Invoice details</h6>
                <div class="d-flex justify-content-between mb-2" style="font-size:0.88rem;">
                    <span style="color:var(--ink-muted);">Issue date</span>
                    <span class="fw-semibold"><?= date('F d, Y', strtotime($invoice['created_at'])) ?></span>
                </div>
                <div class="d-flex justify-content-between mb-2" style="font-size:0.88rem;">
                    <span style="color:var(--ink-muted);">Exchange rate</span>
                    <span class="font-mono fw-semibold">¥1 = ₦<?= number_format((float)$invoice['exchange_rate'], 2) ?></span>
                </div>
                <div class="d-flex justify-content-between" style="font-size:0.88rem;">
                    <span style="color:var(--ink-muted);">Procurement fee</span>
                    <span class="font-mono fw-semibold"><?= number_format((float)$settings['procurement_rate'], 2) ?>%</span>
                </div>
            </div>

            <div class="invoice-meta-box">
                <h6>Bill to</h6>
                <?php if ($invoice['client_name']): ?>
                    <div class="fw-bold mb-1" style="font-size:0.98rem; color:var(--ink);">
                        <?= htmlspecialchars($invoice['client_name']) ?>
                    </div>
                    <?php if ($invoice['email']): ?>
                        <div style="font-size:0.85rem; color:var(--ink-secondary);"><?= htmlspecialchars($invoice['email']) ?></div>
                    <?php endif; ?>
                    <?php if ($invoice['phone']): ?>
                        <div style="font-size:0.85rem; color:var(--ink-secondary);"><?= htmlspecialchars($invoice['phone']) ?></div>
                    <?php endif; ?>
                    <?php if ($invoice['client_address']): ?>
                        <div style="font-size:0.84rem; color:var(--ink-muted); margin-top:4px;"><?= nl2br(htmlspecialchars($invoice['client_address'])) ?></div>
                    <?php endif; ?>
                <?php else: ?>
                    <div style="font-size:0.88rem; color:var(--ink-muted);">Walk-in / unassigned client</div>
                <?php endif; ?>
            </div>
        </div>

        <h6 class="text-uppercase fw-bold mb-3" style="font-size:0.74rem; letter-spacing:0.08em; color:var(--jade-deep);">
            Products &amp; specifications
        </h6>

        <div class="table-responsive mb-4" style="border:1px solid var(--border); border-radius:var(--radius-sm); overflow:hidden;">
            <table class="table-modern">
                <thead>
                    <tr>
                        <th style="width:98px;">Image</th>
                        <th>Description</th>
                        <th class="text-end">Unit Price (¥)</th>
                        <th class="text-end">Qty</th>
                        <th class="text-end">Subtotal (¥)</th>
                        <th class="text-end">Express Fee (¥)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($items)): ?>
                        <tr>
                            <td colspan="6" class="text-center py-4" style="color:var(--ink-muted);">No product items recorded on this invoice.</td>
                        </tr>
                    <?php else: ?>
                        <?php $itemCounter = 0; foreach ($items as $item): $itemCounter++; ?>
                            <?php
                                $specCount = count($item['specifications']);
                                $rowspan = max(1, $specCount);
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
                                    <td>
                                        <?php $safeUrl = !empty($item['product_url']) ? (preg_match('#^https?://#i', $item['product_url']) ? $item['product_url'] : 'https://' . ltrim($item['product_url'], '/')) : ''; ?>
                                        <?php if ($safeUrl !== ''): ?>
                                            <a href="<?= htmlspecialchars($safeUrl) ?>" target="_blank" rel="noopener noreferrer" title="Open product page">
                                                <?php if ($item['product_image']): ?>
                                                    <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-thumb" alt="Product">
                                                <?php else: ?>
                                                    <div class="product-thumb-empty"><i class="fas fa-image"></i></div>
                                                <?php endif; ?>
                                            </a>
                                            <a href="<?= htmlspecialchars($safeUrl) ?>" target="_blank" rel="noopener noreferrer" class="d-inline-flex align-items-center gap-1 mt-2" style="font-size:0.72rem; font-weight:600; color:var(--jade-brand);">
                                                <i class="fas fa-arrow-up-right-from-square"></i> Open link
                                            </a>
                                        <?php else: ?>
                                            <?php if ($item['product_image']): ?>
                                                <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-thumb" alt="Product">
                                            <?php else: ?>
                                                <div class="product-thumb-empty"><i class="fas fa-image"></i></div>
                                            <?php endif; ?>
                                        <?php endif; ?>
                                    </td>
                                    <td colspan="4" style="color:var(--ink-muted);">No specifications listed</td>
                                    <td class="text-end font-mono">¥<?= number_format($item['express_fee'], 2) ?></td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($item['specifications'] as $idx => $spec):
                                    $combinedQty = $item['quantity'] * $spec['spec_quantity'];
                                    $lineSubtotal = $spec['price'] * $combinedQty;
                                ?>
                                    <tr>
                                        <?php if ($idx === 0): ?>
                                            <td rowspan="<?= $rowspan ?>" style="vertical-align:top; background:#FCFCFC;">
                                                <?php $safeUrl = !empty($item['product_url']) ? (preg_match('#^https?://#i', $item['product_url']) ? $item['product_url'] : 'https://' . ltrim($item['product_url'], '/')) : ''; ?>
                                                <?php if ($safeUrl !== ''): ?>
                                                    <a href="<?= htmlspecialchars($safeUrl) ?>" target="_blank" rel="noopener noreferrer" title="Open product page">
                                                        <?php if ($item['product_image']): ?>
                                                            <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-thumb" alt="Product">
                                                        <?php else: ?>
                                                            <div class="product-thumb-empty"><i class="fas fa-image"></i></div>
                                                        <?php endif; ?>
                                                    </a>
                                                    <a href="<?= htmlspecialchars($safeUrl) ?>" target="_blank" rel="noopener noreferrer" class="d-inline-flex align-items-center gap-1 mt-2" style="font-size:0.72rem; font-weight:600; color:var(--jade-brand);">
                                                        <i class="fas fa-arrow-up-right-from-square"></i> Open link
                                                    </a>
                                                <?php else: ?>
                                                    <?php if ($item['product_image']): ?>
                                                        <img src="<?= htmlspecialchars($item['product_image']) ?>" class="product-thumb" alt="Product">
                                                    <?php else: ?>
                                                        <div class="product-thumb-empty"><i class="fas fa-image"></i></div>
                                                    <?php endif; ?>
                                                <?php endif; ?>
                                            </td>
                                        <?php endif; ?>
                                        <td><?= htmlspecialchars($spec['description']) ?></td>
                                        <td class="text-end font-mono">¥<?= number_format($spec['price'], 2) ?></td>
                                        <td class="text-end font-mono"><?= $combinedQty ?></td>
                                        <td class="text-end font-mono fw-semibold">¥<?= number_format($lineSubtotal, 2) ?></td>
                                        <?php if ($idx === 0): ?>
                                            <td rowspan="<?= $rowspan ?>" class="text-end font-mono" style="vertical-align:top; background:#FCFCFC;">
                                                ¥<?= number_format($item['express_fee'], 2) ?>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                            <tr style="background:#F2F6F4; border-bottom:2px solid var(--border-strong);">
                                <td colspan="4" class="text-end" style="padding:9px 18px; font-size:0.78rem; color:var(--ink-secondary);">
                                    <strong style="color:var(--jade-deep);">Product #<?= $itemCounter ?> Total</strong>
                                    <span class="ms-2 font-mono" style="color:var(--ink-muted);">
                                        (Goods ¥<?= number_format($itemGoods, 2) ?> + Fee ¥<?= number_format($itemProcFee, 2) ?> + Express ¥<?= number_format($item['express_fee'], 2) ?>)
                                    </span>
                                </td>
                                <td class="text-end font-mono fw-bold" style="padding:9px 18px; color:var(--jade-deep); white-space:nowrap;">
                                    ¥<?= number_format($itemTotalYuan, 2) ?>
                                </td>
                                <td class="text-end font-mono fw-semibold" style="padding:9px 18px; color:var(--brass-ink); font-size:0.8rem; white-space:nowrap;">
                                    ₦<?= number_format($itemTotalNaira, 2) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <div class="invoice-totals-box">
            <table>
                <tr>
                    <td style="color:var(--ink-secondary);">Goods Total</td>
                    <td class="text-end font-mono fw-semibold">¥<?= number_format((float)$invoice['total_goods'], 2) ?></td>
                </tr>
                <tr>
                    <td style="color:var(--ink-secondary);">Procurement Fee (<?= number_format((float)$settings['procurement_rate'], 2) ?>%)</td>
                    <td class="text-end font-mono fw-semibold">¥<?= number_format((float)$invoice['total_procurement_fee'], 2) ?></td>
                </tr>
                <tr>
                    <td style="color:var(--ink-secondary);">Express Shipping Fee</td>
                    <td class="text-end font-mono fw-semibold">¥<?= number_format((float)$invoice['total_express_fee'], 2) ?></td>
                </tr>
                <tr class="invoice-totals-yuan">
                    <td>Total (Yuan)</td>
                    <td class="text-end font-mono">¥<?= number_format((float)$invoice['total_yuan'], 2) ?></td>
                </tr>
                <tr class="invoice-totals-naira">
                    <td>Total (Naira)</td>
                    <td class="text-end font-mono">₦<?= number_format((float)$invoice['total_naira'], 2) ?></td>
                </tr>
            </table>
        </div>

        <div class="text-center mt-4 pt-3" style="border-top:1px solid var(--border); color:var(--ink-muted); font-size:0.8rem;">
            <div class="fw-semibold" style="color:var(--ink-secondary);">Thank you for your business!</div>
            <div>This invoice was generated at an exchange rate of ₦<?= number_format((float)$invoice['exchange_rate'], 2) ?> per ¥1.00.</div>
        </div>
    </div>
</article>

<?php require_once 'includes/footer.php'; ?>
