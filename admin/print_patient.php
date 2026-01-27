<?php
/**
 * Hasta Formu Yazdırma Sayfası
 * Hemşirelerin hastaya imzalatması için yazdırabileceği form
 * KURUMSAL KİMLİK TASARIMI - Antetli kağıt formatında
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();

$db = Database::getInstance();
$user = getCurrentUser();

// Hasta ID kontrolü
$patientId = (int) ($_GET['id'] ?? 0);
if ($patientId <= 0) {
    die('Geçersiz hasta ID');
}

// Hasta bilgilerini getir
$patient = $db->fetch("SELECT * FROM patients WHERE id = ?", [$patientId]);
if (!$patient) {
    die('Hasta bulunamadı');
}

// Türkçe dil dosyasını yükle (alan adları için)
$trLang = require __DIR__ . '/../languages/tr.php';

// Hastanın dil dosyasını yükle (değerler için - cinsiyet, sigara vb.)
$patientLang = $patient['language'] ?? 'tr';
$patientLangFile = __DIR__ . '/../languages/' . $patientLang . '.php';
if (file_exists($patientLangFile)) {
    $valueLang = require $patientLangFile;
} else {
    $valueLang = $trLang;
}

// Türkçe metin döndüren yardımcı fonksiyon (bu dosyaya özel)
function t_print($key)
{
    global $trLang;
    return $trLang[$key] ?? $key;
}

// Dile göre cinsiyet metni (hastanın dilinde) - bu dosyaya özel
function getGenderTextPrint($gender)
{
    global $valueLang;
    $map = [
        'male' => $valueLang['gender_male'] ?? 'Erkek',
        'female' => $valueLang['gender_female'] ?? 'Kadın',
        'other' => $valueLang['gender_other'] ?? 'Diğer'
    ];
    return $map[$gender] ?? ($valueLang['gender_not_specified'] ?? 'Belirtilmemiş');
}

// Dile göre sigara metni (hastanın dilinde) - bu dosyaya özel
function getSmokingTextPrint($smoking)
{
    global $valueLang;
    $map = [
        'yes' => $valueLang['smoking_yes'] ?? 'Evet',
        'no' => $valueLang['smoking_no'] ?? 'Hayır',
        'quit' => $valueLang['smoking_quit'] ?? 'Bıraktım'
    ];
    return $map[$smoking] ?? '-';
}

// Dile göre nasıl ulaştı metni (hastanın dilinde) - bu dosyaya özel
function getHowFoundTextPrint($how)
{
    global $valueLang;
    $map = [
        'social_media' => $valueLang['how_social_media'] ?? 'Sosyal Medya',
        'website' => $valueLang['how_website'] ?? 'Web Sitesi',
        'reference' => $valueLang['how_reference'] ?? 'Referans',
        'recommendation' => $valueLang['how_recommendation'] ?? 'Tavsiye',
        'other' => $valueLang['how_other'] ?? 'Diğer'
    ];
    return $map[$how] ?? '-';
}

// Boş değer metni (Türkçe)
$notSpecified = 'Belirtilmemiş';
?>
<!DOCTYPE html>
<html lang="tr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Hasta Formu - <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></title>
    <style>
        :root {
            --primary-teal: #3d9a9a;
            --dark-teal: #2d7a7a;
            --light-teal: #e8f5f5;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        @page {
            size: A4;
            margin: 0;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 11pt;
            line-height: 1.4;
            color: #333;
            background: white;
            min-height: 100vh;
            position: relative;
        }

        .page-container {
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            position: relative;
            padding: 30px 50px 80px 50px;
        }

        /* Watermark */
        .watermark {
            position: fixed;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            width: 400px;
            height: 400px;
            opacity: 0.06;
            pointer-events: none;
            z-index: 0;
        }

        .watermark svg {
            width: 100%;
            height: 100%;
        }

        /* Header - Logo */
        .print-header {
            text-align: center;
            padding-bottom: 25px;
            margin-bottom: 25px;
            border-bottom: 2px solid var(--primary-teal);
            position: relative;
            z-index: 1;
        }

        .logo-image {
            max-width: 200px;
            height: auto;
            margin-bottom: 10px;
        }

        .form-subtitle {
            margin-top: 15px;
            font-size: 12pt;
            color: #666;
            font-weight: 500;
        }

        /* Content */
        .content {
            flex: 1;
            position: relative;
            z-index: 1;
        }

        .section-title {
            background: var(--primary-teal);
            color: white;
            padding: 8px 15px;
            font-size: 11pt;
            font-weight: 600;
            margin: 20px 0 12px;
            border-radius: 4px;
        }

        .section-title:first-child {
            margin-top: 0;
        }

        .form-section {
            margin-bottom: 15px;
        }

        .form-grid {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 8px 30px;
        }

        .form-row {
            display: flex;
            padding: 6px 0;
            border-bottom: 1px dotted #ddd;
        }

        .form-row.full-width {
            grid-column: 1 / -1;
        }

        .form-label {
            width: 140px;
            font-weight: 600;
            color: var(--dark-teal);
            flex-shrink: 0;
            font-size: 10pt;
        }

        .form-value {
            flex: 1;
            font-size: 10pt;
        }

        .form-value.empty {
            color: #999;
            font-style: italic;
        }

        .health-warning {
            background: #fff8e6;
            border-left: 3px solid #f0ad4e;
            padding: 10px 12px;
            margin: 10px 0;
            border-radius: 0 4px 4px 0;
        }

        .health-warning .label {
            font-weight: 600;
            color: #8a6d3b;
            margin-bottom: 4px;
            font-size: 10pt;
        }

        .health-warning .value {
            font-size: 10pt;
        }

        /* Signature Section */
        .signature-section {
            margin-top: 30px;
            page-break-inside: avoid;
        }

        .consent-text {
            font-size: 9pt;
            line-height: 1.5;
            text-align: justify;
            margin-bottom: 20px;
            padding: 12px 15px;
            border: 1px solid #ddd;
            background: #fafafa;
            border-radius: 4px;
        }

        .signature-box {
            display: flex;
            justify-content: space-between;
            margin-top: 25px;
        }

        .signature-area {
            width: 45%;
            text-align: center;
        }

        .signature-line {
            border-top: 1px solid #333;
            margin-top: 50px;
            padding-top: 8px;
            font-size: 9pt;
            font-weight: 600;
        }

        .date-line {
            margin-top: 8px;
            font-size: 9pt;
            color: #666;
        }

        /* Footer */
        .footer-bar {
            position: fixed;
            bottom: 0;
            left: 0;
            right: 0;
            height: 25px;
            background: var(--primary-teal);
        }

        .footer-info {
            text-align: center;
            font-size: 8pt;
            color: #999;
            margin-top: 20px;
            padding-bottom: 30px;
        }

        /* Print Button */
        .no-print {
            position: fixed;
            top: 20px;
            right: 20px;
            display: flex;
            gap: 10px;
            z-index: 1000;
        }

        .btn {
            padding: 10px 20px;
            border: none;
            border-radius: 6px;
            cursor: pointer;
            font-size: 13px;
            display: flex;
            align-items: center;
            gap: 6px;
        }

        .btn-print {
            background: var(--primary-teal);
            color: white;
        }

        .btn-print:hover {
            background: var(--dark-teal);
        }

        .btn-close {
            background: #6c757d;
            color: white;
        }

        @media print {
            .no-print {
                display: none !important;
            }

            body {
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            .page-container {
                padding-bottom: 40px;
            }

            .footer-bar {
                position: fixed;
                bottom: 0;
            }
        }
    </style>
</head>

<body>
    <!-- Watermark -->
    <div class="watermark">
        <svg viewBox="0 0 200 200" fill="none" xmlns="http://www.w3.org/2000/svg">
            <path
                d="M100 20 C60 40, 40 80, 50 120 C55 140, 70 160, 100 180 C130 160, 145 140, 150 120 C160 80, 140 40, 100 20 Z"
                fill="#3d9a9a" />
            <path
                d="M100 30 C80 50, 75 90, 85 120 C90 135, 95 150, 100 165 C105 150, 110 135, 115 120 C125 90, 120 50, 100 30 Z"
                fill="#2d7a7a" />
        </svg>
    </div>

    <!-- No Print Buttons -->
    <div class="no-print">
        <button class="btn btn-close" onclick="window.close()">✕ Kapat</button>
        <button class="btn btn-print" onclick="window.print()">🖨️ Yazdır</button>
    </div>

    <div class="page-container">
        <!-- Header with Logo -->
        <div class="print-header">
            <img src="../assets/logo.png" alt="Op. Dr. Feridun Elmas" class="logo-image">
            <div class="form-subtitle">Muayene Öncesi Bilgi Formu</div>
        </div>

        <!-- Content -->
        <div class="content">
            <!-- Kişisel Bilgiler -->
            <div class="section-title">📋 Kişisel Bilgiler</div>
            <div class="form-section">
                <div class="form-grid">
                    <div class="form-row">
                        <div class="form-label">Adı:</div>
                        <div class="form-value"><?= htmlspecialchars($patient['first_name']) ?></div>
                    </div>
                    <div class="form-row">
                        <div class="form-label">Soyadı:</div>
                        <div class="form-value"><?= htmlspecialchars($patient['last_name']) ?></div>
                    </div>
                    <div class="form-row">
                        <div class="form-label">Telefon:</div>
                        <div class="form-value"><?= htmlspecialchars($patient['phone']) ?></div>
                    </div>
                    <div class="form-row">
                        <div class="form-label">E-posta:</div>
                        <div class="form-value <?= empty($patient['email']) ? 'empty' : '' ?>">
                            <?= htmlspecialchars($patient['email'] ?: $notSpecified) ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-label">Uyruk:</div>
                        <div class="form-value"><?= htmlspecialchars($patient['nationality'] ?: $notSpecified) ?></div>
                    </div>
                    <div class="form-row">
                        <div class="form-label">Doğum Tarihi:</div>
                        <div class="form-value <?= empty($patient['birth_date']) ? 'empty' : '' ?>">
                            <?= $patient['birth_date'] ? formatDate($patient['birth_date']) : $notSpecified ?>
                        </div>
                    </div>
                    <div class="form-row">
                        <div class="form-label">Cinsiyet:</div>
                        <div class="form-value"><?= getGenderTextPrint($patient['gender']) ?></div>
                    </div>
                    <div class="form-row">
                        <div class="form-label">Bizi Nasıl Buldunuz:</div>
                        <div class="form-value"><?= getHowFoundTextPrint($patient['how_found']) ?></div>
                    </div>
                    <?php if ($patient['address']): ?>
                        <div class="form-row full-width">
                            <div class="form-label">Adres:</div>
                            <div class="form-value"><?= nl2br(htmlspecialchars($patient['address'])) ?></div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Sağlık Bilgileri -->
            <div class="section-title">🏥 Sağlık Bilgileri</div>
            <div class="form-section">
                <?php if ($patient['chronic_diseases']): ?>
                    <div class="health-warning">
                        <div class="label">⚠️ Kronik Hastalıklar:</div>
                        <div class="value"><?= nl2br(htmlspecialchars($patient['chronic_diseases'])) ?></div>
                    </div>
                <?php endif; ?>

                <div class="form-grid">
                    <div class="form-row">
                        <div class="form-label">Sigara Kullanımı:</div>
                        <div class="form-value">
                            <?= getSmokingTextPrint($patient['smoking']) ?>
                            <?php if ($patient['smoking'] === 'yes' && !empty($patient['smoking_quantity'])): ?>
                                (Günde <?= htmlspecialchars($patient['smoking_quantity']) ?> adet)
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <?php if (!empty($patient['allergic_reactions'])): ?>
                    <div class="health-warning">
                        <div class="label">⚠️ Alerjik Reaksiyonlar:</div>
                        <div class="value"><?= nl2br(htmlspecialchars($patient['allergic_reactions'])) ?></div>
                    </div>
                <?php endif; ?>

                <?php if ($patient['medications']): ?>
                    <div class="form-grid">
                        <div class="form-row full-width">
                            <div class="form-label">Kullandığı İlaçlar:</div>
                            <div class="form-value"><?= nl2br(htmlspecialchars($patient['medications'])) ?></div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($patient['past_surgeries']): ?>
                    <div class="form-grid">
                        <div class="form-row full-width">
                            <div class="form-label">Geçirdiği Ameliyatlar:</div>
                            <div class="form-value"><?= nl2br(htmlspecialchars($patient['past_surgeries'])) ?></div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($patient['additional_notes']): ?>
                    <div class="form-grid">
                        <div class="form-row full-width">
                            <div class="form-label">Ek Notlar:</div>
                            <div class="form-value"><?= nl2br(htmlspecialchars($patient['additional_notes'])) ?></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Onay ve İmza -->
            <div class="signature-section">
                <div class="section-title">✍️ Hasta Onayı ve İmza</div>
                <div class="consent-text">
                    Yukarıda belirtilen bilgilerin doğru olduğunu, tedavi sürecim hakkında bilgilendirildiğimi ve
                    kişisel verilerimin
                    <strong>Op. Dr. Feridun Elmas Plastik ve Estetik Cerrahi Kliniği</strong> tarafından tedavi sürecim
                    kapsamında
                    işlenmesine onay verdiğimi beyan ederim.
                </div>

                <div class="signature-box">
                    <div class="signature-area">
                        <div class="signature-line">Hasta Adı Soyadı ve İmzası</div>
                        <div class="date-line">Tarih: <?= date('d.m.Y') ?></div>
                    </div>
                    <div class="signature-area">
                        <div class="signature-line">Klinik Yetkilisi</div>
                        <div class="date-line">Tarih: <?= date('d.m.Y') ?></div>
                    </div>
                </div>
            </div>

            <div class="footer-info">
                Form Oluşturma: <?= formatDateTime($patient['created_at']) ?> | Kayıt No: #<?= $patient['id'] ?>
            </div>
        </div>
    </div>

    <!-- Footer Bar -->
    <div class="footer-bar"></div>
</body>

</html>