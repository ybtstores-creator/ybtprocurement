<?php
require_once 'config.php';

if (currentUser()) {
    header('Location: index.php');
    exit;
}

$settings = getSettings();
$error = '';
$identifier_value = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $identifier = trim($_POST['identifier'] ?? '');
    $password = $_POST['password'] ?? '';
    $identifier_value = $identifier;

    if ($identifier === '' || $password === '') {
        $error = 'Enter your username (or email) and password.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE LOWER(username) = LOWER(?) OR LOWER(email) = LOWER(?) LIMIT 1");
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($user && password_verify($password, $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int)$user['id'];
            header('Location: index.php');
            exit;
        } else {
            $error = 'Invalid username/email or password. Please try again.';
        }
    }
}

$logged_out = isset($_GET['logged_out']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sign in — YBT Procurement</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=JetBrains+Mono:wght@500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/app.css" rel="stylesheet">
</head>
<body class="auth-body">
<div class="auth-shell">
    <!-- Brand Hero Panel -->
    <aside class="auth-aside">
        <div class="auth-aside-accent"></div>
        <div class="auth-aside-inner">
            <div class="auth-brand">
                <div class="sidebar-brand-mark" style="width:46px; height:46px; font-size:1.2rem;">
                    <?php if (!empty($settings['company_logo'])): ?>
                        <img src="<?= htmlspecialchars($settings['company_logo']) ?>" alt="YBT logo">
                    <?php else: ?>
                        <span>Y</span>
                    <?php endif; ?>
                </div>
                <div>
                    <div class="auth-brand-name">YBT Procurement</div>
                    <div class="auth-brand-sub">Trade &amp; Invoicing Desk</div>
                </div>
            </div>

            <div class="auth-hero-copy">
                <h1>Cross-border sourcing, billed with precision.</h1>
                <p>Manage China-to-Nigeria procurement orders, dual-currency CNY &harr; NGN invoices, client directories, and branded PDF exports in one workspace.</p>
            </div>

            <div class="auth-fx-banner">
                <div class="auth-fx-label">
                    <span>Active FX Corridor</span>
                    <span class="sidebar-fx-dot"></span>
                </div>
                <div class="auth-fx-value">¥1.00 = ₦<?= number_format((float)$settings['exchange_rate'], 2) ?></div>
                <div class="auth-fx-fee"><?= number_format((float)$settings['procurement_rate'], 2) ?>% standard procurement service fee</div>
            </div>

            <div class="auth-features">
                <div class="auth-feature-item">
                    <i class="fas fa-receipt"></i>
                    <span>Live dual-currency invoice ledger</span>
                </div>
                <div class="auth-feature-item">
                    <i class="fas fa-file-pdf"></i>
                    <span>Executive landscape PDF invoices</span>
                </div>
                <div class="auth-feature-item">
                    <i class="fas fa-shield-halved"></i>
                    <span>Role-based team account access</span>
                </div>
            </div>
        </div>
    </aside>

    <!-- Sign-In Form Panel -->
    <main class="auth-main">
        <div class="auth-card animate-in">
            <div class="auth-card-header">
                <h2>Sign in to your account</h2>
                <p>Enter your credentials to access the procurement desk.</p>
            </div>

            <?php if ($logged_out): ?>
                <div class="alert alert-success mb-3" role="alert">
                    <i class="fas fa-circle-check"></i>
                    <span>You have been signed out safely.</span>
                </div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger mb-3" role="alert">
                    <i class="fas fa-circle-exclamation"></i>
                    <span><?= htmlspecialchars($error) ?></span>
                </div>
            <?php endif; ?>

            <form method="POST" autocomplete="on">
                <div class="mb-3">
                    <label class="form-label" for="loginIdentifier">Username or email</label>
                    <div class="auth-input-wrap">
                        <i class="fas fa-user"></i>
                        <input type="text"
                               id="loginIdentifier"
                               name="identifier"
                               class="form-control form-control-lg"
                               placeholder="admin or you@company.com"
                               value="<?= htmlspecialchars($identifier_value) ?>"
                               required
                               autofocus>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label" for="loginPassword">Password</label>
                    <div class="auth-input-wrap has-toggle">
                        <i class="fas fa-lock"></i>
                        <input type="password"
                               id="loginPassword"
                               name="password"
                               class="form-control form-control-lg"
                               placeholder="Enter your password"
                               required>
                        <button type="button" class="password-toggle" id="togglePassword" aria-label="Show or hide password">
                            <i class="fas fa-eye"></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary btn-lg w-100">
                    <i class="fas fa-right-to-bracket"></i>
                    <span>Sign in</span>
                </button>
            </form>

            <div class="auth-footer-note">
                YBT Procurement &middot; Protected workspace
            </div>
        </div>
    </main>
</div>

<script>
(function() {
    const toggle = document.getElementById('togglePassword');
    const input = document.getElementById('loginPassword');
    if (toggle && input) {
        toggle.addEventListener('click', function() {
            const isHidden = input.type === 'password';
            input.type = isHidden ? 'text' : 'password';
            const icon = this.querySelector('i');
            if (icon) {
                icon.className = isHidden ? 'fas fa-eye-slash' : 'fas fa-eye';
            }
        });
    }
})();
</script>
</body>
</html>
