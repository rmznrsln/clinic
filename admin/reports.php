<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

/**
 * Raporlar ve İstatistikler Sayfası
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();

$db = Database::getInstance();
$user = getCurrentUser();

// Hasta sorumlusu raporlara erişemez
if ($user['role'] === 'hasta_sorumlusu') {
    setFlash('danger', 'Raporlar sayfasına erişim yetkiniz bulunmamaktadır.');
    redirect('index.php');
}

// Tarih filtresi
$startDate = $_GET['start_date'] ?? date('Y-m-01'); // Ayın başı
$endDate = $_GET['end_date'] ?? date('Y-m-d'); // Bugün

// Genel İstatistikler
$generalStats = $db->fetch("
    SELECT
        COUNT(*) as total_patients,
        SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male_count,
        SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female_count,
        SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_count,
        SUM(CASE WHEN status = 'waiting' THEN 1 ELSE 0 END) as waiting_count,
        SUM(CASE WHEN status = 'in_treatment' THEN 1 ELSE 0 END) as treatment_count
    FROM patients
    WHERE DATE(created_at) BETWEEN ? AND ?
", [$startDate, $endDate]);

// Uyruk bazlı istatistikler
$nationalityStats = $db->fetchAll("
    SELECT
        COALESCE(NULLIF(nationality, ''), 'Belirtilmemiş') as nationality,
        COUNT(*) as count
    FROM patients
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY nationality
    ORDER BY count DESC
    LIMIT 10
", [$startDate, $endDate]);

// Döviz kurlarını al
$rates = getTCMBRates();
$usdRate = $rates['USD'] > 0 ? $rates['USD'] : 1;
$eurRate = $rates['EUR'] > 0 ? $rates['EUR'] : 1;

// Tedavi türü bazlı istatistikler (tüm para birimleri TL'ye çevrilerek)
$treatmentStats = $db->fetchAll("
    SELECT
        COALESCE(NULLIF(t.treatment_type, ''), 'Belirtilmemiş') as treatment_type,
        COUNT(*) as count,
        SUM(
            CASE 
                WHEN t.currency = 'USD' THEN t.price * ?
                WHEN t.currency = 'EUR' THEN t.price * ?
                ELSE t.price 
            END
        ) as total_revenue,
        AVG(
            CASE 
                WHEN t.currency = 'USD' THEN t.price * ?
                WHEN t.currency = 'EUR' THEN t.price * ?
                ELSE t.price 
            END
        ) as avg_price
    FROM treatments t
    JOIN patients p ON t.patient_id = p.id
    WHERE t.status = 'completed'
    AND DATE(t.completed_at) BETWEEN ? AND ?
    GROUP BY t.treatment_type
    ORDER BY count DESC
", [$usdRate, $eurRate, $usdRate, $eurRate, $startDate, $endDate]);

// Günlük kayıt istatistikleri (son 30 gün)
$dailyStats = $db->fetchAll("
    SELECT
        DATE(created_at) as date,
        COUNT(*) as count
    FROM patients
    WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
    GROUP BY DATE(created_at)
    ORDER BY date ASC
");

// Nasıl ulaştı istatistikleri
$howFoundStats = $db->fetchAll("
    SELECT
        how_found,
        COUNT(*) as count
    FROM patients
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY how_found
    ORDER BY count DESC
", [$startDate, $endDate]);

// Toplam gelir
$totalRevenue = $db->fetch("
    SELECT
        SUM(CASE WHEN currency = 'TRY' THEN price ELSE 0 END) as total_try,
        SUM(CASE WHEN currency = 'USD' THEN price ELSE 0 END) as total_usd,
        SUM(CASE WHEN currency = 'EUR' THEN price ELSE 0 END) as total_eur
    FROM treatments
    WHERE status = 'completed'
    AND DATE(completed_at) BETWEEN ? AND ?
", [$startDate, $endDate]);

// Chart.js için veri hazırlama
$nationalityLabels = array_column($nationalityStats, 'nationality');
$nationalityCounts = array_column($nationalityStats, 'count');

$treatmentLabels = array_column($treatmentStats, 'treatment_type');
$treatmentCounts = array_column($treatmentStats, 'count');
$treatmentRevenues = array_column($treatmentStats, 'total_revenue');

$dailyDates = array_column($dailyStats, 'date');
$dailyCounts = array_column($dailyStats, 'count');

$howFoundLabels = array_map(function($item) {
    $map = [
        'social_media' => 'Sosyal Medya',
        'website' => 'Web Sitesi',
        'reference' => 'Referans',
        'recommendation' => 'Tavsiye',
        'other' => 'Diğer'
    ];
    return $map[$item['how_found']] ?? $item['how_found'];
}, $howFoundStats);
$howFoundCounts = array_column($howFoundStats, 'count');
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Raporlar - Klinik Yönetim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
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

        /* Sidebar */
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

        /* Main Content */
        .main-content {
            margin-left: var(--sidebar-width);
            padding: 30px;
        }

        .page-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
            flex-wrap: wrap;
            gap: 20px;
        }

        .page-header h1 {
            font-size: 28px;
            color: var(--primary-color);
            margin: 0;
        }

        /* Date Filter */
        .date-filter {
            display: flex;
            gap: 10px;
            align-items: center;
            background: white;
            padding: 10px 20px;
            border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
        }

        .date-filter input {
            border: 2px solid #e0e0e0;
            border-radius: 8px;
            padding: 8px 12px;
        }

        .date-filter button {
            background: var(--secondary-color);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
        }

        .date-filter .btn-excel {
            background: #217346;
        }

        .date-filter .btn-excel:hover {
            background: #1e6b3e;
        }

        /* Stats Cards */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: white;
            border-radius: 16px;
            padding: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
            text-align: center;
        }

        .stat-card i {
            font-size: 32px;
            margin-bottom: 10px;
        }

        .stat-card h3 {
            font-size: 28px;
            color: var(--primary-color);
            margin: 0;
        }

        .stat-card p {
            color: #666;
            margin: 5px 0 0;
            font-size: 14px;
        }

        .stat-card.total { border-top: 4px solid var(--secondary-color); }
        .stat-card.total i { color: var(--secondary-color); }

        .stat-card.completed { border-top: 4px solid #28a745; }
        .stat-card.completed i { color: #28a745; }

        .stat-card.revenue { border-top: 4px solid #ffc107; }
        .stat-card.revenue i { color: #ffc107; }

        .revenue-details {
            display: flex;
            flex-direction: column;
            gap: 2px;
            margin: 5px 0;
        }

        .revenue-item {
            font-size: 16px;
            font-weight: 600;
            color: var(--primary-color);
        }

        .revenue-item:first-child {
            font-size: 20px;
        }

        .stat-card.male { border-top: 4px solid #007bff; }
        .stat-card.male i { color: #007bff; }

        .stat-card.female { border-top: 4px solid #e83e8c; }
        .stat-card.female i { color: #e83e8c; }

        /* Chart Cards */
        .chart-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }

        .chart-title {
            font-size: 18px;
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 20px;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .chart-title i {
            color: var(--secondary-color);
        }

        .chart-container {
            position: relative;
            height: 300px;
        }

        /* Table */
        .data-table {
            width: 100%;
            border-collapse: collapse;
        }

        .data-table th,
        .data-table td {
            padding: 12px 16px;
            text-align: left;
            border-bottom: 1px solid #eee;
        }

        .data-table th {
            background: #f8f9fa;
            color: var(--primary-color);
            font-weight: 600;
        }

        .data-table tr:hover {
            background: #f8f9fa;
        }

        /* Responsive */
        @media (max-width: 992px) {
            .sidebar {
                width: 70px;
            }

            .sidebar-header h2,
            .sidebar-menu li a span {
                display: none;
            }

            .main-content {
                margin-left: 70px;
            }
        }

        @media (max-width: 768px) {
            .date-filter {
                flex-wrap: wrap;
            }

            .page-header {
                flex-direction: column;
                align-items: flex-start;
            }
        }

        /* Clickable rows */
        .clickable-row {
            cursor: pointer;
            transition: all 0.2s ease;
        }

        .clickable-row:hover {
            background: #e3f2fd !important;
            transform: scale(1.01);
        }

        .clickable-row td .badge {
            cursor: pointer;
        }

        /* Print styles */
        @media print {
            .sidebar {
                display: none;
            }

            .main-content {
                margin-left: 0;
            }

            .date-filter button {
                display: none;
            }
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
                <a href="reports.php" class="active">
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
            <h1><i class="fas fa-chart-bar"></i> Raporlar ve İstatistikler</h1>

            <form class="date-filter" method="GET">
                <label>Başlangıç:</label>
                <input type="date" name="start_date" value="<?= $startDate ?>">
                <label>Bitiş:</label>
                <input type="date" name="end_date" value="<?= $endDate ?>">
                <button type="submit"><i class="fas fa-filter"></i> Filtrele</button>
                <button type="button" onclick="window.print()"><i class="fas fa-print"></i></button>
                <button type="button" onclick="exportAllToExcel()" class="btn-excel"><i class="fas fa-file-excel"></i> Excel</button>
            </form>
        </div>

        <!-- Genel İstatistikler -->
        <div class="stats-grid">
            <div class="stat-card total">
                <i class="fas fa-users"></i>
                <h3><?= $generalStats['total_patients'] ?? 0 ?></h3>
                <p>Toplam Hasta</p>
            </div>

            <div class="stat-card completed">
                <i class="fas fa-check-circle"></i>
                <h3><?= $generalStats['completed_count'] ?? 0 ?></h3>
                <p>Tamamlanan</p>
            </div>

            <div class="stat-card revenue">
                <i class="fas fa-coins"></i>
                <div class="revenue-details">
                    <?php if (($totalRevenue['total_try'] ?? 0) > 0): ?>
                    <span class="revenue-item">₺<?= number_format($totalRevenue['total_try'], 0, ',', '.') ?></span>
                    <?php endif; ?>
                    <?php if (($totalRevenue['total_usd'] ?? 0) > 0): ?>
                    <span class="revenue-item">$<?= number_format($totalRevenue['total_usd'], 0, ',', '.') ?></span>
                    <?php endif; ?>
                    <?php if (($totalRevenue['total_eur'] ?? 0) > 0): ?>
                    <span class="revenue-item">€<?= number_format($totalRevenue['total_eur'], 0, ',', '.') ?></span>
                    <?php endif; ?>
                    <?php if (($totalRevenue['total_try'] ?? 0) == 0 && ($totalRevenue['total_usd'] ?? 0) == 0 && ($totalRevenue['total_eur'] ?? 0) == 0): ?>
                    <span class="revenue-item">₺0</span>
                    <?php endif; ?>
                </div>
                <p>Toplam Gelir</p>
            </div>

            <div class="stat-card male">
                <i class="fas fa-mars"></i>
                <h3><?= $generalStats['male_count'] ?? 0 ?></h3>
                <p>Erkek</p>
            </div>

            <div class="stat-card female">
                <i class="fas fa-venus"></i>
                <h3><?= $generalStats['female_count'] ?? 0 ?></h3>
                <p>Kadın</p>
            </div>
        </div>

        <div class="row">
            <!-- Günlük Kayıtlar Grafiği -->
            <div class="col-lg-8">
                <div class="chart-card">
                    <h4 class="chart-title"><i class="fas fa-chart-line"></i> Son 30 Gün - Günlük Kayıtlar</h4>
                    <div class="chart-container">
                        <canvas id="dailyChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Cinsiyet Dağılımı -->
            <div class="col-lg-4">
                <div class="chart-card">
                    <h4 class="chart-title"><i class="fas fa-chart-pie"></i> Cinsiyet Dağılımı</h4>
                    <div class="chart-container">
                        <canvas id="genderChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Uyruk Dağılımı -->
            <div class="col-lg-6">
                <div class="chart-card">
                    <h4 class="chart-title"><i class="fas fa-globe"></i> Uyruğa Göre Dağılım</h4>
                    <div class="chart-container">
                        <canvas id="nationalityChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Nasıl Ulaştı -->
            <div class="col-lg-6">
                <div class="chart-card">
                    <h4 class="chart-title"><i class="fas fa-bullhorn"></i> Nasıl Ulaştı</h4>
                    <div class="chart-container">
                        <canvas id="howFoundChart"></canvas>
                    </div>
                </div>
            </div>
        </div>

        <!-- Tedavi İstatistikleri -->
        <div class="row">
            <div class="col-lg-6">
                <div class="chart-card">
                    <h4 class="chart-title"><i class="fas fa-procedures"></i> Tedaviye Göre Dağılım</h4>
                    <div class="chart-container">
                        <canvas id="treatmentChart"></canvas>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="chart-card">
                    <h4 class="chart-title"><i class="fas fa-money-bill-wave"></i> Tedavi Gelirleri</h4>
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Tedavi</th>
                                <th>Adet</th>
                                <th>Toplam</th>
                                <th>Ortalama</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($treatmentStats as $stat): ?>
                            <tr class="clickable-row" onclick="showPatients('treatment', '<?= htmlspecialchars($stat['treatment_type'], ENT_QUOTES) ?>')" title="Hastaları görmek için tıklayın">
                                <td><?= htmlspecialchars($stat['treatment_type']) ?></td>
                                <td><span class="badge bg-info"><?= $stat['count'] ?></span></td>
                                <td><?= formatMoney($stat['total_revenue']) ?></td>
                                <td><?= formatMoney($stat['avg_price']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php if (empty($treatmentStats)): ?>
                            <tr>
                                <td colspan="4" style="text-align:center; color:#999;">Veri bulunamadı</td>
                            </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <!-- Uyruk Detaylı Tablo -->
        <div class="chart-card">
            <h4 class="chart-title"><i class="fas fa-table"></i> Uyruk Detayları</h4>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Uyruk</th>
                        <th>Hasta Sayısı</th>
                        <th>Oran</th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $totalNationality = array_sum(array_column($nationalityStats, 'count'));
                    foreach ($nationalityStats as $stat):
                        $percentage = $totalNationality > 0 ? round(($stat['count'] / $totalNationality) * 100, 1) : 0;
                    ?>
                    <tr class="clickable-row" onclick="showPatients('nationality', '<?= htmlspecialchars($stat['nationality'], ENT_QUOTES) ?>')" title="Hastaları görmek için tıklayın">
                        <td><?= htmlspecialchars($stat['nationality']) ?></td>
                        <td><span class="badge bg-primary"><?= $stat['count'] ?></span></td>
                        <td>
                            <div style="display:flex; align-items:center; gap:10px;">
                                <div style="flex:1; height:8px; background:#e0e0e0; border-radius:4px; overflow:hidden;">
                                    <div style="width:<?= $percentage ?>%; height:100%; background:var(--secondary-color);"></div>
                                </div>
                                <span><?= $percentage ?>%</span>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </main>

    <!-- Hasta Listesi Modal -->
    <div class="modal fade" id="patientsModal" tabindex="-1">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-users"></i> <span id="modalTitle">Hasta Listesi</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div id="patientsLoading" class="text-center py-4">
                        <div class="spinner-border text-primary" role="status"></div>
                        <p class="mt-2">Yükleniyor...</p>
                    </div>
                    <div id="patientsContent" style="display:none;">
                        <table class="table table-hover" id="patientsTable">
                            <thead>
                                <tr>
                                    <th>Hasta</th>
                                    <th>Telefon</th>
                                    <th>Uyruk</th>
                                    <th>Durum</th>
                                    <th>Kayıt</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="patientsTableBody"></tbody>
                        </table>
                    </div>
                    <div id="patientsEmpty" style="display:none;" class="text-center py-4 text-muted">
                        <i class="fas fa-inbox fa-3x mb-3"></i>
                        <p>Kayıt bulunamadı</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <span id="patientCount" class="me-auto text-muted"></span>
                    <button type="button" class="btn btn-success" onclick="exportModalToExcel()" id="exportModalBtn" style="display:none;">
                        <i class="fas fa-file-excel"></i> Excel'e Aktar
                    </button>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Kapat</button>
                </div>
            </div>
        </div>
    </div>

    <script>
        // Renk paleti
        const colors = [
            '#65bdc2', '#0e3055', '#28a745', '#ffc107', '#dc3545',
            '#17a2b8', '#6610f2', '#e83e8c', '#fd7e14', '#20c997'
        ];

        // Günlük kayıtlar grafiği
        new Chart(document.getElementById('dailyChart'), {
            type: 'line',
            data: {
                labels: <?= json_encode($dailyDates) ?>,
                datasets: [{
                    label: 'Kayıt Sayısı',
                    data: <?= json_encode($dailyCounts) ?>,
                    borderColor: '#65bdc2',
                    backgroundColor: 'rgba(101, 189, 194, 0.1)',
                    fill: true,
                    tension: 0.4
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                },
                scales: {
                    y: { beginAtZero: true }
                }
            }
        });

        // Cinsiyet grafiği
        new Chart(document.getElementById('genderChart'), {
            type: 'doughnut',
            data: {
                labels: ['Erkek', 'Kadın', 'Diğer'],
                datasets: [{
                    data: [
                        <?= $generalStats['male_count'] ?? 0 ?>,
                        <?= $generalStats['female_count'] ?? 0 ?>,
                        <?= ($generalStats['total_patients'] ?? 0) - ($generalStats['male_count'] ?? 0) - ($generalStats['female_count'] ?? 0) ?>
                    ],
                    backgroundColor: ['#007bff', '#e83e8c', '#6c757d']
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });

        // Uyruk grafiği
        new Chart(document.getElementById('nationalityChart'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($nationalityLabels) ?>,
                datasets: [{
                    label: 'Hasta Sayısı',
                    data: <?= json_encode($nationalityCounts) ?>,
                    backgroundColor: colors
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                indexAxis: 'y',
                plugins: {
                    legend: { display: false }
                }
            }
        });

        // Nasıl ulaştı grafiği
        new Chart(document.getElementById('howFoundChart'), {
            type: 'pie',
            data: {
                labels: <?= json_encode($howFoundLabels) ?>,
                datasets: [{
                    data: <?= json_encode($howFoundCounts) ?>,
                    backgroundColor: colors
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false
            }
        });

        // Tedavi grafiği
        new Chart(document.getElementById('treatmentChart'), {
            type: 'bar',
            data: {
                labels: <?= json_encode($treatmentLabels) ?>,
                datasets: [{
                    label: 'Tedavi Sayısı',
                    data: <?= json_encode($treatmentCounts) ?>,
                    backgroundColor: '#65bdc2'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false }
                }
            }
        });

        // Excel Export Fonksiyonu
        function exportAllToExcel() {
            const wb = XLSX.utils.book_new();

            // 1. Genel İstatistikler
            const generalData = [
                ['Genel İstatistikler', ''],
                ['Tarih Aralığı', '<?= $startDate ?> - <?= $endDate ?>'],
                ['', ''],
                ['Metrik', 'Değer'],
                ['Toplam Hasta', <?= $generalStats['total_patients'] ?? 0 ?>],
                ['Erkek', <?= $generalStats['male_count'] ?? 0 ?>],
                ['Kadın', <?= $generalStats['female_count'] ?? 0 ?>],
                ['Bekleyen', <?= $generalStats['waiting_count'] ?? 0 ?>],
                ['Tedavide', <?= $generalStats['treatment_count'] ?? 0 ?>],
                ['Tamamlanan', <?= $generalStats['completed_count'] ?? 0 ?>],
                ['', ''],
                ['Toplam Gelir (TRY)', <?= $totalRevenue['total_try'] ?? 0 ?>],
                ['Toplam Gelir (USD)', <?= $totalRevenue['total_usd'] ?? 0 ?>],
                ['Toplam Gelir (EUR)', <?= $totalRevenue['total_eur'] ?? 0 ?>]
            ];
            const wsGeneral = XLSX.utils.aoa_to_sheet(generalData);
            XLSX.utils.book_append_sheet(wb, wsGeneral, 'Genel İstatistikler');

            // 2. Günlük Kayıtlar
            const dailyData = [
                ['Tarih', 'Kayıt Sayısı'],
                <?php foreach ($dailyStats as $stat): ?>
                ['<?= $stat['date'] ?>', <?= $stat['count'] ?>],
                <?php endforeach; ?>
            ];
            const wsDaily = XLSX.utils.aoa_to_sheet(dailyData);
            XLSX.utils.book_append_sheet(wb, wsDaily, 'Günlük Kayıtlar');

            // 3. Uyruk Dağılımı
            const nationalityData = [
                ['Uyruk', 'Hasta Sayısı', 'Oran (%)'],
                <?php
                $totalNat = array_sum(array_column($nationalityStats, 'count'));
                foreach ($nationalityStats as $stat):
                    $pct = $totalNat > 0 ? round(($stat['count'] / $totalNat) * 100, 1) : 0;
                ?>
                ['<?= addslashes($stat['nationality']) ?>', <?= $stat['count'] ?>, <?= $pct ?>],
                <?php endforeach; ?>
            ];
            const wsNationality = XLSX.utils.aoa_to_sheet(nationalityData);
            XLSX.utils.book_append_sheet(wb, wsNationality, 'Uyruk Dağılımı');

            // 4. Nasıl Ulaştı
            const howFoundData = [
                ['Kaynak', 'Hasta Sayısı'],
                <?php
                $howFoundMap = [
                    'social_media' => 'Sosyal Medya',
                    'website' => 'Web Sitesi',
                    'reference' => 'Referans',
                    'recommendation' => 'Tavsiye',
                    'other' => 'Diğer'
                ];
                foreach ($howFoundStats as $stat):
                    $label = $howFoundMap[$stat['how_found']] ?? $stat['how_found'];
                ?>
                ['<?= addslashes($label) ?>', <?= $stat['count'] ?>],
                <?php endforeach; ?>
            ];
            const wsHowFound = XLSX.utils.aoa_to_sheet(howFoundData);
            XLSX.utils.book_append_sheet(wb, wsHowFound, 'Nasıl Ulaştı');

            // 5. Tedavi İstatistikleri
            const treatmentData = [
                ['Tedavi Türü', 'Adet', 'Toplam Gelir', 'Ortalama Fiyat'],
                <?php foreach ($treatmentStats as $stat): ?>
                ['<?= addslashes($stat['treatment_type']) ?>', <?= $stat['count'] ?>, <?= $stat['total_revenue'] ?? 0 ?>, <?= round($stat['avg_price'] ?? 0, 2) ?>],
                <?php endforeach; ?>
            ];
            const wsTreatment = XLSX.utils.aoa_to_sheet(treatmentData);
            XLSX.utils.book_append_sheet(wb, wsTreatment, 'Tedavi İstatistikleri');

            // Excel dosyasını indir
            const fileName = 'Klinik_Rapor_<?= $startDate ?>_<?= $endDate ?>.xlsx';
            XLSX.writeFile(wb, fileName);
        }

        // Hasta Listesi Gösterme Fonksiyonu
        function showPatients(filterType, filterValue) {
            const modal = new bootstrap.Modal(document.getElementById('patientsModal'));
            const loading = document.getElementById('patientsLoading');
            const content = document.getElementById('patientsContent');
            const empty = document.getElementById('patientsEmpty');
            const tbody = document.getElementById('patientsTableBody');
            const countEl = document.getElementById('patientCount');
            const titleEl = document.getElementById('modalTitle');

            // Başlık ayarla
            const titles = {
                'nationality': 'Uyruk: ' + filterValue,
                'treatment': 'Tedavi: ' + filterValue,
                'gender': 'Cinsiyet: ' + filterValue,
                'how_found': 'Kaynak: ' + filterValue,
                'date': 'Tarih: ' + filterValue,
                'status': 'Durum: ' + filterValue
            };
            titleEl.textContent = titles[filterType] || 'Hasta Listesi';

            // Göster/gizle
            loading.style.display = 'block';
            content.style.display = 'none';
            empty.style.display = 'none';
            tbody.innerHTML = '';
            document.getElementById('exportModalBtn').style.display = 'none';
            currentModalPatients = [];

            modal.show();

            // AJAX isteği
            fetch(`get_patients.php?filter_type=${encodeURIComponent(filterType)}&filter_value=${encodeURIComponent(filterValue)}&start_date=<?= $startDate ?>&end_date=<?= $endDate ?>`)
                .then(response => response.json())
                .then(data => {
                    loading.style.display = 'none';

                    if (data.success && data.patients.length > 0) {
                        content.style.display = 'block';
                        countEl.textContent = data.patients.length + ' hasta bulundu';

                        // Global değişkenlere kaydet (Excel export için)
                        currentModalPatients = data.patients;
                        currentModalTitle = titles[filterType] || 'Hasta Listesi';
                        document.getElementById('exportModalBtn').style.display = 'inline-block';

                        data.patients.forEach(p => {
                            const statusBadges = {
                                'waiting': '<span class="badge bg-warning text-dark">Bekliyor</span>',
                                'in_treatment': '<span class="badge bg-primary">Tedavide</span>',
                                'completed': '<span class="badge bg-success">Tamamlandı</span>',
                                'cancelled': '<span class="badge bg-danger">İptal</span>'
                            };

                            tbody.innerHTML += `
                                <tr>
                                    <td>
                                        <strong>${escapeHtml(p.first_name)} ${escapeHtml(p.last_name)}</strong>
                                        ${p.email ? '<br><small class="text-muted">' + escapeHtml(p.email) + '</small>' : ''}
                                    </td>
                                    <td>${escapeHtml(p.phone)}</td>
                                    <td>${escapeHtml(p.nationality || '-')}</td>
                                    <td>${statusBadges[p.status] || p.status}</td>
                                    <td>${formatDate(p.created_at)}</td>
                                    <td>
                                        <a href="patient.php?id=${p.id}" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            `;
                        });
                    } else {
                        empty.style.display = 'block';
                        countEl.textContent = '';
                    }
                })
                .catch(error => {
                    loading.style.display = 'none';
                    empty.style.display = 'block';
                    empty.innerHTML = '<i class="fas fa-exclamation-triangle fa-3x mb-3 text-danger"></i><p>Bir hata oluştu</p>';
                    console.error('Error:', error);
                });
        }

        // Yardımcı fonksiyonlar
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }

        function formatDate(dateStr) {
            if (!dateStr) return '-';
            const date = new Date(dateStr);
            return date.toLocaleDateString('tr-TR') + ' ' + date.toLocaleTimeString('tr-TR', {hour: '2-digit', minute: '2-digit'});
        }

        // Global değişken - modal için hasta verileri
        let currentModalPatients = [];
        let currentModalTitle = '';

        // Modal Excel Export Fonksiyonu
        function exportModalToExcel() {
            if (currentModalPatients.length === 0) {
                alert('Aktarılacak veri yok!');
                return;
            }

            const wb = XLSX.utils.book_new();

            // Durum etiketleri
            const statusLabels = {
                'waiting': 'Bekliyor',
                'in_treatment': 'Tedavide',
                'completed': 'Tamamlandı',
                'cancelled': 'İptal'
            };

            // Veri hazırla
            const data = [
                ['Ad', 'Soyad', 'Telefon', 'E-posta', 'Uyruk', 'Durum', 'Kayıt Tarihi']
            ];

            currentModalPatients.forEach(p => {
                data.push([
                    p.first_name || '',
                    p.last_name || '',
                    p.phone || '',
                    p.email || '',
                    p.nationality || '',
                    statusLabels[p.status] || p.status,
                    p.created_at ? formatDate(p.created_at) : ''
                ]);
            });

            const ws = XLSX.utils.aoa_to_sheet(data);

            // Sütun genişlikleri
            ws['!cols'] = [
                { wch: 15 }, // Ad
                { wch: 15 }, // Soyad
                { wch: 15 }, // Telefon
                { wch: 25 }, // E-posta
                { wch: 15 }, // Uyruk
                { wch: 12 }, // Durum
                { wch: 18 }  // Kayıt Tarihi
            ];

            XLSX.utils.book_append_sheet(wb, ws, 'Hastalar');

            // Dosya adı oluştur
            const safeTitle = currentModalTitle.replace(/[^a-zA-Z0-9çğıöşüÇĞİÖŞÜ\s]/g, '').replace(/\s+/g, '_');
            const fileName = `Hastalar_${safeTitle}_${new Date().toISOString().slice(0,10)}.xlsx`;

            XLSX.writeFile(wb, fileName);
        }

        // Grafiklere tıklama olayı ekle
        document.getElementById('genderChart').onclick = function(evt) {
            const chart = Chart.getChart('genderChart');
            const points = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
            if (points.length) {
                const genders = ['male', 'female', 'other'];
                const genderLabels = ['Erkek', 'Kadın', 'Diğer'];
                showPatients('gender', genders[points[0].index]);
            }
        };

        document.getElementById('nationalityChart').onclick = function(evt) {
            const chart = Chart.getChart('nationalityChart');
            const points = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
            if (points.length) {
                const labels = <?= json_encode($nationalityLabels) ?>;
                showPatients('nationality', labels[points[0].index]);
            }
        };

        document.getElementById('howFoundChart').onclick = function(evt) {
            const chart = Chart.getChart('howFoundChart');
            const points = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
            if (points.length) {
                const values = <?= json_encode(array_column($howFoundStats, 'how_found')) ?>;
                showPatients('how_found', values[points[0].index]);
            }
        };

        document.getElementById('treatmentChart').onclick = function(evt) {
            const chart = Chart.getChart('treatmentChart');
            const points = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
            if (points.length) {
                const labels = <?= json_encode($treatmentLabels) ?>;
                showPatients('treatment', labels[points[0].index]);
            }
        };

        document.getElementById('dailyChart').onclick = function(evt) {
            const chart = Chart.getChart('dailyChart');
            const points = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: true }, true);
            if (points.length) {
                const dates = <?= json_encode($dailyDates) ?>;
                showPatients('date', dates[points[0].index]);
            }
        };
    </script>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
