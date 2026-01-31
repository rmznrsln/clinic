<?php
/**
 * Yetkili Cihazlar Yönetimi
 * Sadece admin erişimi
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();
requireRole('admin');

$db = Database::getInstance();
$user = getCurrentUser();

$message = null;
$messageType = 'success';

// Form işlemleri
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $deviceId = (int) ($_POST['device_id'] ?? 0);

    if ($action === 'approve' && $deviceId > 0) {
        approveDevice($deviceId, $user['id'], $db);
        $message = 'Cihaz onaylandı.';
    } elseif ($action === 'reject' && $deviceId > 0) {
        rejectDevice($deviceId, $user['id'], $db);
        $message = 'Cihaz reddedildi.';
        $messageType = 'warning';
    } elseif ($action === 'delete' && $deviceId > 0) {
        $db->query("DELETE FROM authorized_devices WHERE id = ?", [$deviceId]);
        $message = 'Cihaz silindi.';
    }
}

// Tüm cihazları getir
$filter = $_GET['filter'] ?? 'all';
$sql = "SELECT ad.*, approver.full_name as approved_by_name
        FROM authorized_devices ad
        LEFT JOIN users approver ON ad.approved_by = approver.id";

if ($filter === 'pending') {
    $sql .= " WHERE ad.status = 'pending'";
} elseif ($filter === 'approved') {
    $sql .= " WHERE ad.status = 'approved'";
} elseif ($filter === 'rejected') {
    $sql .= " WHERE ad.status = 'rejected'";
}

$sql .= " ORDER BY 
    CASE ad.status 
        WHEN 'pending' THEN 1 
        WHEN 'approved' THEN 2 
        WHEN 'rejected' THEN 3 
    END, 
    ad.created_at DESC";

$devices = $db->fetchAll($sql);

// İstatistikler
$stats = $db->fetch("
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected
    FROM authorized_devices
");
?>
<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Yetkili Cihazlar - Klinik Yönetim</title>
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
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 20px;
        }

        .sidebar-header h2 {
            font-size: 18px;
            margin: 10px 0 0;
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
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
            position: relative;
        }

        .sidebar-menu li a:hover,
        .sidebar-menu li a.active {
            background: rgba(255, 255, 255, 0.1);
            color: white;
            border-left-color: var(--secondary-color);
        }

        .sidebar-menu li a .badge {
            position: absolute;
            right: 15px;
            animation: pulse 2s infinite;
        }

        @keyframes pulse {

            0%,
            100% {
                transform: scale(1);
            }

            50% {
                transform: scale(1.1);
            }
        }

        .main-content {
            margin-left: var(--sidebar-width);
            padding: 30px;
        }

        .page-header h1 {
            font-size: 28px;
            color: var(--primary-color);
            margin: 0 0 30px;
        }

        .stats-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }

        .stat-item {
            padding: 16px;
            background: #f8f9fa;
            border-radius: 10px;
            text-align: center;
        }

        .stat-item h3 {
            font-size: 32px;
            margin: 0;
            color: var(--primary-color);
        }

        .stat-item p {
            margin: 5px 0 0;
            color: #666;
            font-size: 14px;
        }

        .devices-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
        }

        .devices-card h4 {
            color: var(--primary-color);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--secondary-color);
        }

        .filter-tabs {
            margin-bottom: 20px;
        }

        .filter-tabs a {
            padding: 8px 16px;
            text-decoration: none;
            color: #666;
            border-bottom: 2px solid transparent;
            transition: all 0.3s;
        }

        .filter-tabs a.active {
            color: var(--secondary-color);
            border-bottom-color: var(--secondary-color);
        }

        .device-item {
            padding: 16px;
            border: 1px solid #e0e0e0;
            border-radius: 10px;
            margin-bottom: 12px;
            transition: all 0.3s;
        }

        .device-item:hover {
            box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
        }

        .device-item.pending {
            border-left: 4px solid #ffc107;
            background: #fff9e6;
        }

        .device-item.approved {
            border-left: 4px solid #28a745;
        }

        .device-item.rejected {
            border-left: 4px solid #dc3545;
            opacity: 0.7;
        }

        .device-info {
            font-size: 12px;
            color: #666;
            margin-top: 8px;
        }

        .btn-sm {
            padding: 4px 12px;
            font-size: 12px;
        }

        /* Responsive styles handled by admin.css */
    </style>
    <link href="../assets/css/admin.css" rel="stylesheet">
</head>

<body>
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/logo-white.png" alt="Op. Dr. Feridun Elmas"
                style="max-width: 200px; height: auto; margin-bottom: 10px;">
        </div>

        <ul class="sidebar-menu">
            <li>
                <a href="index.php">
                    <i class="fas fa-home"></i>
                    <span>Panel</span>
                </a>
            </li>
            <li>
                <a href="patients.php">
                    <i class="fas fa-users"></i>
                    <span>Tüm Hastalar</span>
                </a>
            </li>
            <?php if ($user['role'] === 'doctor'): ?>
                <li>
                    <a href="balance.php">
                        <i class="fas fa-balance-scale"></i>
                        <span>Bilanço</span>
                    </a>
                </li>
            <?php endif; ?>
            <li>
                <a href="reports.php">
                    <i class="fas fa-chart-bar"></i>
                    <span>Raporlar</span>
                </a>
            </li>
            <?php if ($user['role'] === 'admin'): ?>
                <li>
                    <a href="users.php">
                        <i class="fas fa-user-cog"></i>
                        <span>Kullanıcılar</span>
                    </a>
                </li>
                <li>
                    <a href="authorized_devices.php" class="active">
                        <i class="fas fa-shield-alt"></i>
                        <span>Yetkili Cihazlar</span>
                        <?php if ($stats['pending'] > 0): ?>
                            <span class="badge bg-warning">
                                <?= $stats['pending'] ?>
                            </span>
                        <?php endif; ?>
                    </a>
                </li>
            <?php endif; ?>
            <li>
                <a href="settings.php">
                    <i class="fas fa-cog"></i>
                    <span>Ayarlar</span>
                </a>
            </li>
            <li>
                <a href="logout.php">
                    <i class="fas fa-sign-out-alt"></i>
                    <span>Çıkış</span>
                </a>
            </li>
        </ul>
    </aside>

    <!-- Main Content -->
    <main class="main-content">
        <div class="page-header">
            <h1><i class="fas fa-shield-alt"></i> Yetkili Cihazlar</h1>
        </div>

        <?php if ($message): ?>
            <div class="alert alert-<?= $messageType ?> alert-dismissible fade show">
                <i class="fas fa-check-circle"></i>
                <?= $message ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- İstatistikler -->
        <div class="stats-card">
            <div class="stats-grid">
                <div class="stat-item">
                    <h3>
                        <?= $stats['total'] ?>
                    </h3>
                    <p>Toplam Cihaz</p>
                </div>
                <div class="stat-item" style="background: #fff9e6;">
                    <h3 style="color: #ffc107;">
                        <?= $stats['pending'] ?>
                    </h3>
                    <p>Onay Bekliyor</p>
                </div>
                <div class="stat-item" style="background: #d4edda;">
                    <h3 style="color: #28a745;">
                        <?= $stats['approved'] ?>
                    </h3>
                    <p>Onaylı</p>
                </div>
                <div class="stat-item" style="background: #f8d7da;">
                    <h3 style="color: #dc3545;">
                        <?= $stats['rejected'] ?>
                    </h3>
                    <p>Reddedildi</p>
                </div>
            </div>
        </div>

        <!-- Filtreler -->
        <div class="devices-card">
            <div class="filter-tabs">
                <a href="?filter=all" class="<?= $filter === 'all' ? 'active' : '' ?>">
                    <i class="fas fa-list"></i> Tümü (
                    <?= $stats['total'] ?>)
                </a> |
                <a href="?filter=pending" class="<?= $filter === 'pending' ? 'active' : '' ?>">
                    <i class="fas fa-clock"></i> Bekleyenler (
                    <?= $stats['pending'] ?>)
                </a> |
                <a href="?filter=approved" class="<?= $filter === 'approved' ? 'active' : '' ?>">
                    <i class="fas fa-check"></i> Onaylı (
                    <?= $stats['approved'] ?>)
                </a> |
                <a href="?filter=rejected" class="<?= $filter === 'rejected' ? 'active' : '' ?>">
                    <i class="fas fa-times"></i> Reddedildi (
                    <?= $stats['rejected'] ?>)
                </a>
            </div>

            <h4><i class="fas fa-laptop"></i> Cihaz Listesi</h4>

            <?php if (empty($devices)): ?>
                <p class="text-muted">Henüz hiç cihaz kaydı bulunmuyor.</p>
            <?php else: ?>
                <?php foreach ($devices as $device): ?>
                    <?php
                    $deviceInfo = json_decode($device['device_info'], true);
                    $statusLabels = [
                        'pending' => '<span class="badge bg-warning text-dark">Onay Bekliyor</span>',
                        'approved' => '<span class="badge bg-success">Onaylı</span>',
                        'rejected' => '<span class="badge bg-danger">Reddedildi</span>'
                    ];
                    ?>
                    <div class="device-item <?= $device['status'] ?>">
                        <div class="d-flex justify-content-between align-items-start">
                            <div class="flex-grow-1">
                                <h6 class="mb-1">
                                    <strong>
                                        <?= htmlspecialchars($device['device_name']) ?>
                                    </strong>
                                    <?= $statusLabels[$device['status']] ?>
                                </h6>
                                <div class="device-info">
                                    <div
                                        style="background: #f0f0f0; padding: 8px; border-radius: 5px; margin-bottom: 8px; font-family: monospace; font-size: 11px; word-break: break-all;">
                                        <strong><i class="fas fa-fingerprint"></i> Cihaz Kimliği:</strong><br>
                                        <?= htmlspecialchars($device['device_fingerprint']) ?>
                                    </div>
                                    <div><i class="fas fa-desktop"></i>
                                        <?= htmlspecialchars($deviceInfo['user_agent'] ?? 'Bilinmiyor') ?>
                                    </div>
                                    <div><i class="fas fa-network-wired"></i> IP:
                                        <?= htmlspecialchars($deviceInfo['ip'] ?? 'Bilinmiyor') ?>
                                    </div>
                                    <div><i class="fas fa-clock"></i> Kayıt:
                                        <?= formatDateTime($device['created_at']) ?>
                                    </div>
                                    <?php if ($device['last_used_at']): ?>
                                        <div><i class="fas fa-history"></i> Son Kullanım:
                                            <?= formatDateTime($device['last_used_at']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if ($device['approved_at']): ?>
                                        <div><i class="fas fa-check-circle"></i> Onaylayan:
                                            <?= htmlspecialchars($device['approved_by_name']) ?> -
                                            <?= formatDateTime($device['approved_at']) ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="btn-group-vertical">
                                <?php if ($device['status'] === 'pending'): ?>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="device_id" value="<?= $device['id'] ?>">
                                        <button type="submit" class="btn btn-success btn-sm" title="Onayla">
                                            <i class="fas fa-check"></i> Onayla
                                        </button>
                                    </form>
                                    <form method="POST" style="display:inline;">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="device_id" value="<?= $device['id'] ?>">
                                        <button type="submit" class="btn btn-warning btn-sm" title="Reddet">
                                            <i class="fas fa-ban"></i> Reddet
                                        </button>
                                    </form>
                                <?php endif; ?>
                                <form method="POST" style="display:inline;"
                                    onsubmit="return confirm('Bu cihazı silmek istediğinize emin misiniz?')">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="device_id" value="<?= $device['id'] ?>">
                                    <button type="submit" class="btn btn-danger btn-sm" title="Sil">
                                        <i class="fas fa-trash"></i> Sil
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>

</html>