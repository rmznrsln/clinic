<?php
/**
 * Kullanıcı Yönetimi (Sadece Admin)
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();
requireRole('admin'); // Sadece admin erişebilir

$db = Database::getInstance();
$user = getCurrentUser();

$message = null;
$messageType = 'success';

// İşlemler
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'add':
            $username = sanitize($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $fullName = sanitize($_POST['full_name'] ?? '');
            $role = $_POST['role'] ?? 'nurse';

            if (empty($username) || empty($password) || empty($fullName)) {
                $message = 'Tüm alanları doldurun.';
                $messageType = 'danger';
            } else {
                // Kullanıcı adı kontrolü
                $exists = $db->fetch("SELECT id FROM users WHERE username = ?", [$username]);
                if ($exists) {
                    $message = 'Bu kullanıcı adı zaten kullanılıyor.';
                    $messageType = 'danger';
                } else {
                    $db->insert('users', [
                        'username' => $username,
                        'password' => password_hash($password, PASSWORD_DEFAULT),
                        'full_name' => $fullName,
                        'role' => $role,
                        'is_active' => 1
                    ]);
                    $message = 'Kullanıcı başarıyla eklendi.';
                }
            }
            break;

        case 'delete':
            $userId = (int)($_POST['user_id'] ?? 0);
            if ($userId > 0 && $userId !== $user['id']) {
                $db->delete('users', 'id = ?', [$userId]);
                $message = 'Kullanıcı silindi.';
            } else {
                $message = 'Kendinizi silemezsiniz.';
                $messageType = 'danger';
            }
            break;

        case 'toggle':
            $userId = (int)($_POST['user_id'] ?? 0);
            if ($userId > 0 && $userId !== $user['id']) {
                $currentUser = $db->fetch("SELECT is_active FROM users WHERE id = ?", [$userId]);
                $newStatus = $currentUser['is_active'] ? 0 : 1;
                $db->update('users', ['is_active' => $newStatus], 'id = ?', [$userId]);
                $message = $newStatus ? 'Kullanıcı aktifleştirildi.' : 'Kullanıcı pasifleştirildi.';
            }
            break;

        case 'reset_password':
            $userId = (int)($_POST['user_id'] ?? 0);
            $newPassword = $_POST['new_password'] ?? '';
            if ($userId > 0 && !empty($newPassword)) {
                $db->update('users', [
                    'password' => password_hash($newPassword, PASSWORD_DEFAULT)
                ], 'id = ?', [$userId]);
                $message = 'Şifre sıfırlandı.';
            }
            break;
    }
}

// Kullanıcıları getir
$users = $db->fetchAll("SELECT * FROM users ORDER BY role, full_name");
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kullanıcı Yönetimi - Klinik</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        :root {
            --primary-color: #0e3055;
            --secondary-color: #65bdc2;
            --sidebar-width: 260px;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f4f6f9;
            margin: 0;
        }

        .sidebar {
            position: fixed;
            left: 0;
            top: 0;
            width: var(--sidebar-width);
            height: 100vh;
            background: linear-gradient(180deg, var(--primary-color) 0%, #1a4a7a 100%);
            color: white;
            padding: 20px 0;
            z-index: 1000;
        }

        .sidebar-header {
            padding: 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
            margin-bottom: 20px;
        }

        .sidebar-header h2 {
            font-size: 18px;
            margin: 10px 0 0;
        }

        .sidebar-header small {
            opacity: 0.7;
            font-size: 12px;
        }

        .currency-rates {
            display: flex;
            justify-content: center;
            gap: 12px;
            margin-top: 12px;
            padding: 8px;
            background: rgba(255,255,255,0.1);
            border-radius: 8px;
        }

        .currency-rates .rate {
            font-size: 12px;
            color: rgba(255,255,255,0.9);
            display: flex;
            align-items: center;
            gap: 4px;
        }

        .currency-rates .rate i {
            color: var(--secondary-color);
            font-size: 10px;
        }

        .sidebar-menu {
            list-style: none;
            padding: 0;
            margin: 0;
        }

        .sidebar-menu li a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 14px 24px;
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .sidebar-menu li a:hover,
        .sidebar-menu li a.active {
            background: rgba(255,255,255,0.1);
            color: white;
            border-left-color: var(--secondary-color);
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 30px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .page-header h1 {
            font-size: 28px;
            color: var(--primary-color);
            margin: 0;
        }

        .card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }

        .card-header {
            background: var(--primary-color);
            color: white;
            border-radius: 16px 16px 0 0 !important;
            padding: 16px 24px;
        }

        .table th {
            background: #f8f9fa;
            font-weight: 600;
        }

        .badge-admin { background: #dc3545; }
        .badge-doctor { background: #007bff; }
        .badge-nurse { background: #28a745; }

        .btn-action {
            padding: 6px 12px;
            border-radius: 8px;
            font-size: 13px;
        }

        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            padding: 10px 14px;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 3px rgba(101, 189, 194, 0.2);
        }

        @media (max-width: 992px) {
            .sidebar { width: 70px; }
            .sidebar-header h2, .sidebar-menu li a span { display: none; }
            .main-content { margin-left: 70px; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <i class="fas fa-clinic-medical fa-2x"></i>
            <h2>Klinik Yönetim</h2>
            <small>Dr. Feridun Elmas</small>
            
            <?php $rates = getTCMBRates(); ?>
            <?php if ($rates['USD'] > 0 || $rates['EUR'] > 0): ?>
            <div class="currency-rates">
                <?php if ($rates['USD'] > 0): ?>
                <span class="rate"><i class="fas fa-dollar-sign"></i> <?= number_format($rates['USD'], 2, ',', '.') ?></span>
                <?php endif; ?>
                <?php if ($rates['EUR'] > 0): ?>
                <span class="rate"><i class="fas fa-euro-sign"></i> <?= number_format($rates['EUR'], 2, ',', '.') ?></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>

        <ul class="sidebar-menu">
            <li><a href="index.php"><i class="fas fa-home"></i><span>Panel</span></a></li>
            <li><a href="patients.php"><i class="fas fa-users"></i><span>Tüm Hastalar</span></a></li>
            <li><a href="reports.php"><i class="fas fa-chart-bar"></i><span>Raporlar</span></a></li>
            <li><a href="users.php" class="active"><i class="fas fa-user-cog"></i><span>Kullanıcılar</span></a></li>
            <li><a href="settings.php"><i class="fas fa-cog"></i><span>Ayarlar</span></a></li>
            <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i><span>Çıkış</span></a></li>
        </ul>
    </aside>

    <main class="main-content">
        <div class="page-header">
            <h1><i class="fas fa-user-cog"></i> Kullanıcı Yönetimi</h1>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                <i class="fas fa-plus"></i> Yeni Kullanıcı
            </button>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show">
            <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header">
                <i class="fas fa-users"></i> Kullanıcı Listesi
            </div>
            <div class="card-body">
                <table class="table table-hover">
                    <thead>
                        <tr>
                            <th>Kullanıcı Adı</th>
                            <th>Ad Soyad</th>
                            <th>Rol</th>
                            <th>Durum</th>
                            <th>İşlemler</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($users as $u): ?>
                        <tr>
                            <td><strong><?= htmlspecialchars($u['username']) ?></strong></td>
                            <td><?= htmlspecialchars($u['full_name']) ?></td>
                            <td>
                                <?php
                                $roleLabels = ['admin' => 'Admin', 'doctor' => 'Doktor', 'nurse' => 'Hemşire'];
                                $roleClass = ['admin' => 'badge-admin', 'doctor' => 'badge-doctor', 'nurse' => 'badge-nurse'];
                                ?>
                                <span class="badge <?= $roleClass[$u['role']] ?? 'bg-secondary' ?>">
                                    <?= $roleLabels[$u['role']] ?? $u['role'] ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($u['is_active']): ?>
                                <span class="badge bg-success">Aktif</span>
                                <?php else: ?>
                                <span class="badge bg-secondary">Pasif</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($u['id'] !== $user['id']): ?>
                                <form method="POST" style="display:inline;">
                                    <input type="hidden" name="action" value="toggle">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-warning btn-action">
                                        <i class="fas fa-power-off"></i>
                                    </button>
                                </form>

                                <button class="btn btn-sm btn-outline-info btn-action" onclick="resetPassword(<?= $u['id'] ?>, '<?= htmlspecialchars($u['username']) ?>')">
                                    <i class="fas fa-key"></i>
                                </button>

                                <form method="POST" style="display:inline;" onsubmit="return confirm('Bu kullanıcıyı silmek istediğinize emin misiniz?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="user_id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger btn-action">
                                        <i class="fas fa-trash"></i>
                                    </button>
                                </form>
                                <?php else: ?>
                                <span class="text-muted">Mevcut kullanıcı</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="card mt-4">
            <div class="card-header">
                <i class="fas fa-info-circle"></i> Rol Yetkileri
            </div>
            <div class="card-body">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Yetki</th>
                            <th>Admin</th>
                            <th>Doktor</th>
                            <th>Hemşire</th>
                            <th>Hasta Sorumlusu</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr>
                            <td>Hasta listesi görüntüleme</td>
                            <td><i class="fas fa-check text-success"></i> Tümü</td>
                            <td><i class="fas fa-check text-success"></i> Tümü</td>
                            <td><i class="fas fa-check text-success"></i> Tümü</td>
                            <td><i class="fas fa-check text-warning"></i> Sadece atanan</td>
                        </tr>
                        <tr>
                            <td>Hasta detayı görüntüleme</td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-warning"></i> Sadece atanan</td>
                        </tr>
                        <tr>
                            <td>Tedavi türü değiştirme</td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                        </tr>
                        <tr>
                            <td>Doktor notları düzenleme</td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                        </tr>
                        <tr>
                            <td>Hemşire notları düzenleme</td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                        </tr>
                        <tr>
                            <td>Teşhis ve fiyat belirleme</td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                        </tr>
                        <tr>
                            <td>Raporları görüntüleme</td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                        </tr>
                        <tr>
                            <td>Kullanıcı yönetimi</td>
                            <td><i class="fas fa-check text-success"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                            <td><i class="fas fa-times text-danger"></i></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </main>

    <!-- Add User Modal -->
    <div class="modal fade" id="addUserModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="action" value="add">
                    <div class="modal-header">
                        <h5 class="modal-title">Yeni Kullanıcı Ekle</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Kullanıcı Adı</label>
                            <input type="text" name="username" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Şifre</label>
                            <input type="password" name="password" class="form-control" required minlength="6">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Ad Soyad</label>
                            <input type="text" name="full_name" class="form-control" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Rol</label>
                            <select name="role" class="form-select" required>
                                <option value="hasta_sorumlusu">Hasta Sorumlusu</option>
                                <option value="nurse">Hemşire</option>
                                <option value="doctor">Doktor</option>
                                <option value="admin">Admin</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" class="btn btn-primary">Ekle</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Reset Password Modal -->
    <div class="modal fade" id="resetPasswordModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <form method="POST">
                    <input type="hidden" name="action" value="reset_password">
                    <input type="hidden" name="user_id" id="resetUserId">
                    <div class="modal-header">
                        <h5 class="modal-title">Şifre Sıfırla - <span id="resetUsername"></span></h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label class="form-label">Yeni Şifre</label>
                            <input type="password" name="new_password" class="form-control" required minlength="6">
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">İptal</button>
                        <button type="submit" class="btn btn-primary">Şifreyi Sıfırla</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function resetPassword(userId, username) {
            document.getElementById('resetUserId').value = userId;
            document.getElementById('resetUsername').textContent = username;
            new bootstrap.Modal(document.getElementById('resetPasswordModal')).show();
        }
    </script>
</body>
</html>
