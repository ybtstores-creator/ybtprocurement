<?php
require_once 'config.php';
requireAuth();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $exchange_rate = (float)$_POST['exchange_rate'];
        $procurement_rate = (float)$_POST['procurement_rate'];
        $company_address = $_POST['company_address'];

        $logo_path = null;
        if (isset($_FILES['company_logo']) && $_FILES['company_logo']['error'] == 0) {
            $file_extension = pathinfo($_FILES['company_logo']['name'], PATHINFO_EXTENSION);
            $filename = 'logo.' . $file_extension;
            $logo_path = 'uploads/' . $filename;

            if (move_uploaded_file($_FILES['company_logo']['tmp_name'], getUploadDir() . $filename)) {
                $stmt = $pdo->prepare("UPDATE settings SET exchange_rate = ?, procurement_rate = ?, company_address = ?, company_logo = ?, updated_at = CURRENT_TIMESTAMP WHERE id = (SELECT id FROM settings ORDER BY id DESC LIMIT 1)");
                $stmt->execute([$exchange_rate, $procurement_rate, $company_address, $logo_path]);
            }
        } else {
            $stmt = $pdo->prepare("UPDATE settings SET exchange_rate = ?, procurement_rate = ?, company_address = ?, updated_at = CURRENT_TIMESTAMP WHERE id = (SELECT id FROM settings ORDER BY id DESC LIMIT 1)");
            $stmt->execute([$exchange_rate, $procurement_rate, $company_address]);
        }

        $success = "Settings saved successfully.";
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$settings = getSettings();
$page_title = 'Settings';
$page_subtitle = 'Configure default exchange rate, procurement fee percentage, and invoice branding';
require_once 'includes/header.php';
?>

<?php if (isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
        <i class="fas fa-circle-check"></i>
        <span><?= htmlspecialchars($success) ?></span>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if (isset($error)): ?>
    <div class="alert alert-danger mb-4" role="alert">
        <i class="fas fa-circle-exclamation"></i>
        <span>Could not update settings: <?= htmlspecialchars($error) ?></span>
    </div>
<?php endif; ?>

<div class="row g-4 align-items-start">
    <!-- Left Column: Configuration Form -->
    <div class="col-lg-7">
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title"><i class="fas fa-sliders"></i> Billing &amp; branding configuration</h2>
            </div>
            <div class="panel-body">
                <form method="POST" enctype="multipart/form-data">
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label" for="exchangeRateInput">Exchange rate (₦ per ¥1)</label>
                            <div class="input-group">
                                <span class="input-group-text">₦</span>
                                <input type="number" id="exchangeRateInput" name="exchange_rate"
                                       class="form-control font-mono fw-semibold"
                                       value="<?= htmlspecialchars($settings['exchange_rate']) ?>" step="0.01" min="0" required>
                            </div>
                            <div class="form-text">Active: ₦<?= number_format((float)$settings['exchange_rate'], 2) ?> per ¥1.00</div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="procurementRateInput">Procurement fee (%)</label>
                            <div class="input-group">
                                <input type="number" id="procurementRateInput" name="procurement_rate"
                                       class="form-control font-mono fw-semibold"
                                       value="<?= htmlspecialchars($settings['procurement_rate']) ?>" step="0.01" min="0" max="100" required>
                                <span class="input-group-text">%</span>
                            </div>
                            <div class="form-text">Applied automatically to goods subtotal</div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="companyAddressInput">Company address &amp; contact</label>
                        <textarea id="companyAddressInput" name="company_address" class="form-control" rows="4" required><?= htmlspecialchars($settings['company_address']) ?></textarea>
                        <div class="form-text">Displayed on every commercial invoice and PDF export.</div>
                    </div>

                    <div class="mb-4">
                        <label class="form-label">Company logo</label>
                        <label class="image-upload-zone">
                            <div class="upload-preview-thumb" id="logoPreviewThumb">
                                <?php if (!empty($settings['company_logo'])): ?>
                                    <img src="<?= htmlspecialchars($settings['company_logo']) ?>" alt="Current logo">
                                <?php else: ?>
                                    <i class="fas fa-building"></i>
                                <?php endif; ?>
                            </div>
                            <div class="upload-meta">
                                <div class="upload-meta-title" id="logoFileName">
                                    <?= !empty($settings['company_logo']) ? 'Click to replace current logo' : 'Upload company logo' ?>
                                </div>
                                <div class="upload-meta-hint">PNG, JPG or SVG recommended &middot; appears on sidebar &amp; invoices</div>
                            </div>
                            <input type="file" name="company_logo" id="logoFileInput" accept="image/*">
                        </label>
                    </div>

                    <div class="d-flex align-items-center gap-2 flex-wrap">
                        <button type="submit" class="btn btn-primary btn-lg">
                            <i class="fas fa-check"></i> Save settings
                        </button>
                        <a href="index.php" class="btn btn-soft btn-lg">Cancel</a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right Column: Live Converter + Mini Invoice Header Preview -->
    <div class="col-lg-5">
        <!-- Quick FX Converter -->
        <div class="panel mb-4">
            <div class="panel-header">
                <h2 class="panel-title"><i class="fas fa-calculator"></i> Quick FX converter</h2>
            </div>
            <div class="panel-body">
                <p class="mb-3" style="font-size:0.83rem; color:var(--ink-muted);">
                    Test the exchange rate above before saving.
                </p>
                <div class="mb-3">
                    <label class="form-label" for="yuan-amount">Amount in Chinese Yuan (¥)</label>
                    <div class="input-group">
                        <span class="input-group-text">¥</span>
                        <input type="number" id="yuan-amount" class="form-control font-mono" placeholder="1000.00" step="0.01" value="100">
                    </div>
                </div>
                <div class="p-3 rounded-3" style="background:var(--brass-tint); border:1px solid rgba(201,154,46,0.32);">
                    <div style="font-size:0.72rem; text-transform:uppercase; letter-spacing:0.06em; color:var(--brass-ink); font-weight:700;">
                        Naira equivalent
                    </div>
                    <div id="naira-amount" class="font-mono fw-bold mt-1" style="font-size:1.45rem; color:var(--jade-deep);">
                        ₦<?= number_format((float)$settings['exchange_rate'] * 100, 2) ?>
                    </div>
                    <div id="naira-with-fee" style="font-size:0.78rem; color:var(--brass-ink); margin-top:4px;">
                        With <?= number_format((float)$settings['procurement_rate'], 2) ?>% fee: ₦<?= number_format((float)$settings['exchange_rate'] * 100 * (1 + (float)$settings['procurement_rate'] / 100), 2) ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Mini Invoice Header Preview -->
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title"><i class="fas fa-eye"></i> Invoice masthead preview</h2>
            </div>
            <div class="panel-body">
                <div class="mini-invoice-preview">
                    <div style="height:4px; background:linear-gradient(90deg, var(--jade-deep), var(--brass));"></div>
                    <div class="mini-invoice-head">
                        <div class="d-flex align-items-center gap-2">
                            <?php if (!empty($settings['company_logo'])): ?>
                                <img src="<?= htmlspecialchars($settings['company_logo']) ?>" alt="Logo preview" class="mini-invoice-logo" id="miniPreviewLogo">
                            <?php endif; ?>
                            <div>
                                <div class="fw-bold" style="font-size:0.9rem; letter-spacing:0.02em;">YBT PROCUREMENT</div>
                                <div id="miniPreviewAddress" style="font-size:0.68rem; opacity:0.78; white-space:pre-line; line-height:1.3;">
                                    <?= htmlspecialchars($settings['company_address']) ?>
                                </div>
                            </div>
                        </div>
                        <div class="text-end" style="font-size:0.66rem; color:#F4CE6A; font-family:var(--font-mono); white-space:nowrap;">
                            #YBT-<?= date('Y') ?>-0001
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
(function() {
    const yuanInput = document.getElementById('yuan-amount');
    const rateInput = document.getElementById('exchangeRateInput');
    const procInput = document.getElementById('procurementRateInput');
    const nairaOut = document.getElementById('naira-amount');
    const feeOut = document.getElementById('naira-with-fee');
    const addrInput = document.getElementById('companyAddressInput');
    const addrPreview = document.getElementById('miniPreviewAddress');
    const logoInput = document.getElementById('logoFileInput');
    const logoThumb = document.getElementById('logoPreviewThumb');
    const logoName = document.getElementById('logoFileName');

    function updateConverter() {
        const yuan = parseFloat(yuanInput.value) || 0;
        const rate = parseFloat(rateInput.value) || 0;
        const proc = parseFloat(procInput.value) || 0;
        const naira = yuan * rate;
        const withFee = naira * (1 + proc / 100);

        nairaOut.textContent = '₦' + naira.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        feeOut.textContent = 'With ' + proc.toFixed(2) + '% fee: ₦' + withFee.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    yuanInput.addEventListener('input', updateConverter);
    rateInput.addEventListener('input', updateConverter);
    procInput.addEventListener('input', updateConverter);

    if (addrInput && addrPreview) {
        addrInput.addEventListener('input', function() {
            addrPreview.textContent = this.value;
        });
    }

    if (logoInput) {
        logoInput.addEventListener('change', function() {
            const file = this.files && this.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = function(ev) {
                logoThumb.innerHTML = `<img src="${ev.target.result}" alt="Preview">`;
                logoName.textContent = file.name;
            };
            reader.readAsDataURL(file);
        });
    }

    updateConverter();
})();
</script>

<?php require_once 'includes/footer.php'; ?>
