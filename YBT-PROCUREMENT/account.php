<?php
require_once 'config.php';
requireAuth();

$user = currentUser();
$success = '';
$error = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'update_profile') {
        $full_name = trim($_POST['full_name'] ?? '');
        $username = trim($_POST['username'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if ($full_name === '' || $username === '' || $email === '') {
            $error = 'Full name, username, and email are required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address.';
        } else {
            try {
                $stmt = $pdo->prepare("UPDATE users SET full_name = ?, username = ?, email = ? WHERE id = ?");
                $stmt->execute([$full_name, $username, $email, (int)$user['id']]);
                $success = 'Profile updated successfully.';
                // Refresh user data
                $stmt = $pdo->prepare("SELECT id, full_name, username, email, role, created_at FROM users WHERE id = ?");
                $stmt->execute([(int)$user['id']]);
                $user = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (PDOException $e) {
                $error = 'That username or email is already in use by another account.';
            }
        }
    } elseif ($action === 'change_password') {
        $current_pw = $_POST['current_password'] ?? '';
        $new_pw = $_POST['new_password'] ?? '';
        $confirm_pw = $_POST['confirm_password'] ?? '';

        $stmt = $pdo->prepare("SELECT password_hash FROM users WHERE id = ?");
        $stmt->execute([(int)$user['id']]);
        $hash = $stmt->fetchColumn();

        if (!$hash || !password_verify($current_pw, $hash)) {
            $error = 'Your current password is incorrect.';
        } elseif (strlen($new_pw) < 8) {
            $error = 'New password must be at least 8 characters long.';
        } elseif ($new_pw !== $confirm_pw) {
            $error = 'New password and confirmation do not match.';
        } else {
            $stmt = $pdo->prepare("UPDATE users SET password_hash = ? WHERE id = ?");
            $stmt->execute([password_hash($new_pw, PASSWORD_DEFAULT), (int)$user['id']]);
            $success = 'Password updated successfully.';
        }
    } elseif ($action === 'add_user' && isAdmin()) {
        $full_name = trim($_POST['new_full_name'] ?? '');
        $username = trim($_POST['new_username'] ?? '');
        $email = trim($_POST['new_email'] ?? '');
        $password = $_POST['new_password'] ?? '';
        $role = ($_POST['new_role'] ?? 'staff') === 'admin' ? 'admin' : 'staff';

        if ($full_name === '' || $username === '' || $email === '' || $password === '') {
            $error = 'All fields are required to create a team account.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = 'Enter a valid email address for the new account.';
        } elseif (strlen($password) < 8) {
            $error = 'The new account password must be at least 8 characters long.';
        } else {
            try {
                $stmt = $pdo->prepare("INSERT INTO users (full_name, username, email, password_hash, role) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$full_name, $username, $email, password_hash($password, PASSWORD_DEFAULT), $role]);
                $success = "Account created for {$full_name}.";
            } catch (PDOException $e) {
                $error = 'A user with that username or email already exists.';
            }
        }
    }
}

if (isset($_GET['delete_user']) && isAdmin()) {
    $delete_id = (int)$_GET['delete_user'];
    if ($delete_id === (int)$user['id']) {
        $error = 'You cannot delete the account you are currently signed in with.';
    } else {
        $stmt = $pdo->prepare("DELETE FROM users WHERE id = ?");
        $stmt->execute([$delete_id]);
        $success = 'Team account removed.';
    }
}

$all_users = [];
if (isAdmin()) {
    $all_users = $pdo->query("SELECT id, full_name, username, email, role, created_at FROM users ORDER BY created_at ASC")->fetchAll(PDO::FETCH_ASSOC);
}

$page_title = 'Account';
$page_subtitle = 'Manage your profile, password, and team access';
$header_action_html = '<a href="logout.php" class="btn btn-outline-danger btn-sm"><i class="fas fa-right-from-bracket"></i><span>Sign out</span></a>';
require_once 'includes/header.php';
?>

<?php if ($success !== ''): ?>
    <div class="alert alert-success alert-dismissible fade show mb-4" role="alert">
        <i class="fas fa-circle-check"></i>
        <span><?= htmlspecialchars($success) ?></span>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<?php if ($error !== ''): ?>
    <div class="alert alert-danger alert-dismissible fade show mb-4" role="alert">
        <i class="fas fa-circle-exclamation"></i>
        <span><?= htmlspecialchars($error) ?></span>
        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
    </div>
<?php endif; ?>

<div class="row g-4 align-items-start mb-4">
    <!-- Profile Details Card -->
    <div class="col-lg-6">
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title"><i class="fas fa-id-card"></i> Profile details</h2>
                <span class="role-pill role-<?= htmlspecialchars($user['role']) ?>"><?= ucfirst($user['role']) ?></span>
            </div>
            <div class="panel-body">
                <div class="d-flex align-items-center gap-3 pb-3 mb-3" style="border-bottom:1px solid var(--border);">
                    <div class="avatar-circle" style="width:48px; height:48px; font-size:1rem;">
                        <?= htmlspecialchars(userInitials($user['full_name'])) ?>
                    </div>
                    <div>
                        <div class="fw-bold" style="font-size:1rem; color:var(--ink);"><?= htmlspecialchars($user['full_name']) ?></div>
                        <div style="font-size:0.82rem; color:var(--ink-muted);">
                            @<?= htmlspecialchars($user['username']) ?> &middot; Member since <?= date('M Y', strtotime($user['created_at'])) ?>
                        </div>
                    </div>
                </div>

                <form method="POST">
                    <input type="hidden" name="action" value="update_profile">
                    <div class="mb-3">
                        <label class="form-label" for="profileFullName">Full name</label>
                        <input type="text" id="profileFullName" name="full_name" class="form-control"
                               value="<?= htmlspecialchars($user['full_name']) ?>" required>
                    </div>
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <label class="form-label" for="profileUsername">Username</label>
                            <input type="text" id="profileUsername" name="username" class="form-control font-mono"
                                   value="<?= htmlspecialchars($user['username']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="profileEmail">Email address</label>
                            <input type="email" id="profileEmail" name="email" class="form-control"
                                   value="<?= htmlspecialchars($user['email']) ?>" required>
                        </div>
                    </div>
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-check"></i> Save profile
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Security / Change Password Card -->
    <div class="col-lg-6">
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title"><i class="fas fa-lock"></i> Change password</h2>
            </div>
            <div class="panel-body">
                <form method="POST">
                    <input type="hidden" name="action" value="change_password">
                    <div class="mb-3">
                        <label class="form-label" for="currentPassword">Current password</label>
                        <input type="password" id="currentPassword" name="current_password" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="newPassword">New password</label>
                        <input type="password" id="newPassword" name="new_password" class="form-control" minlength="8" required>
                        <div class="form-text">Use at least 8 characters.</div>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="confirmPassword">Confirm new password</label>
                        <input type="password" id="confirmPassword" name="confirm_password" class="form-control" minlength="8" required>
                    </div>
                    <button type="submit" class="btn btn-soft">
                        <i class="fas fa-key"></i> Update password
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<?php if (isAdmin()): ?>
<!-- Team Accounts (Admin Only) -->
<div class="row g-4 align-items-start">
    <div class="col-lg-4">
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title"><i class="fas fa-user-plus"></i> Add team member</h2>
            </div>
            <div class="panel-body">
                <form method="POST">
                    <input type="hidden" name="action" value="add_user">
                    <div class="mb-3">
                        <label class="form-label" for="newFullName">Full name</label>
                        <input type="text" id="newFullName" name="new_full_name" class="form-control" placeholder="e.g. Chidi Okafor" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="newUsername">Username</label>
                        <input type="text" id="newUsername" name="new_username" class="form-control font-mono" placeholder="chidi" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="newEmail">Email address</label>
                        <input type="email" id="newEmail" name="new_email" class="form-control" placeholder="chidi@company.com" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="newAccountPassword">Temporary password</label>
                        <input type="password" id="newAccountPassword" name="new_password" class="form-control" minlength="8" placeholder="Min. 8 characters" required>
                    </div>
                    <div class="mb-4">
                        <label class="form-label" for="newRole">Role</label>
                        <select id="newRole" name="new_role" class="form-select">
                            <option value="staff">Staff</option>
                            <option value="admin">Admin</option>
                        </select>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">
                        <i class="fas fa-plus"></i> Create account
                    </button>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="panel">
            <div class="panel-header">
                <h2 class="panel-title">
                    <i class="fas fa-users-gear"></i> Team accounts
                    <span class="badge rounded-pill" style="background:var(--jade-tint); color:var(--jade-deep); font-size:0.75rem; font-weight:700;">
                        <?= count($all_users) ?>
                    </span>
                </h2>
            </div>
            <div class="table-responsive">
                <table class="table-modern">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Username</th>
                            <th>Role</th>
                            <th>Created</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($all_users as $member):
                            $isSelf = (int)$member['id'] === (int)$user['id'];
                        ?>
                        <tr>
                            <td>
                                <div class="client-cell">
                                    <span class="avatar-circle <?= $member['role'] === 'admin' ? 'brass' : '' ?>">
                                        <?= htmlspecialchars(userInitials($member['full_name'])) ?>
                                    </span>
                                    <div>
                                        <div class="fw-semibold" style="color:var(--ink);">
                                            <?= htmlspecialchars($member['full_name']) ?>
                                            <?php if ($isSelf): ?>
                                                <span style="font-size:0.72rem; color:var(--ink-muted); font-weight:500;">(You)</span>
                                            <?php endif; ?>
                                        </div>
                                        <div style="font-size:0.78rem; color:var(--ink-muted);"><?= htmlspecialchars($member['email']) ?></div>
                                    </div>
                                </div>
                            </td>
                            <td class="font-mono" style="font-size:0.84rem;"><?= htmlspecialchars($member['username']) ?></td>
                            <td>
                                <span class="role-pill role-<?= htmlspecialchars($member['role']) ?>"><?= ucfirst($member['role']) ?></span>
                            </td>
                            <td style="color:var(--ink-muted); white-space:nowrap; font-size:0.84rem;">
                                <?= date('M d, Y', strtotime($member['created_at'])) ?>
                            </td>
                            <td class="text-end">
                                <?php if (!$isSelf): ?>
                                    <a href="account.php?delete_user=<?= (int)$member['id'] ?>"
                                       class="btn btn-outline-danger btn-sm btn-icon"
                                       title="Remove account"
                                       aria-label="Remove account"
                                       onclick="return confirm('Remove this team account? They will no longer be able to sign in.')">
                                        <i class="fas fa-trash-can"></i>
                                    </a>
                                <?php else: ?>
                                    <span style="font-size:0.76rem; color:var(--ink-muted);">Active</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require_once 'includes/footer.php'; ?>
