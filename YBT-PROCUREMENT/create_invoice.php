<?php
require_once 'config.php';
requireAuth();

if ($_POST) {
    try {
        $pdo->beginTransaction();
        $invoice_number = generateInvoiceNumber();
        $settings = getSettings();
        $client_id = null;
        $client_name = trim($_POST['client_name'] ?? '');
        if ($client_name !== '') {
            $find_client = $pdo->prepare("SELECT id FROM clients WHERE LOWER(name) = LOWER(?) LIMIT 1");
            $find_client->execute([$client_name]);
            $existing_id = $find_client->fetchColumn();
            if ($existing_id) {
                $client_id = (int)$existing_id;
            } else {
                $create_client = $pdo->prepare("INSERT INTO clients (name) VALUES (?)");
                $create_client->execute([$client_name]);
                $client_id = (int)$pdo->lastInsertId();
            }
        }
        $stmt = $pdo->prepare("INSERT INTO invoices (invoice_number, client_id, exchange_rate) VALUES (?, ?, ?)");
        $stmt->execute([$invoice_number, $client_id, $settings['exchange_rate']]);
        $invoice_id = $pdo->lastInsertId();
        $total_goods = 0;
        $total_express = 0;
        foreach ($_POST['items'] as $index => $item) {
            $image_path = null;
            if (isset($_FILES['items']['name'][$index]['image']) && $_FILES['items']['error'][$index]['image'] == 0) {
                $file_extension = pathinfo($_FILES['items']['name'][$index]['image'], PATHINFO_EXTENSION);
                $filename = uniqid() . '.' . $file_extension;
                $image_path = 'uploads/' . $filename;
                move_uploaded_file($_FILES['items']['tmp_name'][$index]['image'], getUploadDir() . $filename);
            }
            $item_qty = 1;
            $item_url = trim($item['product_url'] ?? '');
            $item_express = isset($item['express_fee']) ? (float)$item['express_fee'] : 0;
            $stmt = $pdo->prepare("INSERT INTO invoice_items (invoice_id, product_image, product_url, quantity, express_fee) VALUES (?, ?, ?, ?, ?)");
            $stmt->execute([$invoice_id, $image_path, $item_url !== '' ? $item_url : null, $item_qty, $item_express]);
            $item_id = $pdo->lastInsertId();
            $total_express += $item_express;
            if (isset($item['specs']) && is_array($item['specs'])) {
                foreach ($item['specs'] as $spec) {
                    $desc = trim($spec['description'] ?? '');
                    $price = isset($spec['price']) ? (float)$spec['price'] : 0;
                    $spec_qty = isset($spec['spec_quantity']) ? (int)$spec['spec_quantity'] : 1;
                    if ($desc !== '' && $price > 0) {
                        $stmt = $pdo->prepare("INSERT INTO product_specifications (item_id, description, price, quantity) VALUES (?, ?, ?, ?)");
                        $stmt->execute([$item_id, $desc, $price, $spec_qty]);
                        $total_goods += $price * $item_qty * $spec_qty;
                    }
                }
            }
        }
        $procurement_fee = $total_goods * ($settings['procurement_rate'] / 100);
        $total_yuan = $total_goods + $procurement_fee + $total_express;
        $total_naira = $total_yuan * $settings['exchange_rate'];
        $stmt = $pdo->prepare("UPDATE invoices SET total_goods = ?, total_procurement_fee = ?, total_express_fee = ?, total_yuan = ?, total_naira = ? WHERE id = ?");
        $stmt->execute([$total_goods, $procurement_fee, $total_express, $total_yuan, $total_naira, $invoice_id]);
        $pdo->commit();
        header("Location: view_invoice.php?id=$invoice_id");
        exit;
    } catch (Exception $e) {
        $pdo->rollBack();
        $error = $e->getMessage();
    }
}

$clients = $pdo->query("SELECT * FROM clients ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
$settings = getSettings();

$page_title = 'New invoice';
$page_subtitle = 'Add sourced products, specifications, and shipping fees with live dual-currency totals';
$header_action_html = '<a href="index.php" class="btn btn-soft btn-sm"><i class="fas fa-arrow-left"></i><span>Back to dashboard</span></a>';
require_once 'includes/header.php';
?>

<?php if (isset($error)): ?>
    <div class="alert alert-danger mb-4">
        <i class="fas fa-circle-exclamation"></i>
        <span>Could not save invoice: <?= htmlspecialchars($error) ?></span>
    </div>
<?php endif; ?>

<form method="POST" enctype="multipart/form-data" id="invoiceForm">
    <div class="invoice-builder-grid">
        <!-- Left Column: Client + Product Items -->
        <div>
            <!-- Client Selection Panel -->
            <div class="panel mb-4">
                <div class="panel-header">
                    <h2 class="panel-title"><i class="fas fa-user-tie"></i> Client &amp; rate snapshot</h2>
                    <a href="clients.php" class="btn btn-soft btn-sm"><i class="fas fa-user-plus"></i> Manage clients</a>
                </div>
                <div class="panel-body">
                    <div class="row g-3">
                        <div class="col-md-7">
                            <label class="form-label" for="clientNameInput">Bill to client</label>
                            <input type="text"
                                   name="client_name"
                                   id="clientNameInput"
                                   class="form-control"
                                   list="clientSuggestions"
                                   placeholder="Type client name (optional)"
                                   autocomplete="off">
                            <datalist id="clientSuggestions">
                                <?php foreach ($clients as $client): ?>
                                    <option value="<?= htmlspecialchars($client['name']) ?>"></option>
                                <?php endforeach; ?>
                            </datalist>
                            <div class="form-text">New names are saved to your client list automatically.</div>
                        </div>
                        <div class="col-md-5">
                            <label class="form-label">Locked exchange rate</label>
                            <div class="input-group">
                                <span class="input-group-text">¥1 =</span>
                                <input type="text" class="form-control font-mono fw-semibold" value="₦<?= number_format((float)$settings['exchange_rate'], 2) ?>" readonly>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Items Container -->
            <div id="items-container">
                <div class="item-card" data-item-index="0">
                    <div class="item-card-header">
                        <h6 class="item-card-title">
                            <span class="item-badge-num">1</span>
                            <span>Product item</span>
                        </h6>
                        <div class="d-flex align-items-center gap-2">
                            <span class="item-subtotal-pill">¥0.00</span>
                            <button type="button" class="btn btn-outline-danger btn-sm btn-icon remove-item" style="display:none;" title="Remove product" aria-label="Remove product">
                                <i class="fas fa-trash-can"></i>
                            </button>
                        </div>
                    </div>
                    <div class="item-card-body">
                        <div class="row g-3 mb-4 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label">Product image</label>
                                <label class="image-upload-zone">
                                    <div class="upload-preview-thumb"><i class="fas fa-image"></i></div>
                                    <div class="upload-meta">
                                        <div class="upload-meta-title">Upload product photo</div>
                                        <div class="upload-meta-hint">PNG, JPG or WEBP (optional)</div>
                                    </div>
                                    <input type="file" name="items[0][image]" class="item-image-input" accept="image/*">
                                </label>
                            </div>
                            <div class="col-md-4 col-7">
                                <label class="form-label">Product URL</label>
                                <input type="url" name="items[0][product_url]" class="form-control" placeholder="https://detail.1688.com/...">
                            </div>
                            <div class="col-md-3 col-5">
                                <label class="form-label">Express fee (¥)</label>
                                <input type="number" name="items[0][express_fee]" class="form-control font-mono express-fee-input" step="0.01" min="0" value="0">
                            </div>
                        </div>

                        <div class="specifications-container">
                            <div class="specs-header-row">
                                <span>Specification / description</span>
                                <span class="text-end">Spec qty</span>
                                <span class="text-end">Unit price (¥)</span>
                                <span class="text-end">Line total</span>
                                <span></span>
                            </div>
                            <div class="spec-item">
                                <div class="spec-row-grid">
                                    <div class="spec-desc-col">
                                        <input type="text" name="items[0][specs][0][description]" class="form-control" placeholder="e.g. Black leather handbag, size M" required>
                                    </div>
                                    <div>
                                        <input type="number" name="items[0][specs][0][spec_quantity]" class="form-control font-mono text-end spec-qty-input" placeholder="Qty" min="1" value="1" required>
                                    </div>
                                    <div>
                                        <input type="number" name="items[0][specs][0][price]" class="form-control font-mono text-end price-input" placeholder="0.00" step="0.01" min="0" required>
                                    </div>
                                    <div class="spec-line-total">¥0.00</div>
                                    <div class="text-end">
                                        <button type="button" class="btn btn-outline-danger btn-sm btn-icon remove-spec" style="display:none;" title="Remove specification" aria-label="Remove specification">
                                            <i class="fas fa-minus"></i>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <button type="button" class="btn btn-outline-success btn-sm mt-2 add-spec">
                            <i class="fas fa-plus"></i> Add specification
                        </button>
                    </div>
                    <div class="item-card-footer d-flex justify-content-between align-items-center flex-wrap gap-2" style="padding:10px 18px; background:#F2F6F4; border-top:1px solid var(--border); font-size:0.82rem;">
                        <span class="item-breakdown-text" style="color:var(--ink-secondary);">
                            Goods <strong class="font-mono item-goods-val">¥0.00</strong> +
                            Fee <strong class="font-mono item-fee-val">¥0.00</strong> +
                            Express <strong class="font-mono item-express-val">¥0.00</strong>
                        </span>
                        <span class="d-flex align-items-center gap-2">
                            <strong style="color:var(--jade-deep);">Product total:</strong>
                            <span class="font-mono fw-bold item-total-yuan" style="color:var(--jade-deep);">¥0.00</span>
                            <span class="font-mono fw-semibold item-total-naira" style="color:var(--brass-ink); background:var(--brass-tint); padding:2px 8px; border-radius:6px; border:1px solid rgba(201,154,46,0.3);">₦0.00</span>
                        </span>
                    </div>
                </div>
            </div>

            <button type="button" class="btn btn-soft w-100 py-2" id="add-item" style="border-style:dashed;">
                <i class="fas fa-plus"></i> Add another product item
            </button>
        </div>

        <!-- Right Column: Sticky Live Dual-Currency Ledger -->
        <aside class="sticky-ledger">
            <div class="ledger-card">
                <div class="ledger-card-head">
                    <h6><i class="fas fa-receipt me-2" style="color:#F4CE6A;"></i>Live invoice ledger</h6>
                    <small>Recalculates automatically as you type</small>
                </div>
                <div class="ledger-card-body">
                    <div class="ledger-row">
                        <span>Products</span>
                        <span id="item-count-label">1 item</span>
                    </div>
                    <div class="ledger-row">
                        <span>Goods subtotal</span>
                        <span id="goods-total">¥0.00</span>
                    </div>
                    <div class="ledger-row">
                        <span>Procurement fee (<?= number_format((float)$settings['procurement_rate'], 2) ?>%)</span>
                        <span id="procurement-fee">¥0.00</span>
                    </div>
                    <div class="ledger-row">
                        <span>Express shipping</span>
                        <span id="express-total">¥0.00</span>
                    </div>

                    <div class="ledger-total-box">
                        <div class="ledger-total-line">
                            <span>Total (Yuan)</span>
                            <span class="val" id="total-yuan">¥0.00</span>
                        </div>
                        <div class="ledger-grand-naira">
                            <span class="lbl">Total (Naira)</span>
                            <span class="val" id="total-naira">₦0.00</span>
                        </div>
                    </div>

                    <div class="text-center mt-2 mb-3" style="font-size:0.75rem; color:var(--ink-muted);">
                        At ₦<?= number_format((float)$settings['exchange_rate'], 2) ?> per ¥1.00
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-check"></i> Save invoice
                        </button>
                        <a href="index.php" class="btn btn-soft">Cancel</a>
                    </div>
                </div>
            </div>
        </aside>
    </div>
</form>

<script>
(function() {
    let nextItemIndex = 1;
    const procurementRate = <?= (float)$settings['procurement_rate'] ?>;
    const exchangeRate = <?= (float)$settings['exchange_rate'] ?>;

    function formatMoney(symbol, amount) {
        return symbol + amount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function createItemHTML(itemIdx) {
        return `
        <div class="item-card" data-item-index="${itemIdx}">
            <div class="item-card-header">
                <h6 class="item-card-title">
                    <span class="item-badge-num">1</span>
                    <span>Product item</span>
                </h6>
                <div class="d-flex align-items-center gap-2">
                    <span class="item-subtotal-pill">¥0.00</span>
                    <button type="button" class="btn btn-outline-danger btn-sm btn-icon remove-item" title="Remove product" aria-label="Remove product">
                        <i class="fas fa-trash-can"></i>
                    </button>
                </div>
            </div>
            <div class="item-card-body">
                <div class="row g-3 mb-4 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">Product image</label>
                        <label class="image-upload-zone">
                            <div class="upload-preview-thumb"><i class="fas fa-image"></i></div>
                            <div class="upload-meta">
                                <div class="upload-meta-title">Upload product photo</div>
                                <div class="upload-meta-hint">PNG, JPG or WEBP (optional)</div>
                            </div>
                            <input type="file" name="items[${itemIdx}][image]" class="item-image-input" accept="image/*">
                        </label>
                    </div>
                    <div class="col-md-4 col-7">
                        <label class="form-label">Product URL</label>
                        <input type="url" name="items[${itemIdx}][product_url]" class="form-control" placeholder="https://detail.1688.com/...">
                    </div>
                    <div class="col-md-3 col-5">
                        <label class="form-label">Express fee (¥)</label>
                        <input type="number" name="items[${itemIdx}][express_fee]" class="form-control font-mono express-fee-input" step="0.01" min="0" value="0">
                    </div>
                </div>

                <div class="specifications-container">
                    <div class="specs-header-row">
                        <span>Specification / description</span>
                        <span class="text-end">Spec qty</span>
                        <span class="text-end">Unit price (¥)</span>
                        <span class="text-end">Line total</span>
                        <span></span>
                    </div>
                    <div class="spec-item">
                        <div class="spec-row-grid">
                            <div class="spec-desc-col">
                                <input type="text" name="items[${itemIdx}][specs][0][description]" class="form-control" placeholder="e.g. Black leather handbag, size M" required>
                            </div>
                            <div>
                                <input type="number" name="items[${itemIdx}][specs][0][spec_quantity]" class="form-control font-mono text-end spec-qty-input" placeholder="Qty" min="1" value="1" required>
                            </div>
                            <div>
                                <input type="number" name="items[${itemIdx}][specs][0][price]" class="form-control font-mono text-end price-input" placeholder="0.00" step="0.01" min="0" required>
                            </div>
                            <div class="spec-line-total">¥0.00</div>
                            <div class="text-end">
                                <button type="button" class="btn btn-outline-danger btn-sm btn-icon remove-spec" style="display:none;" title="Remove specification" aria-label="Remove specification">
                                    <i class="fas fa-minus"></i>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                <button type="button" class="btn btn-outline-success btn-sm mt-2 add-spec">
                    <i class="fas fa-plus"></i> Add specification
                </button>
            </div>
            <div class="item-card-footer d-flex justify-content-between align-items-center flex-wrap gap-2" style="padding:10px 18px; background:#F2F6F4; border-top:1px solid var(--border); font-size:0.82rem;">
                <span class="item-breakdown-text" style="color:var(--ink-secondary);">
                    Goods <strong class="font-mono item-goods-val">¥0.00</strong> +
                    Fee <strong class="font-mono item-fee-val">¥0.00</strong> +
                    Express <strong class="font-mono item-express-val">¥0.00</strong>
                </span>
                <span class="d-flex align-items-center gap-2">
                    <strong style="color:var(--jade-deep);">Product total:</strong>
                    <span class="font-mono fw-bold item-total-yuan" style="color:var(--jade-deep);">¥0.00</span>
                    <span class="font-mono fw-semibold item-total-naira" style="color:var(--brass-ink); background:var(--brass-tint); padding:2px 8px; border-radius:6px; border:1px solid rgba(201,154,46,0.3);">₦0.00</span>
                </span>
            </div>
        </div>`;
    }

    function createSpecHTML(itemIdx, specIdx) {
        return `
        <div class="spec-item">
            <div class="spec-row-grid">
                <div class="spec-desc-col">
                    <input type="text" name="items[${itemIdx}][specs][${specIdx}][description]" class="form-control" placeholder="e.g. Red variant, size L" required>
                </div>
                <div>
                    <input type="number" name="items[${itemIdx}][specs][${specIdx}][spec_quantity]" class="form-control font-mono text-end spec-qty-input" placeholder="Qty" min="1" value="1" required>
                </div>
                <div>
                    <input type="number" name="items[${itemIdx}][specs][${specIdx}][price]" class="form-control font-mono text-end price-input" placeholder="0.00" step="0.01" min="0" required>
                </div>
                <div class="spec-line-total">¥0.00</div>
                <div class="text-end">
                    <button type="button" class="btn btn-outline-danger btn-sm btn-icon remove-spec" title="Remove specification" aria-label="Remove specification">
                        <i class="fas fa-minus"></i>
                    </button>
                </div>
            </div>
        </div>`;
    }

    function updateItemVisuals() {
        const items = document.querySelectorAll('.item-card');
        items.forEach((item, idx) => {
            const numBadge = item.querySelector('.item-badge-num');
            if (numBadge) numBadge.textContent = idx + 1;
            const removeBtn = item.querySelector('.remove-item');
            if (removeBtn) removeBtn.style.display = items.length > 1 ? 'inline-flex' : 'none';
        });
        const countLabel = document.getElementById('item-count-label');
        if (countLabel) {
            countLabel.textContent = items.length + (items.length === 1 ? ' item' : ' items');
        }
    }

    function updateSpecRemoveButtons(container) {
        const specs = container.querySelectorAll('.spec-item');
        specs.forEach(spec => {
            const removeBtn = spec.querySelector('.remove-spec');
            if (removeBtn) removeBtn.style.display = specs.length > 1 ? 'inline-flex' : 'none';
        });
    }

    function calculateTotals() {
        let goodsTotal = 0;
        let expressTotal = 0;

        document.querySelectorAll('.item-card').forEach(item => {
            const expressFee = parseFloat(item.querySelector('.express-fee-input').value) || 0;
            expressTotal += expressFee;

            let itemSubtotal = 0;
            item.querySelectorAll('.spec-item').forEach(spec => {
                const price = parseFloat(spec.querySelector('.price-input').value) || 0;
                const specQty = parseFloat(spec.querySelector('.spec-qty-input').value) || 0;
                const lineTotal = price * specQty;
                itemSubtotal += lineTotal;
                const lineEl = spec.querySelector('.spec-line-total');
                if (lineEl) lineEl.textContent = formatMoney('¥', lineTotal);
            });

            goodsTotal += itemSubtotal;
            const itemFee = itemSubtotal * (procurementRate / 100);
            const itemTotalYuan = itemSubtotal + itemFee + expressFee;
            const itemTotalNaira = itemTotalYuan * exchangeRate;

            const badge = item.querySelector('.item-subtotal-pill');
            if (badge) badge.textContent = formatMoney('¥', itemTotalYuan);
            const gEl = item.querySelector('.item-goods-val');
            if (gEl) gEl.textContent = formatMoney('¥', itemSubtotal);
            const fEl = item.querySelector('.item-fee-val');
            if (fEl) fEl.textContent = formatMoney('¥', itemFee);
            const eEl = item.querySelector('.item-express-val');
            if (eEl) eEl.textContent = formatMoney('¥', expressFee);
            const yEl = item.querySelector('.item-total-yuan');
            if (yEl) yEl.textContent = formatMoney('¥', itemTotalYuan);
            const nEl = item.querySelector('.item-total-naira');
            if (nEl) nEl.textContent = formatMoney('₦', itemTotalNaira);
        });

        const procurementFee = goodsTotal * (procurementRate / 100);
        const totalYuan = goodsTotal + procurementFee + expressTotal;
        const totalNaira = totalYuan * exchangeRate;

        document.getElementById('goods-total').textContent = formatMoney('¥', goodsTotal);
        document.getElementById('procurement-fee').textContent = formatMoney('¥', procurementFee);
        document.getElementById('express-total').textContent = formatMoney('¥', expressTotal);
        document.getElementById('total-yuan').textContent = formatMoney('¥', totalYuan);
        document.getElementById('total-naira').textContent = formatMoney('₦', totalNaira);
    }

    document.getElementById('add-item').addEventListener('click', function() {
        const container = document.getElementById('items-container');
        container.insertAdjacentHTML('beforeend', createItemHTML(nextItemIndex));
        nextItemIndex++;
        updateItemVisuals();
        calculateTotals();
    });

    document.addEventListener('click', function(e) {
        const removeItemBtn = e.target.closest('.remove-item');
        if (removeItemBtn) {
            removeItemBtn.closest('.item-card').remove();
            updateItemVisuals();
            calculateTotals();
            return;
        }

        const addSpecBtn = e.target.closest('.add-spec');
        if (addSpecBtn) {
            const card = addSpecBtn.closest('.item-card');
            const itemIdx = card.getAttribute('data-item-index');
            const container = card.querySelector('.specifications-container');
            const nextSpecIdx = container.querySelectorAll('.spec-item').length;
            container.insertAdjacentHTML('beforeend', createSpecHTML(itemIdx, nextSpecIdx));
            updateSpecRemoveButtons(container);
            return;
        }

        const removeSpecBtn = e.target.closest('.remove-spec');
        if (removeSpecBtn) {
            const container = removeSpecBtn.closest('.specifications-container');
            removeSpecBtn.closest('.spec-item').remove();
            updateSpecRemoveButtons(container);
            calculateTotals();
        }
    });

    document.addEventListener('input', function(e) {
        if (e.target.classList.contains('price-input') ||
            e.target.classList.contains('spec-qty-input') ||
            e.target.classList.contains('express-fee-input')) {
            calculateTotals();
        }
    });

    // Live image preview on upload
    document.addEventListener('change', function(e) {
        if (!e.target.classList.contains('item-image-input')) return;
        const zone = e.target.closest('.image-upload-zone');
        if (!zone) return;
        const thumb = zone.querySelector('.upload-preview-thumb');
        const title = zone.querySelector('.upload-meta-title');
        const file = e.target.files && e.target.files[0];
        if (!file) return;

        const reader = new FileReader();
        reader.onload = function(ev) {
            thumb.innerHTML = `<img src="${ev.target.result}" alt="Preview">`;
            title.textContent = file.name;
        };
        reader.readAsDataURL(file);
    });

    updateItemVisuals();
    document.querySelectorAll('.specifications-container').forEach(updateSpecRemoveButtons);
    calculateTotals();
})();
</script>

<?php require_once 'includes/footer.php'; ?>
