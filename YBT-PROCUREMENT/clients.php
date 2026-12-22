<?php
require_once 'config.php';
requireAuth();

// Handle form submissions
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['action'])) {
    if ($_POST['action'] === 'add') {
        $stmt = $pdo->prepare("INSERT INTO clients (name, email, phone, address) VALUES (?, ?, ?, ?)");
        $stmt->execute([trim($_POST['name']), trim($_POST['email']), trim($_POST['phone']), trim($_POST['address'])]);
        $success = "Client added successfully.";
    } elseif ($_POST['action'] === 'edit') {
        $stmt = $pdo->prepare("UPDATE clients SET name = ?, email = ?, phone = ?, address = ? WHERE id = ?");
        $stmt->execute([trim($_POST['name']), trim($_POST['email']), trim($_POST['phone']), trim($_POST['address']), (int)$_POST['client_id']]);
        $success = "Client details updated.";
    }
}

// Handle delete
if (isset($_GET['delete'])) {
    $stmt = $pdo->prepare("DELETE FROM clients WHERE id = ?");
    $stmt->execute([(int)$_GET['delete']]);
    $success = "Client removed.";
}

// Get all clients with invoice summary
$clients = $pdo->query("
    SELECT c.*,
           COUNT(i.id) as invoice_count,
           COALESCE(SUM(i.total_naira), 0) as total_billed
    FROM clients c
    LEFT JOIN invoices i ON i.client_id = c.id
    GROUP BY c.id
    ORDER BY c.name
")->fetchAll(PDO::FETCH_ASSOC);

// Get client for editing
$edit_client = null;
if (isset($_GET['edit'])) {
    $stmt = $pdo->prepare("SELECT * FROM clients WHERE id = ?");
    $stmt->execute([(int)$_GET['edit']]);
    $edit_client = $stmt->fetch(PDO::FETCH_ASSOC);
}

function clientInitials($name) {
    $name = trim((string)$name);
    if ($name === '') return 'CL';
    $parts = preg_split('/\s+/', $name);
    $initials = strtoupper(substr($parts[0], 0, 1));
    if (count($parts) > 1) {
        $initials .= strtoupper(substr(end($parts), 0, 1));
    }
    return $initials;
}

$page_title = 'Clients';
$page_subtitle = 'Manage your buyer directory, contact details, and billing history';
require_once 'includes/header.php';
?>

<?php if (isset($success)): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
        <i class="fas fa-circle-check"></i>
        <span><?= htmlspecialchars($success) ?></span>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-4 align-items-start">
    <!-- Add / Edit Client Form -->
    <div class="col-lg-4">
        <div class="panel sticky-ledger">
            <div class="panel-header">
                <h2 class="panel-title">
                    <i class="fas fa-<?= $edit_client ? 'user-pen' : 'user-plus' ?>"></i>
                    <?= $edit_client ? 'Edit client' : 'Add new client' ?>
                </h2>
                <?php if ($edit_client): ?>
                    <a href="clients.php" class="btn btn-soft btn-sm">Cancel</a>
                <?php endif; ?>
            </div>
            <div class="panel-body">
                <form method="POST">
                    <input type="hidden" name="action" value="<?= $edit_client ? 'edit' : 'add' ?>">
                    <?php if ($edit_client): ?>
                        <input type="hidden" name="client_id" value="<?= (int)$edit_client['id'] ?>">
                    <?php endif; ?>

                    <div class="mb-3">
                        <label class="form-label" for="clientName">Full name or company *</label>
                        <input type="text" id="clientName" name="name" class="form-control"
                               placeholder="e.g. Adewale Imports Ltd"
                               value="<?= $edit_client ? htmlspecialchars($edit_client['name']) : '' ?>" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="clientEmail">Email address</label>
                        <input type="email" id="clientEmail" name="email" class="form-control"
                               placeholder="billing@company.com"
                               value="<?= $edit_client ? htmlspecialchars($edit_client['email']) : '' ?>">
                    </div>

                    <div class="mb-3">
                        <label class="form-label" for="clientPhone">Phone number</label>
                        <input type="text" id="clientPhone" name="phone" class="form-control"
                               placeholder="+234 800 000 0000"
                               value="<?= $edit_client ? htmlspecialchars($edit_client['phone']) : '' ?>">
                    </div>

                    <div class="mb-4">
                        <label class="form-label" for="clientAddress">Delivery / billing address</label>
                        <textarea id="clientAddress" name="address" class="form-control" rows="3"
                                  placeholder="Street, city, state"><?= $edit_client ? htmlspecialchars($edit_client['address']) : '' ?></textarea>
                    </div>

                    <div class="d-grid gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-<?= $edit_client ? 'check' : 'plus' ?>"></i>
                            <?= $edit_client ? 'Save changes' : 'Add client' ?>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Clients Directory Table -->
    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">
                    <i class="fas fa-address-book"></i>
                    Client directory
                    <span class="badge rounded-pill" style="background:var(--jade-tint); color:var(--jade-deep); font-size:0.75rem; font-weight:700;">
                        <?= count($clients) ?>
                    </span>
                </h2>
                <div class="search-input-wrap">
                    <i class="fas fa-search"></i>
                    <input type="text" id="clientSearch" class="form-control form-control-sm" placeholder="Search clients...">
                </div>
            </div>

            <?php if (empty($clients)): ?>
                <div class="empty-state">
                    <div class="empty-state-icon"><i class="fas fa-users"></i></div>
                    <h6>No clients yet</h6>
                    <p>Add your first client using the form on the left so you can assign invoices and track billing totals.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table-modern" id="clientsTable">
                        <thead>
                            <tr>
                                <th>Client</th>
                                <th>Contact</th>
                                <th class="text-end">Invoices</th>
                                <th class="text-end">Total billed (₦)</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($clients as $client):
                                $searchBlob = strtolower($client['name'] . ' ' . ($client['email'] ?? '') . ' ' . ($client['phone'] ?? ''));
                            ?>
                            <tr data-search="<?= htmlspecialchars($searchBlob) ?>">
                                <td>
                                    <div class="client-cell">
                                        <span class="avatar-circle brass"><?= htmlspecialchars(clientInitials($client['name'])) ?></span>
                                        <div>
                                            <div class="fw-semibold" style="color:var(--ink);"><?= htmlspecialchars($client['name']) ?></div>
                                            <?php if (!empty($client['address'])): ?>
                                                <div style="font-size:0.76rem; color:var(--ink-muted); max-width:210px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                                    <?= htmlspecialchars($client['address']) ?>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </td>
                                <td>
                                    <?php if (!empty($client['email'])): ?>
                                        <div style="font-size:0.84rem; color:var(--ink-secondary);"><?= htmlspecialchars($client['email']) ?></div>
                                    <?php endif; ?>
                                    <?php if (!empty($client['phone'])): ?>
                                        <div style="font-size:0.79rem; color:var(--ink-muted);" class="font-mono"><?= htmlspecialchars($client['phone']) ?></div>
                                    <?php endif; ?>
                                    <?php if (empty($client['email']) && empty($client['phone'])): ?>
                                        <span style="color:var(--ink-muted); font-size:0.82rem;">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end font-mono"><?= (int)$client['invoice_count'] ?></td>
                                <td class="text-end font-mono fw-semibold">₦<?= number_format((float)$client['total_billed'], 2) ?></td>
                                <td class="text-end" style="white-space:nowrap;">
                                    <a href="clients.php?edit=<?= (int)$client['id'] ?>" class="btn btn-soft btn-sm btn-icon" title="Edit client" aria-label="Edit client">
                                        <i class="fas fa-pen"></i>
                                    </a>
                                    <a href="clients.php?delete=<?= (int)$client['id'] ?>"
                                       class="btn btn-outline-danger btn-sm btn-icon"
                                       title="Delete client"
                                       aria-label="Delete client"
                                       onclick="return confirm('Delete this client? Their existing invoices will remain intact.')">
                                        <i class="fas fa-trash-can"></i>
                                    </a>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <div id="noClientMatches" class="empty-state" style="display:none; padding:28px 24px;">
                    <p class="mb-0">No clients match your search query.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
(function() {
    const input = document.getElementById('clientSearch');
    const rows = document.querySelectorAll('#clientsTable tbody tr');
    const noMatch = document.getElementById('noClientMatches');

    if (input) {
        input.addEventListener('input', function() {
            const q = this.value.trim().toLowerCase();
            let visible = 0;
            rows.forEach(row => {
                const match = !q || (row.getAttribute('data-search') || '').includes(q);
                row.style.display = match ? '' : 'none';
                if (match) visible++;
            });
            if (noMatch) {
                noMatch.style.display = (rows.length > 0 && visible === 0) ? 'block' : 'none';
            }
        });
    }
})();
</script>

<?php require_once 'includes/footer.php'; ?>
