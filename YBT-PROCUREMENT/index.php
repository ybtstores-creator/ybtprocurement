<?php
require_once 'config.php';
requireAuth();
$settings = getSettings();

// Summary metrics
$total_revenue = (float)$pdo->query("SELECT COALESCE(SUM(total_naira), 0) FROM invoices")->fetchColumn();
$total_yuan = (float)$pdo->query("SELECT COALESCE(SUM(total_yuan), 0) FROM invoices")->fetchColumn();
$total_invoices = (int)$pdo->query("SELECT COUNT(*) FROM invoices")->fetchColumn();
$paid_count = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'paid'")->fetchColumn();
$sent_count = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'sent'")->fetchColumn();
$draft_count = (int)$pdo->query("SELECT COUNT(*) FROM invoices WHERE status = 'draft'")->fetchColumn();
$client_count = (int)$pdo->query("SELECT COUNT(*) FROM clients")->fetchColumn();

// Get recent invoices
$stmt = $pdo->query("
    SELECT i.*, c.name as client_name
    FROM invoices i
    LEFT JOIN clients c ON i.client_id = c.id
    ORDER BY i.created_at DESC
    LIMIT 25
");
$recent_invoices = $stmt->fetchAll(PDO::FETCH_ASSOC);

function getInitials($name) {
    $name = trim((string)$name);
    if ($name === '') return 'NA';
    $parts = preg_split('/\s+/', $name);
    $initials = strtoupper(substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $initials .= strtoupper(substr(end($parts), 0, 1));
    }
    return $initials;
}

$page_title = 'Dashboard';
$page_subtitle = 'Overview of procurement billing, live FX rate, and recent invoices';
require_once 'includes/header.php';
?>

<!-- KPI Summary Grid -->
<section class="kpi-grid" aria-label="Key metrics">
    <div class="kpi-card kpi-featured">
        <div class="kpi-top">
            <span class="kpi-label">Total Billed</span>
            <span class="kpi-icon"><i class="fas fa-wallet"></i></span>
        </div>
        <div class="kpi-value">₦<?= number_format($total_revenue, 2) ?></div>
        <div class="kpi-meta">
            <span class="font-mono">¥<?= number_format($total_yuan, 2) ?></span>
            <span>across <?= $total_invoices ?> invoice<?= $total_invoices === 1 ? '' : 's' ?></span>
        </div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Exchange Rate</span>
            <span class="kpi-icon brass"><i class="fas fa-arrow-right-arrow-left"></i></span>
        </div>
        <div class="kpi-value">₦<?= number_format((float)$settings['exchange_rate'], 2) ?></div>
        <div class="kpi-meta">Per ¥1.00 &middot; <a href="settings.php">Update rate</a></div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Procurement Fee</span>
            <span class="kpi-icon brass"><i class="fas fa-percent"></i></span>
        </div>
        <div class="kpi-value"><?= number_format((float)$settings['procurement_rate'], 2) ?>%</div>
        <div class="kpi-meta">Applied to goods subtotal</div>
    </div>

    <div class="kpi-card">
        <div class="kpi-top">
            <span class="kpi-label">Invoices &amp; Clients</span>
            <span class="kpi-icon"><i class="fas fa-users"></i></span>
        </div>
        <div class="kpi-value"><?= $total_invoices ?> <span style="font-size:0.95rem; font-weight:500; color:var(--ink-muted);">/ <?= $client_count ?> clients</span></div>
        <div class="kpi-meta">
            <span><?= $paid_count ?> paid</span> &middot;
            <span><?= $sent_count ?> sent</span> &middot;
            <span><?= $draft_count ?> draft</span>
        </div>
    </div>
</section>

<!-- Recent Invoices Panel -->
<section class="panel">
    <div class="panel-header">
        <div>
            <h2 class="panel-title"><i class="fas fa-file-invoice-dollar"></i> Recent invoices</h2>
        </div>

        <div class="toolbar-controls">
            <div class="search-input-wrap">
                <i class="fas fa-search"></i>
                <input type="text" id="invoiceSearch" class="form-control form-control-sm" placeholder="Search invoice or client...">
            </div>
            <div class="filter-chips" role="group" aria-label="Filter invoices by status">
                <button type="button" class="filter-chip active" data-status="all">All</button>
                <button type="button" class="filter-chip" data-status="paid">Paid</button>
                <button type="button" class="filter-chip" data-status="sent">Sent</button>
                <button type="button" class="filter-chip" data-status="draft">Draft</button>
            </div>
        </div>
    </div>

    <?php if (empty($recent_invoices)): ?>
        <div class="empty-state">
            <div class="empty-state-icon"><i class="fas fa-file-circle-plus"></i></div>
            <h6>No invoices created yet</h6>
            <p>Start by adding products, specifications, and shipping fees to generate your first dual-currency invoice.</p>
            <a href="create_invoice.php" class="btn btn-primary">
                <i class="fas fa-plus"></i> Create your first invoice
            </a>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="table-modern" id="invoicesTable">
                <thead>
                    <tr>
                        <th>Invoice #</th>
                        <th>Client</th>
                        <th class="text-end">Total (¥)</th>
                        <th class="text-end">Total (₦)</th>
                        <th>Status</th>
                        <th>Date</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($recent_invoices as $invoice):
                        $clientName = $invoice['client_name'] ?: 'Walk-in client';
                        $status = in_array($invoice['status'], ['paid', 'sent', 'draft']) ? $invoice['status'] : 'draft';
                    ?>
                    <tr data-status="<?= htmlspecialchars($status) ?>"
                        data-search="<?= htmlspecialchars(strtolower($invoice['invoice_number'] . ' ' . $clientName)) ?>">
                        <td>
                            <a href="view_invoice.php?id=<?= (int)$invoice['id'] ?>" class="inv-number">
                                <?= htmlspecialchars($invoice['invoice_number']) ?>
                            </a>
                        </td>
                        <td>
                            <div class="client-cell">
                                <span class="avatar-circle"><?= htmlspecialchars(getInitials($clientName)) ?></span>
                                <div>
                                    <div class="fw-semibold" style="color:var(--ink);"><?= htmlspecialchars($clientName) ?></div>
                                </div>
                            </div>
                        </td>
                        <td class="text-end font-mono" style="color:var(--ink-muted);">¥<?= number_format((float)$invoice['total_yuan'], 2) ?></td>
                        <td class="text-end font-mono fw-semibold">₦<?= number_format((float)$invoice['total_naira'], 2) ?></td>
                        <td>
                            <span class="status-pill status-<?= htmlspecialchars($status) ?>">
                                <?= ucfirst($status) ?>
                            </span>
                        </td>
                        <td style="color:var(--ink-muted); white-space:nowrap;">
                            <?= date('M d, Y', strtotime($invoice['created_at'])) ?>
                        </td>
                        <td class="text-end" style="white-space:nowrap;">
                            <a href="view_invoice.php?id=<?= (int)$invoice['id'] ?>" class="btn btn-soft btn-sm" title="View invoice">
                                <i class="fas fa-eye"></i><span>View</span>
                            </a>
                            <a href="edit_invoice.php?id=<?= (int)$invoice['id'] ?>" class="btn btn-soft btn-sm btn-icon" title="Edit invoice" aria-label="Edit invoice">
                                <i class="fas fa-pen"></i>
                            </a>
                            <a href="export_pdf.php?id=<?= (int)$invoice['id'] ?>" class="btn btn-outline-danger btn-sm btn-icon" title="Export PDF" aria-label="Export PDF">
                                <i class="fas fa-file-pdf"></i>
                            </a>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <div id="noFilterMatches" class="empty-state" style="display:none; padding:32px 24px;">
            <p class="mb-0">No invoices match your current search or status filter.</p>
        </div>
    <?php endif; ?>
</section>

<script>
(function() {
    const searchInput = document.getElementById('invoiceSearch');
    const chips = document.querySelectorAll('.filter-chip');
    const rows = document.querySelectorAll('#invoicesTable tbody tr');
    const noMatches = document.getElementById('noFilterMatches');
    let activeStatus = 'all';

    function applyFilters() {
        const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
        let visible = 0;

        rows.forEach(row => {
            const status = row.getAttribute('data-status') || '';
            const haystack = row.getAttribute('data-search') || '';
            const matchStatus = activeStatus === 'all' || status === activeStatus;
            const matchQuery = !query || haystack.includes(query);
            const show = matchStatus && matchQuery;
            row.style.display = show ? '' : 'none';
            if (show) visible++;
        });

        if (noMatches) {
            noMatches.style.display = (rows.length > 0 && visible === 0) ? 'block' : 'none';
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    chips.forEach(chip => {
        chip.addEventListener('click', function() {
            chips.forEach(c => c.classList.remove('active'));
            this.classList.add('active');
            activeStatus = this.getAttribute('data-status') || 'all';
            applyFilters();
        });
    });
})();
</script>

<?php require_once 'includes/footer.php'; ?>
