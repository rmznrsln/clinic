<?php
/**
 * Günlük Bilanço Sayfası - Sadece Doktor Erişebilir
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();

$db = Database::getInstance();
$user = getCurrentUser();

// Sadece doktor erişebilir
if ($user['role'] !== 'doctor') {
    setFlash('danger', 'Bu sayfaya erişim yetkiniz bulunmamaktadır.');
    redirect('index.php');
}

$rates = getTCMBRates();
?>
<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Bilanço - Klinik Yönetim</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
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
            border-bottom: 1px solid rgba(255, 255, 255, 0.1);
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
            background: rgba(255, 255, 255, 0.1);
            border-radius: 8px;
        }

        .currency-rates .rate {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.9);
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
            color: rgba(255, 255, 255, 0.8);
            text-decoration: none;
            transition: all 0.3s ease;
            border-left: 3px solid transparent;
        }

        .sidebar-menu li a:hover,
        .sidebar-menu li a.active {
            background: rgba(255, 255, 255, 0.1);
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
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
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

        /* Chart Cards */
        .chart-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.05);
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

        /* Summary Cards */
        .summary-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 24px;
        }

        .summary-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
        }

        .summary-card i {
            font-size: 28px;
            margin-bottom: 10px;
        }

        .summary-card h3 {
            font-size: 24px;
            color: var(--primary-color);
            margin: 0;
        }

        .summary-card p {
            color: #666;
            margin: 5px 0 0;
            font-size: 14px;
        }

        .summary-card.total {
            border-top: 4px solid var(--secondary-color);
        }

        .summary-card.total i {
            color: var(--secondary-color);
        }

        .summary-card.cash {
            border-top: 4px solid #28a745;
        }

        .summary-card.cash i {
            color: #28a745;
        }

        .summary-card.card {
            border-top: 4px solid #007bff;
        }

        .summary-card.card i {
            color: #007bff;
        }

        .summary-card.transfer {
            border-top: 4px solid #ffc107;
        }

        .summary-card.transfer i {
            color: #ffc107;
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
            <img src="../assets/logo-white.png" alt="Op. Dr. Feridun Elmas" style="max-width: 200px; height: auto; margin-bottom: 10px;">

            <?php if ($rates['USD'] > 0 || $rates['EUR'] > 0): ?>
                <div class="currency-rates">
                    <?php if ($rates['USD'] > 0): ?>
                        <span class="rate"><i class="fas fa-dollar-sign"></i>
                            <?= number_format($rates['USD'], 2, ',', '.') ?></span>
                    <?php endif; ?>
                    <?php if ($rates['EUR'] > 0): ?>
                        <span class="rate"><i class="fas fa-euro-sign"></i>
                            <?= number_format($rates['EUR'], 2, ',', '.') ?></span>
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
            <li>
                <a href="balance.php" class="active">
                    <i class="fas fa-balance-scale"></i>
                    <span>Bilanço</span>
                </a>
            </li>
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
            <h1><i class="fas fa-balance-scale"></i> Günlük Bilanço</h1>

            <div class="date-filter">
                <label>Tarih:</label>
                <input type="date" id="balanceDate" value="<?= date('Y-m-d') ?>">
                <button type="button" onclick="loadBalance()"><i class="fas fa-search"></i> Göster</button>
                <button type="button" onclick="window.print()"><i class="fas fa-print"></i></button>
                <button type="button" onclick="exportBalanceToExcel()" class="btn-excel" id="exportBalanceBtn"
                    style="display:none;">
                    <i class="fas fa-file-excel"></i> Excel
                </button>
            </div>
        </div>

        <!-- Özet Kartları -->
        <div class="summary-cards" id="summaryCards" style="display:none;">
            <div class="summary-card total">
                <i class="fas fa-file-invoice-dollar"></i>
                <h3 id="totalCount">0</h3>
                <p>Toplam İşlem</p>
            </div>
            <div class="summary-card cash">
                <i class="fas fa-money-bill-wave"></i>
                <h3 id="cashTotal">₺0</h3>
                <p>Nakit</p>
            </div>
            <div class="summary-card card">
                <i class="fas fa-credit-card"></i>
                <h3 id="cardTotal">₺0</h3>
                <p>Kredi Kartı</p>
            </div>
            <div class="summary-card transfer">
                <i class="fas fa-university"></i>
                <h3 id="transferTotal">₺0</h3>
                <p>Transfer</p>
            </div>
        </div>

        <!-- Bilanço Tablosu -->
        <div class="chart-card">
            <div id="balanceLoading" class="text-center py-4" style="display:none;">
                <div class="spinner-border text-primary" role="status"></div>
                <p class="mt-2">Yükleniyor...</p>
            </div>

            <div id="balanceContent" style="display:none;">
                <div class="table-responsive">
                    <table class="data-table" id="balanceTable">
                        <thead>
                            <tr>
                                <th>Ad Soyad</th>
                                <th>Ülke</th>
                                <th>Hasta Sorumlusu</th>
                                <th>Tedavi Türü</th>
                                <th>Tutar</th>
                                <th>Ödeme Yöntemi</th>
                            </tr>
                        </thead>
                        <tbody id="balanceTableBody"></tbody>
                        <tfoot id="balanceTableFoot"></tfoot>
                    </table>
                </div>
            </div>

            <div id="balanceEmpty" class="text-center py-5 text-muted" style="display:none;">
                <i class="fas fa-inbox fa-4x mb-3"></i>
                <h4>Bu tarihte kayıt bulunamadı</h4>
                <p>Farklı bir tarih seçmeyi deneyin</p>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Bilanço verileri için global değişken
        let currentBalanceData = [];

        // Sayfa yüklendiğinde bugünün bilançosunu otomatik yükle
        document.addEventListener('DOMContentLoaded', function () {
            loadBalance();
        });

        // Bilanço yükle
        function loadBalance() {
            const date = document.getElementById('balanceDate').value;

            document.getElementById('balanceLoading').style.display = 'block';
            document.getElementById('balanceContent').style.display = 'none';
            document.getElementById('balanceEmpty').style.display = 'none';
            document.getElementById('exportBalanceBtn').style.display = 'none';
            document.getElementById('summaryCards').style.display = 'none';

            fetch(`get_balance.php?date=${date}`)
                .then(response => response.json())
                .then(data => {
                    document.getElementById('balanceLoading').style.display = 'none';

                    if (data.success && data.data.length > 0) {
                        currentBalanceData = data.data;
                        renderBalanceTable(data.data, data.totals);
                        renderSummary(data);
                        document.getElementById('balanceContent').style.display = 'block';
                        document.getElementById('exportBalanceBtn').style.display = 'inline-block';
                        document.getElementById('summaryCards').style.display = 'grid';
                    } else {
                        document.getElementById('balanceEmpty').style.display = 'block';
                    }
                })
                .catch(error => {
                    console.error('Hata:', error);
                    document.getElementById('balanceLoading').style.display = 'none';
                    document.getElementById('balanceEmpty').style.display = 'block';
                });
        }

        // Özet kartları render et
        function renderSummary(data) {
            document.getElementById('totalCount').textContent = data.count;

            // Ödeme yöntemine göre toplamları hesapla
            let cashTotal = 0, cardTotal = 0, transferTotal = 0;

            data.data.forEach(item => {
                const price = parseFloat(item.price_raw) || 0;
                const method = item.payment_method;

                // Kombine ödeme yöntemleri için tutarı bölüştür
                if (method.includes('Nakit') && method.includes('Kredi')) {
                    // Nakit / Kredi Kartı
                    cashTotal += price / 2;
                    cardTotal += price / 2;
                } else if (method.includes('Nakit') && method.includes('Transfer')) {
                    // Nakit / Transfer
                    cashTotal += price / 2;
                    transferTotal += price / 2;
                } else if (method.includes('Kredi') && method.includes('Transfer')) {
                    // Kredi Kartı / Transfer
                    cardTotal += price / 2;
                    transferTotal += price / 2;
                } else if (method.includes('Nakit')) {
                    cashTotal += price;
                } else if (method.includes('Kredi')) {
                    cardTotal += price;
                } else if (method.includes('Transfer')) {
                    transferTotal += price;
                }
            });

            document.getElementById('cashTotal').textContent = formatMoney(cashTotal);
            document.getElementById('cardTotal').textContent = formatMoney(cardTotal);
            document.getElementById('transferTotal').textContent = formatMoney(transferTotal);
        }

        // Para formatla
        function formatMoney(amount) {
            return amount.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 }) + ' ₺';
        }

        // Bilanço tablosunu render et
        function renderBalanceTable(data, totals) {
            const tbody = document.getElementById('balanceTableBody');
            const tfoot = document.getElementById('balanceTableFoot');

            tbody.innerHTML = '';
            tfoot.innerHTML = '';

            data.forEach(item => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td><strong>${escapeHtml(item.name)}</strong></td>
                    <td>${escapeHtml(item.nationality)}</td>
                    <td>${escapeHtml(item.responsible_name)}</td>
                    <td>${escapeHtml(item.treatment_type)}</td>
                    <td><span class="badge bg-success">${item.price}</span></td>
                    <td>${item.payment_method}</td>
                `;
                tbody.appendChild(tr);
            });

            // Toplam satırı
            if (totals.length > 0) {
                const tfootRow = document.createElement('tr');
                tfootRow.style.fontWeight = 'bold';
                tfootRow.style.backgroundColor = '#f8f9fa';
                tfootRow.innerHTML = `
                    <td colspan="4" style="text-align: right;">Toplam:</td>
                    <td colspan="2"><span class="badge bg-primary fs-6">${totals.join(' + ')}</span></td>
                `;
                tfoot.appendChild(tfootRow);
            }
        }

        // Bilanço Excel'e aktar
        function exportBalanceToExcel() {
            const date = document.getElementById('balanceDate').value;

            const exportData = currentBalanceData.map(item => ({
                'Ad Soyad': item.name,
                'Ülke': item.nationality,
                'Hasta Sorumlusu': item.responsible_name,
                'Tedavi Türü': item.treatment_type,
                'Tutar': item.price,
                'Ödeme Yöntemi': item.payment_method.replace(/[💵💳🏦]/g, '').trim()
            }));

            const ws = XLSX.utils.json_to_sheet(exportData);
            const wb = XLSX.utils.book_new();
            XLSX.utils.book_append_sheet(wb, ws, 'Bilanço');

            XLSX.writeFile(wb, `Bilanco_${date}.xlsx`);
        }

        // HTML escape fonksiyonu
        function escapeHtml(text) {
            if (!text) return '';
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    </script>
</body>

</html>