<?php
/**
 * Hasta Detay ve Tedavi Sayfası
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();

$db = Database::getInstance();
$user = getCurrentUser();

$patientId = (int)($_GET['id'] ?? 0);
if ($patientId <= 0) {
    redirect('index.php');
}

// Hasta bilgilerini getir
$patient = $db->fetch("SELECT * FROM patients WHERE id = ?", [$patientId]);
if (!$patient) {
    redirect('index.php');
}

// Erişim kontrolü - hasta sorumlusu sadece atandığı hastaya erişebilir
if (!canAccessPatient($patientId, $db)) {
    setFlash('danger', 'Bu hastaya erişim yetkiniz bulunmamaktadır.');
    redirect('index.php');
}

// Tedavi bilgilerini getir (tüm tedaviler)
$treatments = $db->fetchAll(
    "SELECT * FROM treatments WHERE patient_id = ? ORDER BY created_at ASC",
    [$patientId]
);

// Eski tek tedavi değişkeni - geriye uyumluluk için (ilk tedavide notlar var)
$treatment = !empty($treatments) ? $treatments[0] : null;

// Tedavi türlerini getir
$treatmentTypes = $db->fetchAll("SELECT * FROM treatment_types WHERE is_active = 1 ORDER BY name_tr");

// Hasta sorumlularını getir (ayarlardan elle eklenenler)
$patientResponsibles = $db->fetchAll("SELECT * FROM patient_responsibles WHERE is_active = 1 ORDER BY name");

// Döviz kurlarını al
$rates = getTCMBRates();

// Her tedavi türü için son 3 tedavinin ortalama fiyatını getir (TL'ye çevirerek)
$treatmentAverages = [];
foreach ($treatmentTypes as $type) {
    // Son 3 tedaviyi al
    $lastThree = $db->fetchAll("
        SELECT price, currency 
        FROM treatments 
        WHERE treatment_type = ? AND price IS NOT NULL AND price > 0
        ORDER BY created_at DESC 
        LIMIT 3
    ", [$type['name_tr']]);
    
    if (!empty($lastThree)) {
        $totalTRY = 0;
        foreach ($lastThree as $avgTreatment) {
            $price = (float)$avgTreatment['price'];
            $currency = $avgTreatment['currency'] ?? 'TRY';
            
            // Para birimini TL'ye çevir
            if ($currency === 'USD' && $rates['USD'] > 0) {
                $price = $price * $rates['USD'];
            } elseif ($currency === 'EUR' && $rates['EUR'] > 0) {
                $price = $price * $rates['EUR'];
            }
            
            $totalTRY += $price;
        }
        
        $avgPriceTRY = $totalTRY / count($lastThree);
        
        if ($avgPriceTRY > 0) {
            $treatmentAverages[$type['name_tr']] = [
                'avg' => round($avgPriceTRY, 2),
                'currency' => 'TRY', // Artık her zaman TL olarak gösterilecek
                'count' => count($lastThree)
            ];
        }
    }
}

// Form gönderimi
$message = null;
$messageType = 'success';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    switch ($action) {
        case 'save_treatment':
            // Mevcut tedavilerin started_at değerini al (korumak için)
            $existingTreatment = $db->fetch("SELECT started_at FROM treatments WHERE patient_id = ? ORDER BY id LIMIT 1", [$patientId]);
            $existingStartedAt = $existingTreatment['started_at'] ?? date('Y-m-d H:i:s');
            
            // Önce mevcut tedavileri sil
            $db->query("DELETE FROM treatments WHERE patient_id = ?", [$patientId]);

            // Çoklu tedavileri kaydet
            $treatmentTypesArr = $_POST['treatment_types'] ?? [];
            $manualTreatmentTypesArr = $_POST['manual_treatment_types'] ?? [];
            $pricesArr = $_POST['prices'] ?? [];
            $currenciesArr = $_POST['currencies'] ?? [];
            $paymentMethod = !empty($_POST['payment_method']) ? $_POST['payment_method'] : null;

            $doctorNotes = sanitize($_POST['doctor_notes'] ?? '');
            $nurseNotes = sanitize($_POST['nurse_notes'] ?? '');
            $diagnosis = sanitize($_POST['diagnosis'] ?? '');

            $savedCount = 0;
            $numTreatments = count($treatmentTypesArr);
            
            // Tedavi türlerini işle
            for ($i = 0; $i < $numTreatments; $i++) {
                // Eğer "manual" seçildiyse, manuel girilen değeri kullan
                $treatmentType = $treatmentTypesArr[$i];
                if ($treatmentType === 'manual' && !empty($manualTreatmentTypesArr[$i])) {
                    $treatmentType = $manualTreatmentTypesArr[$i];
                }
                
                if (!empty($treatmentType) && $treatmentType !== 'manual') {
                    $treatmentData = [
                        'patient_id' => $patientId,
                        'doctor_notes' => $savedCount === 0 ? $doctorNotes : '', // Sadece ilk tedaviye not ekle
                        'nurse_notes' => $savedCount === 0 ? $nurseNotes : '',
                        'diagnosis' => $savedCount === 0 ? $diagnosis : '',
                        'treatment_type' => sanitize($treatmentType),
                        'price' => (float)($pricesArr[$i] ?? 0),
                        'currency' => $currenciesArr[$i] ?? 'TRY',
                        'payment_method' => $paymentMethod,
                        'status' => 'in_progress',
                        'started_at' => $existingStartedAt
                    ];
                    $db->insert('treatments', $treatmentData);
                    $savedCount++;
                }
            }
            
            // Eğer hiç tedavi kaydedilmediyse, notlar için boş bir kayıt oluştur
            // Bu sayede doktor/hemşire notları ve teşhis korunur
            if ($savedCount === 0) {
                $treatmentData = [
                    'patient_id' => $patientId,
                    'doctor_notes' => $doctorNotes,
                    'nurse_notes' => $nurseNotes,
                    'diagnosis' => $diagnosis,
                    'treatment_type' => '',
                    'price' => 0,
                    'currency' => 'TRY',
                    'payment_method' => $paymentMethod,
                    'status' => 'in_progress',
                    'started_at' => $existingStartedAt
                ];
                $db->insert('treatments', $treatmentData);
            }

            // Hasta durumunu güncelle
            $db->update('patients', ['status' => 'in_treatment'], 'id = ?', [$patientId]);

            $message = 'Tedavi bilgileri kaydedildi.';

            // Sayfayı yenile
            redirect("patient.php?id=$patientId&saved=1");
            break;

        case 'complete_treatment':
            // Tüm tedavileri tamamla
            $db->query("UPDATE treatments SET status = 'completed', completed_at = NOW() WHERE patient_id = ?", [$patientId]);

            $db->update('patients', ['status' => 'completed'], 'id = ?', [$patientId]);

            $message = 'Tedavi tamamlandı.';
            redirect('index.php');
            break;

        case 'cancel':
            $db->query("UPDATE treatments SET status = 'cancelled' WHERE patient_id = ?", [$patientId]);
            $db->update('patients', ['status' => 'cancelled'], 'id = ?', [$patientId]);
            redirect('index.php');
            break;

        case 'reopen_treatment':
            // Tamamlanmış tedaviyi tekrar aç
            $db->query("UPDATE treatments SET status = 'in_progress', completed_at = NULL WHERE patient_id = ?", [$patientId]);
            $db->update('patients', ['status' => 'in_treatment'], 'id = ?', [$patientId]);
            $message = 'Hasta tedaviye tekrar alındı.';
            redirect("patient.php?id=$patientId&reopened=1");
            break;

        case 'update_responsible':
            $responsibleName = !empty($_POST['responsible_name']) ? sanitize($_POST['responsible_name']) : null;
            $db->update('patients', ['responsible_name' => $responsibleName], 'id = ?', [$patientId]);
            $message = 'Hasta sorumlusu güncellendi.';
            redirect("patient.php?id=$patientId&responsible_updated=1");
            break;
    }

    // Verileri yeniden yükle
    $patient = $db->fetch("SELECT * FROM patients WHERE id = ?", [$patientId]);
    $treatments = $db->fetchAll(
        "SELECT * FROM treatments WHERE patient_id = ? ORDER BY created_at ASC",
        [$patientId]
    );
    $treatment = !empty($treatments) ? $treatments[0] : null;
}

if (isset($_GET['saved'])) {
    $message = 'Tedavi bilgileri kaydedildi.';
}

if (isset($_GET['reopened'])) {
    $message = 'Hasta tedaviye tekrar alındı.';
}

if (isset($_GET['responsible_updated'])) {
    $message = 'Hasta sorumlusu güncellendi.';
}
?>
<!DOCTYPE html>
<html lang="tr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasta Detay - <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></title>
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
            min-height: 100vh;
        }

        /* Sidebar - aynı stiller */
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
        }

        .page-header h1 {
            font-size: 24px;
            color: var(--primary-color);
            margin: 0;
        }

        .back-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #666;
            text-decoration: none;
            padding: 10px 20px;
            border-radius: 10px;
            background: white;
            transition: all 0.3s ease;
        }

        .back-btn:hover {
            background: var(--secondary-color);
            color: white;
        }

        /* Cards */
        .info-card {
            background: white;
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 24px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.05);
        }

        .card-title {
            font-size: 18px;
            font-weight: 600;
            color: var(--primary-color);
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid var(--secondary-color);
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .card-title i {
            color: var(--secondary-color);
        }

        /* Patient Header */
        .patient-header {
            display: flex;
            align-items: center;
            gap: 20px;
            margin-bottom: 30px;
        }

        .patient-avatar {
            width: 80px;
            height: 80px;
            border-radius: 50%;
            background: linear-gradient(135deg, var(--secondary-color) 0%, #4aa8ad 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 32px;
            font-weight: 600;
        }

        .patient-details h2 {
            font-size: 24px;
            color: var(--primary-color);
            margin: 0 0 5px;
        }

        .patient-details p {
            color: #666;
            margin: 0;
        }

        /* Info Grid */
        .info-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }

        .info-item {
            padding: 12px;
            background: #f8f9fa;
            border-radius: 10px;
        }

        .info-item label {
            font-size: 12px;
            color: #666;
            text-transform: uppercase;
            display: block;
            margin-bottom: 4px;
        }

        .info-item span {
            font-size: 15px;
            color: var(--primary-color);
            font-weight: 500;
        }

        /* Form Styles */
        .form-label {
            font-weight: 500;
            color: #333;
            margin-bottom: 8px;
        }

        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e0e0e0;
            padding: 12px 16px;
            font-size: 15px;
        }

        .form-control:focus, .form-select:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 3px rgba(101, 189, 194, 0.2);
        }

        textarea.form-control {
            min-height: 120px;
        }

        /* Buttons */
        .btn-primary-custom {
            background: var(--secondary-color);
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s ease;
        }

        .btn-primary-custom:hover {
            background: #4aa8ad;
            color: white;
        }

        .btn-success-custom {
            background: #28a745;
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 500;
        }

        .btn-success-custom:hover {
            background: #218838;
            color: white;
        }

        .btn-danger-custom {
            background: #dc3545;
            border: none;
            color: white;
            padding: 12px 24px;
            border-radius: 10px;
            font-weight: 500;
        }

        /* Status Badge */
        .status-badge {
            padding: 8px 16px;
            border-radius: 20px;
            font-size: 14px;
            font-weight: 600;
        }

        .status-waiting { background: #fff3cd; color: #856404; }
        .status-in_treatment { background: #cce5ff; color: #004085; }
        .status-completed { background: #d4edda; color: #155724; }

        /* Price Input */
        .price-input-group {
            display: flex;
            gap: 10px;
        }

        .price-input-group input {
            flex: 1;
        }

        .price-input-group select {
            width: 100px;
        }

        /* Alert */
        .alert {
            border-radius: 10px;
            margin-bottom: 20px;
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
            .page-header {
                flex-direction: column;
                gap: 15px;
                align-items: flex-start;
            }

            .patient-header {
                flex-direction: column;
                text-align: center;
            }
        }

        /* Health Info Highlight */
        .health-warning {
            background: #fff3cd;
            border-left: 4px solid #ffc107;
            padding: 12px 16px;
            border-radius: 0 10px 10px 0;
            margin-bottom: 10px;
        }

        .health-warning label {
            color: #856404;
        }
        
        /* Manual Treatment Input */
        .manual-input-wrapper {
            display: flex;
            align-items: center;
        }
        
        .manual-input-wrapper .manual-treatment-input {
            flex: 1;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <aside class="sidebar">
        <div class="sidebar-header">
            <img src="../assets/logo-white.png" alt="Op. Dr. Feridun Elmas" style="max-width: 200px; height: auto; margin-bottom: 10px;">
            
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
            <?php if ($user['role'] !== 'hasta_sorumlusu'): ?>
            <li>
                <a href="reports.php">
                    <i class="fas fa-chart-bar"></i>
                    <span>Raporlar</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if ($user['role'] === 'admin'): ?>
            <li>
                <a href="users.php">
                    <i class="fas fa-user-cog"></i>
                    <span>Kullanıcılar</span>
                </a>
            </li>
            <?php endif; ?>
            <?php if ($user['role'] !== 'hasta_sorumlusu'): ?>
            <li>
                <a href="settings.php">
                    <i class="fas fa-cog"></i>
                    <span>Ayarlar</span>
                </a>
            </li>
            <?php endif; ?>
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
            <div style="display: flex; gap: 10px; align-items: center;">
                <a href="index.php" class="back-btn">
                    <i class="fas fa-arrow-left"></i> Geri
                </a>
                <button type="button" class="back-btn" onclick="printPatientForm()" title="Hasta Formunu Yazdır">
                    <i class="fas fa-print"></i> Formu Yazdır
                </button>
            </div>
            <span class="status-badge status-<?= $patient['status'] ?>">
                <?php
                $statusLabels = [
                    'waiting' => 'Bekliyor',
                    'in_treatment' => 'Tedavide',
                    'completed' => 'Tamamlandı',
                    'cancelled' => 'İptal'
                ];
                echo $statusLabels[$patient['status']] ?? $patient['status'];
                ?>
            </span>
        </div>

        <?php if ($message): ?>
        <div class="alert alert-<?= $messageType ?> alert-dismissible fade show">
            <i class="fas fa-check-circle"></i> <?= $message ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="row">
            <!-- Sol Kolon - Hasta Bilgileri -->
            <div class="col-lg-5">
                <!-- Hasta Başlık -->
                <div class="info-card">
                    <div class="patient-header">
                        <div class="patient-avatar">
                            <?= strtoupper(substr($patient['first_name'], 0, 1) . substr($patient['last_name'], 0, 1)) ?>
                        </div>
                        <div class="patient-details">
                            <h2><?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></h2>
                            <p><i class="fas fa-clock"></i> Kayıt: <?= formatDateTime($patient['created_at']) ?></p>
                        </div>
                    </div>

                    <div class="info-grid">
                        <div class="info-item">
                            <label>Telefon</label>
                            <span><i class="fas fa-phone"></i> <?= htmlspecialchars($patient['phone']) ?></span>
                        </div>
                        <div class="info-item">
                            <label>E-posta</label>
                            <span><?= htmlspecialchars($patient['email'] ?: '-') ?></span>
                        </div>
                        <div class="info-item">
                            <label>Uyruk</label>
                            <span><i class="fas fa-globe"></i> <?= $patient['nationality'] ? getNationalityText($patient['nationality']) : '-' ?></span>
                        </div>
                        <div class="info-item">
                            <label>Doğum Tarihi</label>
                            <span><?= $patient['birth_date'] ? formatDate($patient['birth_date']) : '-' ?></span>
                        </div>
                        <div class="info-item">
                            <label>Cinsiyet</label>
                            <span><?= getGenderText($patient['gender']) ?></span>
                        </div>
                        <div class="info-item">
                            <label>Nasıl Ulaştı</label>
                            <span><?= getHowFoundText($patient['how_found']) ?></span>
                        </div>
                        <div class="info-item">
                            <label><i class="fas fa-user-tie"></i> Hasta Sorumlusu</label>
                            <form method="POST" action="" class="d-inline">
                                <input type="hidden" name="action" value="update_responsible">
                                <select name="responsible_name" class="form-select form-select-sm" onchange="this.form.submit()" style="width: auto; display: inline-block;">
                                    <option value="">- Seçiniz -</option>
                                    <?php foreach ($patientResponsibles as $pr): ?>
                                    <option value="<?= htmlspecialchars($pr['name']) ?>" <?= ($patient['responsible_name'] ?? '') == $pr['name'] ? 'selected' : '' ?>>
                                        <?= htmlspecialchars($pr['name']) ?>
                                    </option>
                                    <?php endforeach; ?>
                                </select>
                            </form>
                        </div>
                    </div>
                </div>

                <!-- Adres -->
                <?php if ($patient['address']): ?>
                <div class="info-card">
                    <h4 class="card-title"><i class="fas fa-map-marker-alt"></i> Adres</h4>
                    <p style="margin:0;"><?= nl2br(htmlspecialchars($patient['address'])) ?></p>
                </div>
                <?php endif; ?>

                <!-- Sağlık Bilgileri -->
                <div class="info-card">
                    <h4 class="card-title"><i class="fas fa-heartbeat"></i> Sağlık Bilgileri</h4>

                    <?php if ($patient['chronic_diseases']): ?>
                    <div class="health-warning">
                        <label><i class="fas fa-exclamation-triangle"></i> Kronik Hastalıklar</label>
                        <p style="margin:0;"><?= nl2br(htmlspecialchars($patient['chronic_diseases'])) ?></p>
                    </div>
                    <?php endif; ?>

                    <?php if (!empty($patient['allergic_reactions'])): ?>
                    <div class="health-warning" style="background: #f8d7da; border-left-color: #dc3545;">
                        <label style="color: #721c24;"><i class="fas fa-allergies"></i> Alerjik Reaksiyonlar</label>
                        <p style="margin:0; color: #721c24;"><?= nl2br(htmlspecialchars($patient['allergic_reactions'])) ?></p>
                    </div>
                    <?php endif; ?>

                    <div class="info-grid">
                        <div class="info-item">
                            <label>Sigara Kullanımı</label>
                            <span><?= getSmokingText($patient['smoking']) ?><?php if ($patient['smoking'] === 'yes' && !empty($patient['smoking_quantity'])): ?> <strong>(<?= (int)$patient['smoking_quantity'] ?> adet/gün)</strong><?php endif; ?></span>
                        </div>
                    </div>

                    <?php if ($patient['medications']): ?>
                    <div class="info-item" style="margin-top:16px;">
                        <label>Kullandığı İlaçlar</label>
                        <span><?= nl2br(htmlspecialchars($patient['medications'])) ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ($patient['past_surgeries']): ?>
                    <div class="info-item" style="margin-top:16px;">
                        <label>Geçirdiği Ameliyatlar</label>
                        <span><?= nl2br(htmlspecialchars($patient['past_surgeries'])) ?></span>
                    </div>
                    <?php endif; ?>

                    <?php if ($patient['additional_notes']): ?>
                    <div class="info-item" style="margin-top:16px;">
                        <label>Ek Notlar (Hasta)</label>
                        <span><?= nl2br(htmlspecialchars($patient['additional_notes'])) ?></span>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Sağ Kolon - Tedavi -->
            <div class="col-lg-7">
                <div class="info-card">
                    <h4 class="card-title"><i class="fas fa-stethoscope"></i> Tedavi Bilgileri</h4>

                    <form method="POST" action="" id="treatmentForm">
                        <input type="hidden" name="action" value="save_treatment">

                        <!-- Tedavi Satırları -->
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <label class="form-label mb-0"><i class="fas fa-procedures"></i> Tedavi Türleri</label>
                                <button type="button" class="btn btn-sm btn-success" onclick="addTreatmentRow()">
                                    <i class="fas fa-plus"></i> Tedavi Ekle
                                </button>
                            </div>
                            
                            <div id="treatmentRows">
                                <?php if (!empty($treatments)): ?>
                                    <?php foreach ($treatments as $index => $t): ?>
                                    <?php 
                                    // Hasta sorumlusu için: tedavi türü veya fiyat doldurulmuşsa readonly
                                    $isFilledByOthers = ($user['role'] === 'hasta_sorumlusu') && (!empty($t['treatment_type']) || !empty($t['price']));
                                    ?>
                                    <div class="treatment-row mb-2" data-index="<?= $index ?>">
                                        <div class="row g-2 align-items-center">
                                            <div class="col-md-5">
                                                <?php if ($isFilledByOthers): ?>
                                                <input type="hidden" name="treatment_types[]" value="<?= htmlspecialchars($t['treatment_type'] ?? '') ?>">
                                                <input type="text" class="form-control" value="<?= htmlspecialchars($t['treatment_type'] ?? '') ?>" disabled style="background-color: #f8f9fa;">
                                                <?php else: ?>
                                                <?php 
                                                // Eğer mevcut değer listede yoksa manuel girilmiş demektir
                                                $isManualEntry = !empty($t['treatment_type']) && !in_array($t['treatment_type'], array_column($treatmentTypes, 'name_tr'));
                                                ?>
                                                <div class="treatment-type-wrapper">
                                                    <select name="treatment_types[]" class="form-select treatment-type-select" onchange="updatePrice(this)" style="display: <?= $isManualEntry ? 'none' : 'block' ?>;">
                                                        <option value="">- Seçiniz -</option>
                                                        <?php foreach ($treatmentTypes as $type): ?>
                                                        <option value="<?= htmlspecialchars($type['name_tr']) ?>"
                                                                data-price="<?= $type['base_price'] ?>"
                                                                data-price-eur="<?= $type['base_price_eur'] ?? 0 ?>"
                                                                data-price-usd="<?= $type['base_price_usd'] ?? 0 ?>"
                                                                <?= ($t['treatment_type'] ?? '') === $type['name_tr'] ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($type['name_tr']) ?>
                                                        </option>
                                                        <?php endforeach; ?>
                                                        <option value="manual" <?= $isManualEntry ? 'selected' : '' ?>>✏️ Elle Tedavi Gir</option>
                                                    </select>
                                                    <div class="manual-input-wrapper" style="display: <?= $isManualEntry ? 'flex' : 'none' ?>;">
                                                        <input type="text" name="manual_treatment_types[]" class="form-control manual-treatment-input" 
                                                               placeholder="Tedavi ismini yazınız..." 
                                                               value="<?= $isManualEntry ? htmlspecialchars($t['treatment_type']) : '' ?>">
                                                        <button type="button" class="btn btn-outline-secondary btn-sm ms-2" onclick="switchToDropdown(this)" title="Listeye Dön">
                                                            <i class="fas fa-list"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                                <?php endif; ?>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="input-group">
                                                    <?php if ($isFilledByOthers): ?>
                                                    <input type="hidden" name="prices[]" value="<?= $t['price'] ?? '' ?>">
                                                    <input type="text" class="form-control" value="<?= number_format($t['price'] ?? 0, 2, ',', '.') ?>" disabled style="background-color: #f8f9fa;">
                                                    <input type="hidden" name="currencies[]" value="<?= $t['currency'] ?? 'TRY' ?>">
                                                    <span class="input-group-text"><?= $t['currency'] === 'USD' ? '$' : ($t['currency'] === 'EUR' ? '€' : '₺') ?></span>
                                                    <?php else: ?>
                                                    <input type="number" name="prices[]" class="form-control price-input"
                                                           value="<?= $t['price'] ?? '' ?>" step="1" placeholder="0" onchange="calculateTotal()">
                                                    <select name="currencies[]" class="form-select" style="max-width: 70px;" onchange="updatePriceOnCurrencyChange(this)">
                                                        <option value="TRY" <?= ($t['currency'] ?? 'TRY') === 'TRY' ? 'selected' : '' ?>>₺</option>
                                                        <option value="USD" <?= ($t['currency'] ?? '') === 'USD' ? 'selected' : '' ?>>$</option>
                                                        <option value="EUR" <?= ($t['currency'] ?? '') === 'EUR' ? 'selected' : '' ?>>€</option>
                                                    </select>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                            <div class="col-md-3 text-end">
                                                <?php if ($index > 0 && !$isFilledByOthers): ?>
                                                <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeTreatmentRow(this)">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                                <?php elseif ($isFilledByOthers): ?>
                                                <small class="text-muted"><i class="fas fa-lock"></i></small>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <!-- Boş başlangıç satırı -->
                                    <div class="treatment-row mb-2" data-index="0">
                                        <div class="row g-2 align-items-center">
                                            <div class="col-md-5">
                                                <div class="treatment-type-wrapper">
                                                    <select name="treatment_types[]" class="form-select treatment-type-select" onchange="updatePrice(this)">
                                                        <option value="">- Seçiniz -</option>
                                                        <?php foreach ($treatmentTypes as $type): ?>
                                                        <option value="<?= htmlspecialchars($type['name_tr']) ?>"
                                                                data-price="<?= $type['base_price'] ?>"
                                                                data-price-eur="<?= $type['base_price_eur'] ?? 0 ?>"
                                                                data-price-usd="<?= $type['base_price_usd'] ?? 0 ?>">
                                                            <?= htmlspecialchars($type['name_tr']) ?>
                                                        </option>
                                                        <?php endforeach; ?>
                                                        <option value="manual">✏️ Elle Tedavi Gir</option>
                                                    </select>
                                                    <div class="manual-input-wrapper" style="display: none;">
                                                        <input type="text" name="manual_treatment_types[]" class="form-control manual-treatment-input" 
                                                               placeholder="Tedavi ismini yazınız...">
                                                        <button type="button" class="btn btn-outline-secondary btn-sm ms-2" onclick="switchToDropdown(this)" title="Listeye Dön">
                                                            <i class="fas fa-list"></i>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="col-md-4">
                                                <div class="input-group">
                                                    <input type="number" name="prices[]" class="form-control price-input"
                                                           step="1" placeholder="0" onchange="calculateTotal()">
                                                    <select name="currencies[]" class="form-select" style="max-width: 70px;" onchange="updatePriceOnCurrencyChange(this)">
                                                        <option value="TRY">₺</option>
                                                        <option value="USD">$</option>
                                                        <option value="EUR">€</option>
                                                    </select>
                                                </div>
                                            </div>
                                            <div class="col-md-3 text-end"></div>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>

                            <!-- Toplam Tutar -->
                            <div class="mt-3 p-3 bg-light rounded">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong><i class="fas fa-calculator"></i> Toplam Tutar:</strong>
                                    <span id="totalAmount" class="fs-4 fw-bold text-primary">0,00 ₺</span>
                                </div>
                            </div>

                            <!-- Ödeme Yöntemi - Sadece Hemşire için -->
                            <?php if ($user['role'] === 'nurse'): ?>
                            <?php 
                            // Mevcut ödeme yöntemini ilk tedaviden al
                            $currentPaymentMethod = '';
                            if (!empty($treatments)) {
                                foreach ($treatments as $t) {
                                    if (!empty($t['payment_method'])) {
                                        $currentPaymentMethod = $t['payment_method'];
                                        break;
                                    }
                                }
                            }
                            ?>
                            <div class="mt-3 p-3 bg-light rounded">
                                <div class="d-flex justify-content-between align-items-center">
                                    <strong><i class="fas fa-credit-card"></i> Ödeme Yöntemi:</strong>
                                    <select name="payment_method" class="form-select" style="max-width: 250px;">
                                        <option value="">- Seçiniz -</option>
                                        <option value="nakit" <?= $currentPaymentMethod === 'nakit' ? 'selected' : '' ?>>💵 Nakit</option>
                                        <option value="kredi_karti" <?= $currentPaymentMethod === 'kredi_karti' ? 'selected' : '' ?>>💳 Kredi Kartı</option>
                                        <option value="transfer" <?= $currentPaymentMethod === 'transfer' ? 'selected' : '' ?>>🏦 Transfer</option>
                                        <option value="nakit_kredi" <?= $currentPaymentMethod === 'nakit_kredi' ? 'selected' : '' ?>>💵💳 Nakit / Kredi Kartı</option>
                                        <option value="nakit_transfer" <?= $currentPaymentMethod === 'nakit_transfer' ? 'selected' : '' ?>>💵🏦 Nakit / Transfer</option>
                                        <option value="kredi_transfer" <?= $currentPaymentMethod === 'kredi_transfer' ? 'selected' : '' ?>>💳🏦 Kredi Kartı / Transfer</option>
                                    </select>
                                </div>
                            </div>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label class="form-label">Teşhis</label>
                            <?php if ($user['role'] === 'hasta_sorumlusu' || $user['role'] === 'nurse'): ?>
                            <textarea class="form-control" rows="3" disabled
                                      style="background-color: #f8f9fa;"><?= htmlspecialchars($treatment['diagnosis'] ?? '') ?></textarea>
                            <input type="hidden" name="diagnosis" value="<?= htmlspecialchars($treatment['diagnosis'] ?? '') ?>">
                            <small class="text-muted"><i class="fas fa-lock"></i> Teşhis alanını sadece doktorlar düzenleyebilir</small>
                            <?php else: ?>
                            <textarea name="diagnosis" class="form-control" rows="3"
                                      placeholder="Teşhis ve bulgular..."><?= htmlspecialchars($treatment['diagnosis'] ?? '') ?></textarea>
                            <?php endif; ?>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><i class="fas fa-user-md"></i> Doktor Notları</label>
                            <?php if ($user['role'] === 'nurse' || $user['role'] === 'hasta_sorumlusu'): ?>
                            <textarea class="form-control" rows="4" disabled
                                      style="background-color: #f8f9fa;"><?= htmlspecialchars($treatment['doctor_notes'] ?? '') ?></textarea>
                            <input type="hidden" name="doctor_notes" value="<?= htmlspecialchars($treatment['doctor_notes'] ?? '') ?>">
                            <small class="text-muted"><i class="fas fa-lock"></i> Doktor notlarını sadece doktorlar düzenleyebilir</small>
                            <?php else: ?>
                            <textarea name="doctor_notes" class="form-control" rows="4"
                                      placeholder="Doktor notları..."><?= htmlspecialchars($treatment['doctor_notes'] ?? '') ?></textarea>
                            <?php endif; ?>
                        </div>

                        <div class="mb-4">
                            <label class="form-label"><i class="fas fa-user-nurse"></i> Hemşire Notları</label>
                            <?php if ($user['role'] === 'hasta_sorumlusu'): ?>
                            <textarea class="form-control" rows="3" disabled
                                      style="background-color: #f8f9fa;"><?= htmlspecialchars($treatment['nurse_notes'] ?? '') ?></textarea>
                            <input type="hidden" name="nurse_notes" value="<?= htmlspecialchars($treatment['nurse_notes'] ?? '') ?>">
                            <small class="text-muted"><i class="fas fa-lock"></i> Hemşire notlarını sadece hemşire ve doktorlar düzenleyebilir</small>
                            <?php else: ?>
                            <textarea name="nurse_notes" class="form-control" rows="3"
                                      placeholder="Hemşire notları..."><?= htmlspecialchars($treatment['nurse_notes'] ?? '') ?></textarea>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex gap-3 flex-wrap">
                            <?php if ($patient['status'] === 'completed'): ?>
                            <button type="submit" name="action" value="reopen_treatment" class="btn btn-warning"
                                    onclick="return confirm('Hastayı tedaviye tekrar almak istediğinize emin misiniz?')">
                                <i class="fas fa-redo"></i> Tedaviye Tekrar Al
                            </button>
                            <?php else: ?>
                            <button type="submit" class="btn btn-primary-custom">
                                <i class="fas fa-save"></i> Kaydet
                            </button>
                            <?php endif; ?>

                            <?php if ($patient['status'] !== 'completed'): ?>
                            <button type="submit" name="action" value="complete_treatment" class="btn btn-success-custom"
                                    onclick="return confirm('Tedaviyi tamamlamak istediğinize emin misiniz?')">
                                <i class="fas fa-check"></i> Tedaviyi Tamamla
                            </button>
                            <?php endif; ?>

                            <?php if ($patient['status'] === 'waiting'): ?>
                            <button type="submit" name="action" value="cancel" class="btn btn-danger-custom"
                                    onclick="return confirm('Hastayı iptal etmek istediğinize emin misiniz?')">
                                <i class="fas fa-times"></i> İptal Et
                            </button>
                            <?php endif; ?>
                        </div>
                    </form>
                </div>

                <?php if ($treatment && ($treatment['started_at'] ?? null)): ?>
                <div class="info-card">
                    <h4 class="card-title"><i class="fas fa-history"></i> Tedavi Geçmişi</h4>
                    <div class="info-grid">
                        <div class="info-item">
                            <label>Başlangıç</label>
                            <span><?= formatDateTime($treatment['started_at']) ?></span>
                        </div>
                        <?php if ($treatment['completed_at'] ?? null): ?>
                        <div class="info-item">
                            <label>Tamamlanma</label>
                            <span><?= formatDateTime($treatment['completed_at']) ?></span>
                        </div>
                        <?php endif; ?>
                        <div class="info-item">
                            <label>Durum</label>
                            <span><?= getStatusBadge($treatment['status']) ?></span>
                        </div>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Tedavi türleri verileri
        const treatmentTypesData = <?= json_encode($treatmentTypes) ?>;

        // Tedavi ortalama fiyatları
        const treatmentAverages = <?= json_encode($treatmentAverages) ?>;

        // Hasta uyruğu
        const patientNationality = '<?= strtolower($patient['nationality'] ?? '') ?>';

        // Uyruğa göre varsayılan para birimi belirleme
        function getDefaultCurrencyByNationality(nationality) {
            const nat = nationality.toLowerCase();

            // EUR ülkeleri
            const eurCountries = ['almanya', 'germany', 'deutschland', 'fransa', 'france', 'italya', 'italy', 'italia',
                                  'ispanya', 'spain', 'hollanda', 'netherlands', 'belçika', 'belgium', 'avusturya', 'austria',
                                  'yunanistan', 'greece', 'portekiz', 'portugal', 'irlanda', 'ireland', 'finlandiya', 'finland',
                                  'avrupa', 'europe', 'eu', 'german', 'french', 'italian', 'spanish', 'dutch'];

            // USD ülkeleri
            const usdCountries = ['amerika', 'usa', 'abd', 'united states', 'amerikan', 'american', 'kanada', 'canada',
                                  'meksika', 'mexico', 'brezilya', 'brazil', 'arjantin', 'argentina', 'kolombiya', 'colombia'];

            // TRY ülkeleri
            const tryCountries = ['türkiye', 'turkey', 'türk', 'turkish', 'kktc', 'kıbrıs', 'cyprus'];

            if (eurCountries.some(c => nat.includes(c))) return 'EUR';
            if (usdCountries.some(c => nat.includes(c))) return 'USD';
            if (tryCountries.some(c => nat.includes(c))) return 'TRY';

            // Varsayılan: TRY
            return 'TRY';
        }

        const defaultCurrency = getDefaultCurrencyByNationality(patientNationality);

        // Sayfa yüklendiğinde toplam hesapla
        document.addEventListener('DOMContentLoaded', function() {
            calculateTotal();
            // Mevcut seçimler için ortalamayı göster
            document.querySelectorAll('.treatment-type-select').forEach(select => {
                showAveragePrice(select);
            });
        });

        // Yeni tedavi satırı ekle
        function addTreatmentRow() {
            const container = document.getElementById('treatmentRows');
            const rows = container.querySelectorAll('.treatment-row');
            const newIndex = rows.length;

            // Tedavi seçeneklerini oluştur
            let optionsHtml = '<option value="">- Seçiniz -</option>';
            treatmentTypesData.forEach(type => {
                optionsHtml += `<option value="${escapeHtml(type.name_tr)}" data-price="${type.base_price}" data-price-eur="${type.base_price_eur || 0}" data-price-usd="${type.base_price_usd || 0}">${escapeHtml(type.name_tr)}</option>`;
            });
            optionsHtml += '<option value="manual">✏️ Elle Tedavi Gir</option>';

            const rowHtml = `
                <div class="treatment-row mb-2" data-index="${newIndex}">
                    <div class="row g-2 align-items-center">
                        <div class="col-md-5">
                            <div class="treatment-type-wrapper">
                                <select name="treatment_types[]" class="form-select treatment-type-select" onchange="updatePrice(this)">
                                    ${optionsHtml}
                                </select>
                                <div class="manual-input-wrapper" style="display: none;">
                                    <input type="text" name="manual_treatment_types[]" class="form-control manual-treatment-input" 
                                           placeholder="Tedavi ismini yazınız...">
                                    <button type="button" class="btn btn-outline-secondary btn-sm ms-2" onclick="switchToDropdown(this)" title="Listeye Dön">
                                        <i class="fas fa-list"></i>
                                    </button>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="input-group">
                                <input type="number" name="prices[]" class="form-control price-input"
                                       step="1" placeholder="0" onchange="calculateTotal()">
                                <select name="currencies[]" class="form-select" style="max-width: 70px;" onchange="updatePriceOnCurrencyChange(this)">
                                    <option value="TRY">₺</option>
                                    <option value="USD">$</option>
                                    <option value="EUR">€</option>
                                </select>
                            </div>
                        </div>
                        <div class="col-md-3 text-end">
                            <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeTreatmentRow(this)">
                                <i class="fas fa-trash"></i>
                            </button>
                        </div>
                    </div>
                </div>
            `;

            container.insertAdjacentHTML('beforeend', rowHtml);
            calculateTotal();
        }

        // Tedavi satırını sil
        function removeTreatmentRow(btn) {
            const row = btn.closest('.treatment-row');
            row.remove();
            calculateTotal();
        }

        // Tedavi türü seçilince fiyatı güncelle
        function updatePrice(select) {
            const selected = select.options[select.selectedIndex];
            const row = select.closest('.treatment-row');
            const wrapper = select.closest('.treatment-type-wrapper');
            const priceInput = row.querySelector('.price-input');
            const currencySelect = row.querySelector('select[name="currencies[]"]');
            const manualWrapper = wrapper.querySelector('.manual-input-wrapper');
            const manualInput = wrapper.querySelector('.manual-treatment-input');

            // Elle tedavi gir seçiliyse dropdown'u gizle, input göster
            if (select.value === 'manual') {
                select.style.display = 'none';
                if (manualWrapper) {
                    manualWrapper.style.display = 'flex';
                }
                if (manualInput) {
                    manualInput.focus();
                }
            } else {
                select.style.display = 'block';
                if (manualWrapper) {
                    manualWrapper.style.display = 'none';
                }
                if (manualInput) {
                    manualInput.value = '';
                }
            }

            // Uyruğa göre fiyat ve para birimi seç
            if (select.value && select.value !== 'manual' && priceInput && currencySelect) {
                const priceTry = parseFloat(selected.dataset.price) || 0;
                const priceEur = parseFloat(selected.dataset.priceEur) || 0;
                const priceUsd = parseFloat(selected.dataset.priceUsd) || 0;

                let selectedPrice = priceTry;
                let selectedCurrency = 'TRY';

                // Uyruğa göre en uygun fiyatı seç
                if (defaultCurrency === 'EUR' && priceEur > 0) {
                    selectedPrice = priceEur;
                    selectedCurrency = 'EUR';
                } else if (defaultCurrency === 'USD' && priceUsd > 0) {
                    selectedPrice = priceUsd;
                    selectedCurrency = 'USD';
                } else if (priceTry > 0) {
                    selectedPrice = priceTry;
                    selectedCurrency = 'TRY';
                }

                priceInput.value = selectedPrice;
                currencySelect.value = selectedCurrency;
                calculateTotal();
            }

            // Ortalama fiyatı göster
            showAveragePrice(select);
        }
        
        // Listeye geri dön
        function switchToDropdown(btn) {
            const wrapper = btn.closest('.treatment-type-wrapper');
            const select = wrapper.querySelector('.treatment-type-select');
            const manualWrapper = wrapper.querySelector('.manual-input-wrapper');
            const manualInput = wrapper.querySelector('.manual-treatment-input');
            
            // Dropdown'ı sıfırla ve göster
            select.value = '';
            select.style.display = 'block';
            
            // Manuel input'ı gizle ve temizle
            if (manualWrapper) {
                manualWrapper.style.display = 'none';
            }
            if (manualInput) {
                manualInput.value = '';
            }
        }

        // Ortalama fiyatı göster
        function showAveragePrice(select) {
            const row = select.closest('.treatment-row');
            const treatmentType = select.value;
            
            // Mevcut ortalama gösterimini temizle
            let avgDiv = row.querySelector('.avg-price-info');
            if (avgDiv) avgDiv.remove();
            
            // Ortalama varsa göster (artık her zaman TL cinsinden)
            if (treatmentType && treatmentAverages[treatmentType]) {
                const avgData = treatmentAverages[treatmentType];
                const avgFormatted = avgData.avg.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
                
                avgDiv = document.createElement('div');
                avgDiv.className = 'avg-price-info';
                avgDiv.innerHTML = `<small class="text-info"><i class="fas fa-chart-line"></i> Son ${avgData.count} tedavi ort: <strong>${avgFormatted} ₺</strong></small>`;
                avgDiv.style.cssText = 'margin-top: 4px; padding-left: 5px;';
                
                // Row'un sonuna ekle (row içindeki row div'den sonra)
                row.appendChild(avgDiv);
            }
        }

        // Para birimi değiştiğinde fiyatı güncelle
        function updatePriceOnCurrencyChange(currencySelect) {
            const row = currencySelect.closest('.treatment-row');
            const treatmentSelect = row.querySelector('.treatment-type-select');
            const priceInput = row.querySelector('.price-input');

            // Tedavi seçili değilse veya manuel girişse sadece toplamı güncelle
            if (!treatmentSelect || !treatmentSelect.value || treatmentSelect.value === 'manual') {
                calculateTotal();
                return;
            }

            const selected = treatmentSelect.options[treatmentSelect.selectedIndex];
            const newCurrency = currencySelect.value;

            const priceTry = parseFloat(selected.dataset.price) || 0;
            const priceEur = parseFloat(selected.dataset.priceEur) || 0;
            const priceUsd = parseFloat(selected.dataset.priceUsd) || 0;

            // Seçilen para birimine göre fiyatı getir
            let newPrice = 0;
            if (newCurrency === 'EUR') {
                newPrice = priceEur > 0 ? priceEur : 0;
            } else if (newCurrency === 'USD') {
                newPrice = priceUsd > 0 ? priceUsd : 0;
            } else {
                newPrice = priceTry > 0 ? priceTry : 0;
            }

            priceInput.value = newPrice;
            calculateTotal();
        }

        // Toplam tutarı hesapla
        function calculateTotal() {
            const priceInputs = document.querySelectorAll('.price-input');
            let totalTRY = 0;
            let totalUSD = 0;
            let totalEUR = 0;

            priceInputs.forEach(input => {
                const price = parseFloat(input.value) || 0;
                const row = input.closest('.treatment-row');
                const currencySelect = row.querySelector('select[name="currencies[]"]');
                const currency = currencySelect ? currencySelect.value : 'TRY';

                switch(currency) {
                    case 'USD': totalUSD += price; break;
                    case 'EUR': totalEUR += price; break;
                    default: totalTRY += price; break;
                }
            });

            // Toplam gösterimi oluştur
            let totalText = [];
            if (totalTRY > 0) totalText.push(formatNumber(totalTRY) + ' ₺');
            if (totalUSD > 0) totalText.push(formatNumber(totalUSD) + ' $');
            if (totalEUR > 0) totalText.push(formatNumber(totalEUR) + ' €');

            document.getElementById('totalAmount').textContent = totalText.length > 0 ? totalText.join(' + ') : '0,00 ₺';
        }

        // Sayı formatlama
        function formatNumber(num) {
            return num.toLocaleString('tr-TR', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        }

        // HTML escape
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
        
        // Hasta formunu yazdır
        function printPatientForm() {
            window.open('print_patient.php?id=<?= $patientId ?>', '_blank', 'width=800,height=600');
        }
    </script>
</body>
</html>
