<?php
/**
 * Hasta Formu Yazdırma Sayfası
 * Hemşirelerin hastaya imzalatması için yazdırabileceği form
 * Hastanın formu doldurduğu dilde gösterilir
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();

$db = Database::getInstance();
$user = getCurrentUser();

// Hasta ID kontrolü
$patientId = (int)($_GET['id'] ?? 0);
if ($patientId <= 0) {
    die('Geçersiz hasta ID');
}

// Hasta bilgilerini getir
$patient = $db->fetch("SELECT * FROM patients WHERE id = ?", [$patientId]);
if (!$patient) {
    die('Hasta bulunamadı');
}

// Hastanın dilini al ve dil dosyasını yükle
$patientLang = $patient['language'] ?? 'tr';
$langFile = __DIR__ . '/../languages/' . $patientLang . '.php';
if (file_exists($langFile)) {
    $lang = require $langFile;
} else {
    $lang = require __DIR__ . '/../languages/tr.php';
}

// Dile göre metin döndüren yardımcı fonksiyon
function t($key, $lang) {
    return $lang[$key] ?? $key;
}

// Dile göre cinsiyet metni
function getGenderTextByLang($gender, $lang) {
    $map = [
        'male' => t('gender_male', $lang),
        'female' => t('gender_female', $lang),
        'other' => t('gender_other', $lang)
    ];
    return $map[$gender] ?? t('gender_not_specified', $lang);
}

// Dile göre sigara metni
function getSmokingTextByLang($smoking, $lang) {
    $map = [
        'yes' => t('smoking_yes', $lang),
        'no' => t('smoking_no', $lang),
        'quit' => t('smoking_quit', $lang)
    ];
    return $map[$smoking] ?? '-';
}

// Dile göre nasıl ulaştı metni
function getHowFoundTextByLang($how, $lang) {
    $map = [
        'social_media' => t('how_social_media', $lang),
        'website' => t('how_website', $lang),
        'reference' => t('how_reference', $lang),
        'recommendation' => t('how_recommendation', $lang),
        'other' => t('how_other', $lang)
    ];
    return $map[$how] ?? '-';
}

// Dil yönü (RTL için Arapça)
$isRTL = $patientLang === 'ar';
$dirAttr = $isRTL ? 'rtl' : 'ltr';

// Onay metinleri dile göre
$consentTexts = [
    'tr' => 'Yukarıda belirtilen bilgilerin doğru olduğunu, tedavi sürecim hakkında bilgilendirildiğimi ve kişisel verilerimin Op. Dr. Feridun Elmas Plastik ve Estetik Cerrahi Kliniği tarafından tedavi sürecim kapsamında işlenmesine onay verdiğimi beyan ederim.',
    'en' => 'I confirm that the information provided above is accurate, that I have been informed about my treatment process, and that I consent to the processing of my personal data by Op. Dr. Feridun Elmas Plastic and Aesthetic Surgery Clinic within the scope of my treatment.',
    'de' => 'Ich bestätige, dass die oben genannten Informationen korrekt sind, dass ich über meinen Behandlungsprozess informiert wurde und dass ich der Verarbeitung meiner persönlichen Daten durch die Op. Dr. Feridun Elmas Klinik für Plastische und Ästhetische Chirurgie im Rahmen meiner Behandlung zustimme.',
    'fr' => 'Je confirme que les informations fournies ci-dessus sont exactes, que j\'ai été informé(e) de mon processus de traitement et que je consens au traitement de mes données personnelles par la Clinique de Chirurgie Plastique et Esthétique Op. Dr. Feridun Elmas dans le cadre de mon traitement.',
    'ru' => 'Подтверждаю, что указанная выше информация верна, что я был(а) проинформирован(а) о процессе лечения и даю согласие на обработку моих персональных данных клиникой пластической и эстетической хирургии Op. Dr. Feridun Elmas в рамках моего лечения.',
    'ar' => 'أؤكد أن المعلومات المذكورة أعلاه صحيحة، وأنني قد تم إبلاغي بعملية العلاج الخاصة بي، وأوافق على معالجة بياناتي الشخصية من قبل عيادة الدكتور فريدون إلماس للجراحة التجميلية في نطاق علاجي.',
    'it' => 'Confermo che le informazioni fornite sopra sono accurate, che sono stato informato sul mio processo di trattamento e che acconsento al trattamento dei miei dati personali da parte della Clinica di Chirurgia Plastica ed Estetica Op. Dr. Feridun Elmas nell\'ambito del mio trattamento.'
];

$signatureTexts = [
    'tr' => ['patient' => 'Hasta Adı Soyadı ve İmzası', 'clinic' => 'Klinik Yetkilisi', 'date' => 'Tarih'],
    'en' => ['patient' => 'Patient Name and Signature', 'clinic' => 'Clinic Representative', 'date' => 'Date'],
    'de' => ['patient' => 'Name und Unterschrift des Patienten', 'clinic' => 'Klinikvertreter', 'date' => 'Datum'],
    'fr' => ['patient' => 'Nom et Signature du Patient', 'clinic' => 'Représentant de la Clinique', 'date' => 'Date'],
    'ru' => ['patient' => 'ФИО и подпись пациента', 'clinic' => 'Представитель клиники', 'date' => 'Дата'],
    'ar' => ['patient' => 'اسم المريض وتوقيعه', 'clinic' => 'ممثل العيادة', 'date' => 'التاريخ'],
    'it' => ['patient' => 'Nome e Firma del Paziente', 'clinic' => 'Rappresentante della Clinica', 'date' => 'Data']
];

$consentText = $consentTexts[$patientLang] ?? $consentTexts['en'];
$signText = $signatureTexts[$patientLang] ?? $signatureTexts['en'];

// Boş değer metni
$notSpecifiedTexts = [
    'tr' => 'Belirtilmemiş',
    'en' => 'Not specified',
    'de' => 'Nicht angegeben',
    'fr' => 'Non spécifié',
    'ru' => 'Не указано',
    'ar' => 'غير محدد',
    'it' => 'Non specificato'
];
$notSpecified = $notSpecifiedTexts[$patientLang] ?? $notSpecifiedTexts['en'];
?>
<!DOCTYPE html>
<html lang="<?= $patientLang ?>" dir="<?= $dirAttr ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= t('patient_form', $lang) ?> - <?= htmlspecialchars($patient['first_name'] . ' ' . $patient['last_name']) ?></title>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            font-size: 12pt;
            line-height: 1.4;
            color: #333;
            padding: 20px;
            background: white;
            direction: <?= $dirAttr ?>;
        }

        .print-header {
            text-align: center;
            border-bottom: 2px solid #0e3055;
            padding-bottom: 15px;
            margin-bottom: 20px;
        }

        .print-header h1 {
            color: #0e3055;
            font-size: 18pt;
            margin-bottom: 5px;
        }

        .print-header p {
            color: #666;
            font-size: 10pt;
        }

        .form-title {
            background: #0e3055;
            color: white;
            padding: 8px 15px;
            font-size: 12pt;
            font-weight: bold;
            margin: 20px 0 10px;
        }

        .form-section {
            border: 1px solid #ddd;
            padding: 15px;
            margin-bottom: 15px;
        }

        .form-row {
            display: flex;
            margin-bottom: 10px;
            border-bottom: 1px dotted #ccc;
            padding-bottom: 8px;
        }

        .form-row:last-child {
            border-bottom: none;
            margin-bottom: 0;
            padding-bottom: 0;
        }

        .form-label {
            width: 180px;
            font-weight: bold;
            color: #0e3055;
            flex-shrink: 0;
        }

        .form-value {
            flex: 1;
        }

        .form-value.empty {
            color: #999;
            font-style: italic;
        }

        .health-warning {
            background: #fff3cd;
            border-<?= $isRTL ? 'right' : 'left' ?>: 4px solid #ffc107;
            padding: 10px;
            margin: 10px 0;
        }

        .health-warning .label {
            font-weight: bold;
            color: #856404;
        }

        .signature-section {
            margin-top: 40px;
            page-break-inside: avoid;
        }

        .signature-box {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
        }

        .signature-area {
            width: 45%;
            text-align: center;
        }

        .signature-line {
            border-top: 1px solid #333;
            margin-top: 60px;
            padding-top: 5px;
            font-size: 10pt;
        }

        .date-line {
            margin-top: 10px;
            font-size: 10pt;
        }

        .consent-text {
            font-size: 10pt;
            line-height: 1.6;
            text-align: justify;
            margin-bottom: 20px;
            padding: 15px;
            border: 1px solid #ddd;
            background: #f9f9f9;
        }

        .print-btn {
            position: fixed;
            top: 20px;
            <?= $isRTL ? 'left' : 'right' ?>: 20px;
            background: #0e3055;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .print-btn:hover {
            background: #1a4a7a;
        }

        .close-btn {
            position: fixed;
            top: 20px;
            <?= $isRTL ? 'left' : 'right' ?>: 140px;
            background: #6c757d;
            color: white;
            border: none;
            padding: 12px 24px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
        }

        @media print {
            .print-btn, .close-btn {
                display: none !important;
            }

            body {
                padding: 0;
            }

            .form-section {
                page-break-inside: avoid;
            }
        }
    </style>
</head>
<body>
    <button class="close-btn" onclick="window.close()">✕</button>
    <button class="print-btn" onclick="window.print()">
        🖨️ Print
    </button>

    <div class="print-header">
        <h1>Op. Dr. Feridun Elmas</h1>
        <p><?= t('app_name', $lang) ?> - <?= t('patient_form', $lang) ?></p>
    </div>

    <!-- Kişisel Bilgiler -->
    <div class="form-title">📋 <?= t('personal_info', $lang) ?></div>
    <div class="form-section">
        <div class="form-row">
            <div class="form-label"><?= t('first_name', $lang) ?>:</div>
            <div class="form-value"><?= htmlspecialchars($patient['first_name']) ?></div>
        </div>
        <div class="form-row">
            <div class="form-label"><?= t('last_name', $lang) ?>:</div>
            <div class="form-value"><?= htmlspecialchars($patient['last_name']) ?></div>
        </div>
        <div class="form-row">
            <div class="form-label"><?= t('phone', $lang) ?>:</div>
            <div class="form-value"><?= htmlspecialchars($patient['phone']) ?></div>
        </div>
        <div class="form-row">
            <div class="form-label"><?= t('email', $lang) ?>:</div>
            <div class="form-value <?= empty($patient['email']) ? 'empty' : '' ?>"><?= htmlspecialchars($patient['email'] ?: $notSpecified) ?></div>
        </div>
        <div class="form-row">
            <div class="form-label"><?= t('nationality', $lang) ?>:</div>
            <div class="form-value"><?= htmlspecialchars($patient['nationality'] ?: $notSpecified) ?></div>
        </div>
        <div class="form-row">
            <div class="form-label"><?= t('birth_date', $lang) ?>:</div>
            <div class="form-value <?= empty($patient['birth_date']) ? 'empty' : '' ?>"><?= $patient['birth_date'] ? formatDate($patient['birth_date']) : $notSpecified ?></div>
        </div>
        <div class="form-row">
            <div class="form-label"><?= t('gender', $lang) ?>:</div>
            <div class="form-value"><?= getGenderTextByLang($patient['gender'], $lang) ?></div>
        </div>
        <div class="form-row">
            <div class="form-label"><?= t('how_found', $lang) ?>:</div>
            <div class="form-value"><?= getHowFoundTextByLang($patient['how_found'], $lang) ?></div>
        </div>
        <?php if ($patient['address']): ?>
        <div class="form-row">
            <div class="form-label"><?= t('address', $lang) ?>:</div>
            <div class="form-value"><?= nl2br(htmlspecialchars($patient['address'])) ?></div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Sağlık Bilgileri -->
    <div class="form-title">🏥 <?= t('health_info', $lang) ?></div>
    <div class="form-section">
        <?php if ($patient['chronic_diseases']): ?>
        <div class="health-warning">
            <div class="label">⚠️ <?= t('chronic_diseases', $lang) ?>:</div>
            <div><?= nl2br(htmlspecialchars($patient['chronic_diseases'])) ?></div>
        </div>
        <?php endif; ?>

        <div class="form-row">
            <div class="form-label"><?= t('smoking', $lang) ?>:</div>
            <div class="form-value"><?= getSmokingTextByLang($patient['smoking'], $lang) ?></div>
        </div>

        <?php if ($patient['medications']): ?>
        <div class="form-row">
            <div class="form-label"><?= t('medications', $lang) ?>:</div>
            <div class="form-value"><?= nl2br(htmlspecialchars($patient['medications'])) ?></div>
        </div>
        <?php endif; ?>

        <?php if ($patient['past_surgeries']): ?>
        <div class="form-row">
            <div class="form-label"><?= t('past_surgeries', $lang) ?>:</div>
            <div class="form-value"><?= nl2br(htmlspecialchars($patient['past_surgeries'])) ?></div>
        </div>
        <?php endif; ?>

        <?php if ($patient['additional_notes']): ?>
        <div class="form-row">
            <div class="form-label"><?= t('additional_notes', $lang) ?>:</div>
            <div class="form-value"><?= nl2br(htmlspecialchars($patient['additional_notes'])) ?></div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Onay ve İmza -->
    <div class="signature-section">
        <div class="form-title">✍️ <?= $patientLang === 'tr' ? 'Hasta Onayı' : ($patientLang === 'ar' ? 'موافقة المريض' : 'Patient Consent') ?></div>
        <div class="consent-text">
            <?= $consentText ?>
        </div>

        <div class="signature-box">
            <div class="signature-area">
                <div class="signature-line"><?= $signText['patient'] ?></div>
                <div class="date-line"><?= $signText['date'] ?>: <?= date('d.m.Y') ?></div>
            </div>
            <div class="signature-area">
                <div class="signature-line"><?= $signText['clinic'] ?></div>
                <div class="date-line"><?= $signText['date'] ?>: <?= date('d.m.Y') ?></div>
            </div>
        </div>
    </div>

    <div style="margin-top: 30px; text-align: center; font-size: 9pt; color: #999;">
        <?= formatDateTime($patient['created_at']) ?> | #<?= $patient['id'] ?>
    </div>
</body>
</html>
