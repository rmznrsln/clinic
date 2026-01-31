<?php
/**
 * Manuel Cihaz Ekleme Yardımcı Sayfası
 * UYARI: Bu sayfa sadece ilk kurulumda kullanılmalıdır
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

// Cihaz bilgilerini al
$fingerprint = getDeviceFingerprint();
$deviceInfo = getDeviceInfo();

?>
<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Cihaz Ekleme Yardımcısı</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #0e3055 0%, #1a4a7a 100%);
            min-height: 100vh;
            padding: 40px 20px;
        }

        .card {
            max-width: 800px;
            margin: 0 auto;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
        }

        .card-header {
            background: #65bdc2;
            color: white;
            border-radius: 20px 20px 0 0 !important;
            padding: 30px;
        }

        .code-block {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 20px;
            border-radius: 10px;
            font-family: 'Courier New', monospace;
            font-size: 14px;
            overflow-x: auto;
            margin: 15px 0;
        }

        .info-box {
            background: #f8f9fa;
            padding: 15px;
            border-left: 4px solid #65bdc2;
            border-radius: 5px;
            margin: 15px 0;
        }

        .btn-copy {
            background: #0e3055;
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 10px;
            cursor: pointer;
        }

        .btn-copy:hover {
            background: #1a4a7a;
        }
    </style>
</head>

<body>
    <div class="card">
        <div class="card-header text-center">
            <h1><i class="fas fa-shield-alt"></i> Cihaz Ekleme Yardımcısı</h1>
            <p class="mb-0">Mevcut cihazınızı yetkili cihazlar listesine eklemek için aşağıdaki adımları izleyin</p>
        </div>
        <div class="card-body p-4">
            <div class="alert alert-warning">
                <i class="fas fa-exclamation-triangle"></i> <strong>Önemli:</strong> Bu sayfa sadece ilk kurulumda
                kullanılmalıdır. Cihazınızı ekledikten sonra bu dosyayı silebilirsiniz.
            </div>

            <h4><i class="fas fa-info-circle"></i> 1. Cihaz Bilgileriniz</h4>
            <div class="info-box">
                <p><strong>Cihaz Fingerprint:</strong><br><code><?= htmlspecialchars($fingerprint) ?></code></p>
                <p><strong>User Agent:</strong><br><code><?= htmlspecialchars($deviceInfo['user_agent']) ?></code></p>
                <p><strong>IP Adresi:</strong>
                    <?= htmlspecialchars($deviceInfo['ip']) ?>
                </p>
            </div>

            <h4 class="mt-4"><i class="fas fa-database"></i> 2. SQL Kodu</h4>
            <p>Aşağıdaki SQL kodunu kopyalayıp phpMyAdmin veya MySQL terminalinde çalıştırın:</p>

            <div class="code-block" id="sqlCode">INSERT INTO clinic_db.authorized_devices
                (user_id, device_fingerprint, device_name, device_info, status, approved_by, approved_at, created_at)
                VALUES
                (1, '
                <?= $fingerprint ?>', 'Manuel Eklenen Cihaz', '
                <?= json_encode($deviceInfo) ?>', 'approved', 1, NOW(), NOW());
            </div>

            <button class="btn-copy" onclick="copySQL()">
                <i class="fas fa-copy"></i> SQL Kodunu Kopyala
            </button>

            <h4 class="mt-4"><i class="fas fa-terminal"></i> 3. Alternatif: Terminal Komutu</h4>
            <p>Ya da aşağıdaki komutu Windows PowerShell'de çalıştırın:</p>

            <div class="code-block" id="terminalCode">C:\xampp\mysql\bin\mysql.exe -u root clinic_db -e "INSERT INTO
                authorized_devices (user_id, device_fingerprint, device_name, device_info, status, approved_by,
                approved_at, created_at) VALUES (1, '
                <?= $fingerprint ?>', 'Manuel Eklenen Cihaz', '
                <?= addslashes(json_encode($deviceInfo)) ?>', 'approved', 1, NOW(), NOW());"
            </div>

            <button class="btn-copy" onclick="copyTerminal()">
                <i class="fas fa-copy"></i> Terminal Komutunu Kopyala
            </button>

            <div class="alert alert-success mt-4">
                <h5><i class="fas fa-check-circle"></i> Sonraki Adım</h5>
                <p class="mb-0">SQL kodunu çalıştırdıktan sonra <a href="login.php" class="alert-link"><strong>giriş
                            sayfasına</strong></a> gidip normal şekilde giriş yapabilirsiniz.</p>
            </div>

            <div class="alert alert-info mt-3">
                <h5><i class="fas fa-lightbulb"></i> İpucu</h5>
                <p class="mb-0">Eğer farklı kullanıcı ID'si kullanmak isterseniz, SQL kodundaki ilk <code>1</code>
                    değerini istediğiniz user_id ile değiştirin.</p>
            </div>
        </div>
    </div>

    <script>
        function copySQL() {
            const sqlCode = document.getElementById('sqlCode').textContent;
            navigator.clipboard.writeText(sqlCode).then(() => {
                alert('SQL kodu kopyalandı! Şimdi phpMyAdmin veya MySQL terminalinde çalıştırabilirsiniz.');
            });
        }

        function copyTerminal() {
            const terminalCode = document.getElementById('terminalCode').textContent;
            navigator.clipboard.writeText(terminalCode).then(() => {
                alert('Terminal komutu kopyalandı! PowerShell\'de çalıştırabilirsiniz.');
            });
        }
    </script>
</body>

</html>