<?php
/**
 * Hasta Kayıt Formu
 * Çok dilli hasta bilgi toplama
 * SADECE YETKİLİ CİHAZLARDAN ERİŞİM
 */

require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/config/database.php';

// Cihaz kontrolü (kullanıcı girişi YOK, sadece cihaz kontrolü)
$db = Database::getInstance();
$fingerprint = getDeviceFingerprint();

// Bu cihaz onaylı mı kontrol et
$device = $db->fetch(
    "SELECT * FROM authorized_devices 
     WHERE device_fingerprint = ? AND status = 'approved'",
    [$fingerprint]
);

if (!$device) {
    // Yetkisiz cihaz - hasta.php'ye yönlendir (orada hata gösterilir)
    redirect('hasta.php');
}

// Son kullanım zamanını güncelle
$db->update(
    'authorized_devices',
    ['last_used_at' => date('Y-m-d H:i:s')],
    'id = ?',
    [$device['id']]
);

$lang = getLanguage();
$translations = loadLanguage($lang);
$direction = getDirection();
$isRTL = isRTL();

// Form gönderildi mi?
$success = false;
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF kontrolü
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        $error = 'Güvenlik hatası. Lütfen sayfayı yenileyip tekrar deneyin.';
    } else {
        try {
            $db = Database::getInstance();

            $data = [
                'first_name' => sanitize($_POST['first_name'] ?? ''),
                'last_name' => sanitize($_POST['last_name'] ?? ''),
                'address' => sanitize($_POST['address'] ?? ''),
                'phone' => sanitize($_POST['phone'] ?? ''),
                'email' => sanitize($_POST['email'] ?? ''),
                'nationality' => sanitize($_POST['nationality'] ?? ''),
                'birth_date' => $_POST['birth_date'] ?? null,
                'gender' => $_POST['gender'] ?? 'not_specified',
                'chronic_diseases' => sanitize($_POST['chronic_diseases'] ?? ''),
                'allergic_reactions' => sanitize($_POST['allergic_reactions'] ?? ''),
                'smoking' => $_POST['smoking'] ?? 'no',
                'smoking_quantity' => !empty($_POST['smoking_quantity']) ? (int) $_POST['smoking_quantity'] : null,
                'medications' => sanitize($_POST['medications'] ?? ''),
                'past_surgeries' => sanitize($_POST['past_surgeries'] ?? ''),
                'how_found' => $_POST['how_found'] ?? 'other',
                'additional_notes' => sanitize($_POST['additional_notes'] ?? ''),
                'language' => $lang,
                'status' => 'waiting'
            ];

            $db->insert('patients', $data);
            $success = true;
        } catch (Exception $e) {
            $error = 'Bir hata oluştu. Lütfen tekrar deneyin.';
        }
    }
}

// Çeviri fonksiyonu için kısayol
function t($key)
{
    return __($key);
}
?>
<!DOCTYPE html>
<html lang="<?= $lang ?>" dir="<?= $direction ?>">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title><?= t('patient_form') ?> - <?= t('app_name') ?></title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/css/select2.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/flag-icons@7.1.0/css/flag-icons.min.css" rel="stylesheet">
    <?php if ($isRTL): ?>
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css" rel="stylesheet">
    <?php endif; ?>
    <style>
        :root {
            --primary-color: #0e3055;
            --secondary-color: #65bdc2;
            --accent-color: #f8f9fa;
            --border-radius: 12px;
        }

        * {
            box-sizing: border-box;
        }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #f5f7fa 0%, #e4e8ec 100%);
            min-height: 100vh;
            padding: 20px;
            margin: 0;
        }

        .form-container {
            max-width: 800px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
            overflow: hidden;
        }

        .form-header {
            background: linear-gradient(135deg, var(--primary-color) 0%, #1a4a7a 100%);
            color: white;
            padding: 30px;
            text-align: center;
        }

        .form-header h1 {
            font-size: 24px;
            font-weight: 600;
            margin: 0 0 10px 0;
        }

        .form-header p {
            margin: 0;
            opacity: 0.9;
            font-size: 14px;
        }

        .form-body {
            padding: 30px;
        }

        .section-title {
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

        .section-title i {
            color: var(--secondary-color);
        }

        .form-section {
            margin-bottom: 30px;
        }

        .form-label {
            font-weight: 500;
            color: #333;
            margin-bottom: 8px;
        }

        .form-control,
        .form-select {
            border-radius: var(--border-radius);
            border: 2px solid #e0e0e0;
            padding: 12px 16px;
            font-size: 16px;
            transition: all 0.3s ease;
        }

        .form-control:focus,
        .form-select:focus {
            border-color: var(--secondary-color);
            box-shadow: 0 0 0 3px rgba(101, 189, 194, 0.2);
        }

        .form-control::placeholder {
            color: #aaa;
        }

        textarea.form-control {
            min-height: 100px;
            resize: vertical;
        }

        .btn-submit {
            background: linear-gradient(135deg, var(--secondary-color) 0%, #4aa8ad 100%);
            border: none;
            color: white;
            padding: 16px 40px;
            font-size: 18px;
            font-weight: 600;
            border-radius: var(--border-radius);
            cursor: pointer;
            transition: all 0.3s ease;
            width: 100%;
            margin-top: 20px;
        }

        .btn-submit:hover {
            background: linear-gradient(135deg, #4aa8ad 0%, var(--secondary-color) 100%);
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(101, 189, 194, 0.3);
        }

        .back-link {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            color: #666;
            text-decoration: none;
            margin-bottom: 20px;
            font-size: 14px;
        }

        .back-link:hover {
            color: var(--secondary-color);
        }

        /* Success Screen */
        .success-screen {
            text-align: center;
            padding: 60px 30px;
        }

        .success-icon {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, var(--secondary-color) 0%, #4aa8ad 100%);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 30px;
        }

        .success-icon i {
            font-size: 50px;
            color: white;
        }

        .success-title {
            font-size: 28px;
            color: var(--primary-color);
            margin-bottom: 15px;
        }

        .success-message {
            color: #666;
            font-size: 16px;
            max-width: 400px;
            margin: 0 auto 30px;
        }

        .btn-new-form {
            background: var(--primary-color);
            color: white;
            padding: 12px 30px;
            border-radius: var(--border-radius);
            text-decoration: none;
            display: inline-block;
            transition: all 0.3s ease;
        }

        .btn-new-form:hover {
            background: #1a4a7a;
            color: white;
        }

        /* Responsive */
        @media (max-width: 768px) {
            .form-body {
                padding: 20px;
            }

            .form-header {
                padding: 20px;
            }

            .form-header h1 {
                font-size: 20px;
            }
        }

        /* Radio/Checkbox styling */
        .form-check {
            padding: 12px 16px;
            margin-bottom: 8px;
            border: 2px solid #e0e0e0;
            border-radius: var(--border-radius);
            transition: all 0.3s ease;
        }

        .form-check:hover {
            border-color: var(--secondary-color);
            background: rgba(101, 189, 194, 0.05);
        }

        .form-check-input:checked~.form-check-label {
            color: var(--primary-color);
            font-weight: 500;
        }

        .form-check-input:checked {
            background-color: var(--secondary-color);
            border-color: var(--secondary-color);
        }

        /* Animation */
        @keyframes fadeIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }

            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .form-container {
            animation: fadeIn 0.5s ease-out;
        }

        .required-star {
            color: #dc3545;
        }

        /* Phone Input Styles */
        .phone-input-container {
            display: flex;
            gap: 10px;
            align-items: center;
        }

        .country-code-wrapper {
            width: 200px;
        }

        .select2-container--default .select2-selection--single {
            height: 48px;
            border: 2px solid #e0e0e0;
            border-radius: var(--border-radius);
            padding: 8px 12px;
        }

        .select2-container--default .select2-selection--single .select2-selection__rendered {
            line-height: 28px;
            padding-left: 0;
        }

        .select2-container--default .select2-selection--single .select2-selection__arrow {
            height: 46px;
        }

        .select2-results__option {
            padding: 8px 12px;
        }

        .country-option {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .country-option .fi {
            font-size: 20px;
            border-radius: 2px;
        }

        .country-option .country-name {
            flex: 1;
            font-size: 14px;
        }

        .country-option .country-code {
            font-weight: 600;
            color: var(--secondary-color);
        }

        .phone-number-input {
            flex: 1;
        }
    </style>
</head>

<body>
    <div class="form-container">
        <?php if ($success): ?>
            <!-- Başarı Ekranı -->
            <div class="success-screen">
                <div class="success-icon">
                    <i class="fas fa-check"></i>
                </div>
                <h2 class="success-title"><?= t('thank_you') ?></h2>
                <p class="success-message"><?= t('form_success') ?></p>
                <a href="hasta.php" class="btn-new-form">
                    <i class="fas fa-home"></i> <?= t('back') ?>
                </a>
            </div>
        <?php else: ?>
            <!-- Form Header -->
            <div class="form-header">
                <h1><i class="fas fa-clipboard-list"></i> <?= t('patient_form') ?></h1>
                <p><?= t('welcome_message') ?></p>
            </div>

            <!-- Form Body -->
            <div class="form-body">
                <a href="hasta.php" class="back-link">
                    <i class="fas fa-arrow-<?= $isRTL ? 'right' : 'left' ?>"></i> <?= t('back') ?>
                </a>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= $error ?></div>
                <?php endif; ?>

                <form method="POST" action="" id="patientForm">
                    <?= csrf_field() ?>

                    <!-- Kişisel Bilgiler -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-user"></i> <?= t('personal_info') ?>
                        </h3>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= t('first_name') ?> <span
                                        class="required-star">*</span></label>
                                <input type="text" name="first_name" class="form-control"
                                    placeholder="<?= t('placeholder_name') ?>" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= t('last_name') ?> <span class="required-star">*</span></label>
                                <input type="text" name="last_name" class="form-control"
                                    placeholder="<?= t('placeholder_surname') ?>" required>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= t('birth_date') ?></label>
                                <input type="date" name="birth_date" class="form-control">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= t('nationality') ?></label>
                                <select name="nationality" class="form-select" id="nationalitySelect">
                                    <option value=""><?= t('please_select') ?></option>
                                    <option value="TR">Türkiye (TR)</option>
                                    <option value="DE">Almanya (DE)</option>
                                    <option value="US">Amerika Birleşik Devletleri (US)</option>
                                    <option value="GB">Birleşik Krallık (GB)</option>
                                    <option value="FR">Fransa (FR)</option>
                                    <option value="IT">İtalya (IT)</option>
                                    <option value="ES">İspanya (ES)</option>
                                    <option value="NL">Hollanda (NL)</option>
                                    <option value="BE">Belçika (BE)</option>
                                    <option value="AT">Avusturya (AT)</option>
                                    <option value="CH">İsviçre (CH)</option>
                                    <option value="RU">Rusya (RU)</option>
                                    <option value="UA">Ukrayna (UA)</option>
                                    <option value="PL">Polonya (PL)</option>
                                    <option value="RO">Romanya (RO)</option>
                                    <option value="BG">Bulgaristan (BG)</option>
                                    <option value="GR">Yunanistan (GR)</option>
                                    <option value="CZ">Çekya (CZ)</option>
                                    <option value="SE">İsveç (SE)</option>
                                    <option value="NO">Norveç (NO)</option>
                                    <option value="DK">Danimarka (DK)</option>
                                    <option value="FI">Finlandiya (FI)</option>
                                    <option value="PT">Portekiz (PT)</option>
                                    <option value="IE">İrlanda (IE)</option>
                                    <option value="HU">Macaristan (HU)</option>
                                    <option value="SK">Slovakya (SK)</option>
                                    <option value="HR">Hırvatistan (HR)</option>
                                    <option value="RS">Sırbistan (RS)</option>
                                    <option value="SI">Slovenya (SI)</option>
                                    <option value="BA">Bosna Hersek (BA)</option>
                                    <option value="AL">Arnavutluk (AL)</option>
                                    <option value="MK">Kuzey Makedonya (MK)</option>
                                    <option value="ME">Karadağ (ME)</option>
                                    <option value="XK">Kosova (XK)</option>
                                    <option value="MD">Moldova (MD)</option>
                                    <option value="BY">Belarus (BY)</option>
                                    <option value="LT">Litvanya (LT)</option>
                                    <option value="LV">Letonya (LV)</option>
                                    <option value="EE">Estonya (EE)</option>
                                    <option value="GE">Gürcistan (GE)</option>
                                    <option value="AM">Ermenistan (AM)</option>
                                    <option value="AZ">Azerbaycan (AZ)</option>
                                    <option value="KZ">Kazakistan (KZ)</option>
                                    <option value="UZ">Özbekistan (UZ)</option>
                                    <option value="TM">Türkmenistan (TM)</option>
                                    <option value="KG">Kırgızistan (KG)</option>
                                    <option value="TJ">Tacikistan (TJ)</option>
                                    <option value="SA">Suudi Arabistan (SA)</option>
                                    <option value="AE">Birleşik Arap Emirlikleri (AE)</option>
                                    <option value="QA">Katar (QA)</option>
                                    <option value="KW">Kuveyt (KW)</option>
                                    <option value="BH">Bahreyn (BH)</option>
                                    <option value="OM">Umman (OM)</option>
                                    <option value="JO">Ürdün (JO)</option>
                                    <option value="LB">Lübnan (LB)</option>
                                    <option value="SY">Suriye (SY)</option>
                                    <option value="IQ">Irak (IQ)</option>
                                    <option value="IR">İran (IR)</option>
                                    <option value="IL">İsrail (IL)</option>
                                    <option value="PS">Filistin (PS)</option>
                                    <option value="YE">Yemen (YE)</option>
                                    <option value="EG">Mısır (EG)</option>
                                    <option value="LY">Libya (LY)</option>
                                    <option value="TN">Tunus (TN)</option>
                                    <option value="DZ">Cezayir (DZ)</option>
                                    <option value="MA">Fas (MA)</option>
                                    <option value="SD">Sudan (SD)</option>
                                    <option value="ET">Etiyopya (ET)</option>
                                    <option value="KE">Kenya (KE)</option>
                                    <option value="NG">Nijerya (NG)</option>
                                    <option value="GH">Gana (GH)</option>
                                    <option value="ZA">Güney Afrika (ZA)</option>
                                    <option value="CN">Çin (CN)</option>
                                    <option value="JP">Japonya (JP)</option>
                                    <option value="KR">Güney Kore (KR)</option>
                                    <option value="IN">Hindistan (IN)</option>
                                    <option value="PK">Pakistan (PK)</option>
                                    <option value="BD">Bangladeş (BD)</option>
                                    <option value="ID">Endonezya (ID)</option>
                                    <option value="MY">Malezya (MY)</option>
                                    <option value="SG">Singapur (SG)</option>
                                    <option value="TH">Tayland (TH)</option>
                                    <option value="VN">Vietnam (VN)</option>
                                    <option value="PH">Filipinler (PH)</option>
                                    <option value="AU">Avustralya (AU)</option>
                                    <option value="NZ">Yeni Zelanda (NZ)</option>
                                    <option value="CA">Kanada (CA)</option>
                                    <option value="MX">Meksika (MX)</option>
                                    <option value="BR">Brezilya (BR)</option>
                                    <option value="AR">Arjantin (AR)</option>
                                    <option value="CL">Şili (CL)</option>
                                    <option value="CO">Kolombiya (CO)</option>
                                    <option value="PE">Peru (PE)</option>
                                    <option value="VE">Venezuela (VE)</option>
                                    <option value="CU">Küba (CU)</option>
                                    <option value="AF">Afganistan (AF)</option>
                                    <option value="LU">Lüksemburg (LU)</option>
                                    <option value="MT">Malta (MT)</option>
                                    <option value="CY">Kıbrıs (CY)</option>
                                    <option value="IS">İzlanda (IS)</option>
                                    <option value="MC">Monako (MC)</option>
                                    <option value="LI">Lihtenştayn (LI)</option>
                                    <option value="AD">Andorra (AD)</option>
                                    <option value="SM">San Marino (SM)</option>
                                    <option value="VA">Vatikan (VA)</option>
                                </select>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= t('gender') ?></label>
                            <select name="gender" class="form-select">
                                <option value="not_specified"><?= t('please_select') ?></option>
                                <option value="male"><?= t('gender_male') ?></option>
                                <option value="female"><?= t('gender_female') ?></option>
                                <option value="other"><?= t('gender_other') ?></option>
                                <option value="not_specified"><?= t('gender_not_specified') ?></option>
                            </select>
                        </div>
                    </div>

                    <!-- İletişim Bilgileri -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-address-card"></i> <?= t('contact_info') ?>
                        </h3>

                        <div class="mb-3">
                            <label class="form-label"><?= t('address') ?></label>
                            <textarea name="address" class="form-control" rows="2"
                                placeholder="<?= t('placeholder_address') ?>"></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= t('phone') ?> <span class="required-star">*</span></label>
                                <div class="phone-input-container">
                                    <div class="country-code-wrapper">
                                        <select id="countryCode" class="country-code-select" style="width: 100%;">
                                            <option value="+90" data-format="(5XX) XXX XX XX" data-length="10"
                                                data-country="tr">Türkiye (+90)</option>
                                            <option value="+49" data-format="(XXX) XXXXXXX" data-length="11"
                                                data-country="de">Almanya (+49)</option>
                                            <option value="+1" data-format="(XXX) XXX-XXXX" data-length="10"
                                                data-country="us">ABD (+1)</option>
                                            <option value="+44" data-format="(XXXX) XXX XXX" data-length="10"
                                                data-country="gb">İngiltere (+44)</option>
                                            <option value="+33" data-format="(X) XX XX XX XX" data-length="9"
                                                data-country="fr">Fransa (+33)</option>
                                            <option value="+39" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="it">İtalya (+39)</option>
                                            <option value="+34" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="es">İspanya (+34)</option>
                                            <option value="+31" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="nl">Hollanda (+31)</option>
                                            <option value="+32" data-format="(XXX) XX XX XX" data-length="9"
                                                data-country="be">Belçika (+32)</option>
                                            <option value="+43" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="at">Avusturya (+43)</option>
                                            <option value="+41" data-format="(XX) XXX XX XX" data-length="9"
                                                data-country="ch">İsviçre (+41)</option>
                                            <option value="+7" data-format="(XXX) XXX-XX-XX" data-length="10"
                                                data-country="ru">Rusya (+7)</option>
                                            <option value="+380" data-format="(XX) XXX XX XX" data-length="9"
                                                data-country="ua">Ukrayna (+380)</option>
                                            <option value="+48" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="pl">Polonya (+48)</option>
                                            <option value="+40" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="ro">Romanya (+40)</option>
                                            <option value="+359" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="bg">Bulgaristan (+359)</option>
                                            <option value="+30" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="gr">Yunanistan (+30)</option>
                                            <option value="+420" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="cz">Çekya (+420)</option>
                                            <option value="+46" data-format="(XX) XXX XX XX" data-length="9"
                                                data-country="se">İsveç (+46)</option>
                                            <option value="+47" data-format="(XXX) XX XXX" data-length="8"
                                                data-country="no">Norveç (+47)</option>
                                            <option value="+45" data-format="(XX) XX XX XX" data-length="8"
                                                data-country="dk">Danimarka (+45)</option>
                                            <option value="+358" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="fi">Finlandiya (+358)</option>
                                            <option value="+351" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="pt">Portekiz (+351)</option>
                                            <option value="+353" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="ie">İrlanda (+353)</option>
                                            <option value="+36" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="hu">Macaristan (+36)</option>
                                            <option value="+421" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="sk">Slovakya (+421)</option>
                                            <option value="+385" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="hr">Hırvatistan (+385)</option>
                                            <option value="+381" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="rs">Sırbistan (+381)</option>
                                            <option value="+386" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="si">Slovenya (+386)</option>
                                            <option value="+387" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="ba">Bosna Hersek (+387)</option>
                                            <option value="+355" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="al">Arnavutluk (+355)</option>
                                            <option value="+389" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="mk">K. Makedonya (+389)</option>
                                            <option value="+382" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="me">Karadağ (+382)</option>
                                            <option value="+383" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="xk">Kosova (+383)</option>
                                            <option value="+373" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="md">Moldova (+373)</option>
                                            <option value="+375" data-format="(XX) XXX XX XX" data-length="9"
                                                data-country="by">Belarus (+375)</option>
                                            <option value="+370" data-format="(XXX) XXXXX" data-length="8"
                                                data-country="lt">Litvanya (+370)</option>
                                            <option value="+371" data-format="(XXXX) XXXX" data-length="8"
                                                data-country="lv">Letonya (+371)</option>
                                            <option value="+372" data-format="(XXXX) XXXX" data-length="8"
                                                data-country="ee">Estonya (+372)</option>
                                            <option value="+995" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="ge">Gürcistan (+995)</option>
                                            <option value="+374" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="am">Ermenistan (+374)</option>
                                            <option value="+994" data-format="(XX) XXX XX XX" data-length="9"
                                                data-country="az">Azerbaycan (+994)</option>
                                            <option value="+77" data-format="(XXX) XXX XX XX" data-length="10"
                                                data-country="kz">Kazakistan (+7)</option>
                                            <option value="+998" data-format="(XX) XXX XX XX" data-length="9"
                                                data-country="uz">Özbekistan (+998)</option>
                                            <option value="+993" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="tm">Türkmenistan (+993)</option>
                                            <option value="+996" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="kg">Kırgızistan (+996)</option>
                                            <option value="+992" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="tj">Tacikistan (+992)</option>
                                            <option value="+966" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="sa">S. Arabistan (+966)</option>
                                            <option value="+971" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="ae">BAE (+971)</option>
                                            <option value="+974" data-format="(XXXX) XXXX" data-length="8"
                                                data-country="qa">Katar (+974)</option>
                                            <option value="+965" data-format="(XXXX) XXXX" data-length="8"
                                                data-country="kw">Kuveyt (+965)</option>
                                            <option value="+973" data-format="(XXXX) XXXX" data-length="8"
                                                data-country="bh">Bahreyn (+973)</option>
                                            <option value="+968" data-format="(XXXX) XXXX" data-length="8"
                                                data-country="om">Umman (+968)</option>
                                            <option value="+962" data-format="(X) XXXX XXXX" data-length="9"
                                                data-country="jo">Ürdün (+962)</option>
                                            <option value="+961" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="lb">Lübnan (+961)</option>
                                            <option value="+963" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="sy">Suriye (+963)</option>
                                            <option value="+964" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="iq">Irak (+964)</option>
                                            <option value="+98" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="ir">İran (+98)</option>
                                            <option value="+972" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="il">İsrail (+972)</option>
                                            <option value="+970" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="ps">Filistin (+970)</option>
                                            <option value="+967" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="ye">Yemen (+967)</option>
                                            <option value="+20" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="eg">Mısır (+20)</option>
                                            <option value="+218" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="ly">Libya (+218)</option>
                                            <option value="+216" data-format="(XX) XXX XXX" data-length="8"
                                                data-country="tn">Tunus (+216)</option>
                                            <option value="+213" data-format="(XXX) XX XX XX" data-length="9"
                                                data-country="dz">Cezayir (+213)</option>
                                            <option value="+212" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="ma">Fas (+212)</option>
                                            <option value="+86" data-format="(XXX) XXXX XXXX" data-length="11"
                                                data-country="cn">Çin (+86)</option>
                                            <option value="+81" data-format="(XX) XXXX XXXX" data-length="10"
                                                data-country="jp">Japonya (+81)</option>
                                            <option value="+82" data-format="(XX) XXXX XXXX" data-length="10"
                                                data-country="kr">G. Kore (+82)</option>
                                            <option value="+91" data-format="(XXXXX) XXXXX" data-length="10"
                                                data-country="in">Hindistan (+91)</option>
                                            <option value="+92" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="pk">Pakistan (+92)</option>
                                            <option value="+880" data-format="(XXXX) XXXXXX" data-length="10"
                                                data-country="bd">Bangladeş (+880)</option>
                                            <option value="+62" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="id">Endonezya (+62)</option>
                                            <option value="+60" data-format="(XX) XXXX XXXX" data-length="10"
                                                data-country="my">Malezya (+60)</option>
                                            <option value="+65" data-format="(XXXX) XXXX" data-length="8" data-country="sg">
                                                Singapur (+65)</option>
                                            <option value="+66" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="th">Tayland (+66)</option>
                                            <option value="+84" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="vn">Vietnam (+84)</option>
                                            <option value="+63" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="ph">Filipinler (+63)</option>
                                            <option value="+61" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="au">Avustralya (+61)</option>
                                            <option value="+64" data-format="(XX) XXX XXXX" data-length="9"
                                                data-country="nz">Yeni Zelanda (+64)</option>
                                            <option value="+1ca" data-format="(XXX) XXX-XXXX" data-length="10"
                                                data-country="ca">Kanada (+1)</option>
                                            <option value="+52" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="mx">Meksika (+52)</option>
                                            <option value="+55" data-format="(XX) XXXXX-XXXX" data-length="11"
                                                data-country="br">Brezilya (+55)</option>
                                            <option value="+54" data-format="(XX) XXXX-XXXX" data-length="10"
                                                data-country="ar">Arjantin (+54)</option>
                                            <option value="+56" data-format="(X) XXXX XXXX" data-length="9"
                                                data-country="cl">Şili (+56)</option>
                                            <option value="+57" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="co">Kolombiya (+57)</option>
                                            <option value="+51" data-format="(XXX) XXX XXX" data-length="9"
                                                data-country="pe">Peru (+51)</option>
                                            <option value="+58" data-format="(XXX) XXX XXXX" data-length="10"
                                                data-country="ve">Venezuela (+58)</option>
                                        </select>
                                    </div>
                                    <input type="tel" id="phoneNumber" class="form-control phone-number-input"
                                        placeholder="(5XX) XXX XX XX" required>
                                    <input type="hidden" name="phone" id="fullPhone">
                                </div>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label"><?= t('email') ?></label>
                                <input type="email" name="email" class="form-control"
                                    placeholder="<?= t('placeholder_email') ?>">
                            </div>
                        </div>
                    </div>

                    <!-- Sağlık Bilgileri -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-heartbeat"></i> <?= t('health_info') ?>
                        </h3>

                        <div class="mb-3">
                            <label class="form-label"><?= t('chronic_diseases') ?></label>
                            <textarea name="chronic_diseases" class="form-control" rows="2"
                                placeholder="<?= t('placeholder_chronic') ?>"></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= t('smoking') ?></label>
                            <div class="row">
                                <div class="col-md-6">
                                    <select name="smoking" id="smokingSelect" class="form-select">
                                        <option value="no"><?= t('smoking_no') ?></option>
                                        <option value="yes"><?= t('smoking_yes') ?></option>
                                        <option value="quit"><?= t('smoking_quit') ?></option>
                                    </select>
                                </div>
                                <div class="col-md-6" id="smokingQuantityContainer" style="display: none;">
                                    <div class="input-group">
                                        <span class="input-group-text"><i class="fas fa-smoking"></i></span>
                                        <input type="number" name="smoking_quantity" id="smokingQuantity"
                                            class="form-control" min="1" max="100"
                                            placeholder="<?= t('smoking_quantity_placeholder') ?>">
                                        <span class="input-group-text"><?= t('smoking_quantity') ?></span>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= t('allergic_reactions') ?></label>
                            <textarea name="allergic_reactions" class="form-control" rows="2"
                                placeholder="<?= t('placeholder_allergies') ?>"></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= t('medications') ?></label>
                            <textarea name="medications" class="form-control" rows="2"
                                placeholder="<?= t('placeholder_medications') ?>"></textarea>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= t('past_surgeries') ?></label>
                            <textarea name="past_surgeries" class="form-control" rows="2"
                                placeholder="<?= t('placeholder_surgeries') ?>"></textarea>
                        </div>
                    </div>

                    <!-- Ek Bilgiler -->
                    <div class="form-section">
                        <h3 class="section-title">
                            <i class="fas fa-info-circle"></i> <?= t('additional_notes') ?>
                        </h3>

                        <div class="mb-3">
                            <label class="form-label"><?= t('how_found') ?></label>
                            <select name="how_found" class="form-select">
                                <option value="other"><?= t('please_select') ?></option>
                                <option value="social_media"><?= t('how_social_media') ?></option>
                                <option value="website"><?= t('how_website') ?></option>
                                <option value="reference"><?= t('how_reference') ?></option>
                                <option value="recommendation"><?= t('how_recommendation') ?></option>
                                <option value="other"><?= t('how_other') ?></option>
                            </select>
                        </div>

                        <div class="mb-3">
                            <label class="form-label"><?= t('additional_notes') ?></label>
                            <textarea name="additional_notes" class="form-control" rows="3"
                                placeholder="<?= t('placeholder_notes') ?>"></textarea>
                        </div>
                    </div>

                    <button type="submit" class="btn-submit">
                        <i class="fas fa-paper-plane"></i> <?= t('submit') ?>
                    </button>
                </form>
            </div>
        <?php endif; ?>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
    <script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/select2@4.1.0-rc.0/dist/js/select2.min.js"></script>
    <script>
        // Phone formatting functionality
        $(document).ready(function () {
            const countryCodeSelect = document.getElementById('countryCode');
            const phoneNumberInput = document.getElementById('phoneNumber');
            const fullPhoneInput = document.getElementById('fullPhone');
            const form = document.getElementById('patientForm');

            // Initialize Select2 with flag icons
            function formatCountryOption(option) {
                if (!option.id) return option.text;
                const country = $(option.element).data('country');
                if (!country) return option.text;
                return $('<span class="country-option"><span class="fi fi-' + country + '"></span><span>' + option.text + '</span></span>');
            }

            $('#countryCode').select2({
                templateResult: formatCountryOption,
                templateSelection: formatCountryOption,
                minimumResultsForSearch: 5,
                width: '100%'
            });

            // Update placeholder when country changes
            $('#countryCode').on('change', function () {
                const selectedOption = this.options[this.selectedIndex];
                const format = selectedOption.dataset.format || '(XXX) XXX XXXX';
                phoneNumberInput.placeholder = format;
                phoneNumberInput.value = '';
                updateFullPhone();
            });

            // Format phone number as user types
            phoneNumberInput.addEventListener('input', function (e) {
                let value = e.target.value.replace(/\D/g, ''); // Remove non-digits
                const selectedOption = countryCodeSelect.options[countryCodeSelect.selectedIndex];
                const countryCode = selectedOption.value;

                // Format based on country
                let formatted = formatPhoneNumber(value, countryCode);
                e.target.value = formatted;
                updateFullPhone();
            });

            // Format phone number based on country
            function formatPhoneNumber(value, countryCode) {
                if (!value) return '';

                // Remove non-digit characters from country code for comparison
                const cleanCode = countryCode.replace(/[^0-9+]/g, '');

                switch (cleanCode) {
                    case '+90': // Turkey: (5XX) XXX XX XX
                        if (value.length <= 3) {
                            return '(' + value;
                        } else if (value.length <= 6) {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3);
                        } else if (value.length <= 8) {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3, 6) + ' ' + value.substring(6);
                        } else {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3, 6) + ' ' + value.substring(6, 8) + ' ' + value.substring(8, 10);
                        }
                    case '+1': // USA/Canada: (XXX) XXX-XXXX
                        if (value.length <= 3) {
                            return '(' + value;
                        } else if (value.length <= 6) {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3);
                        } else {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3, 6) + '-' + value.substring(6, 10);
                        }
                    case '+44': // UK: (XXXX) XXX XXX
                        if (value.length <= 4) {
                            return '(' + value;
                        } else if (value.length <= 7) {
                            return '(' + value.substring(0, 4) + ') ' + value.substring(4);
                        } else {
                            return '(' + value.substring(0, 4) + ') ' + value.substring(4, 7) + ' ' + value.substring(7, 10);
                        }
                    case '+49': // Germany: (XXX) XXXXXXX
                        if (value.length <= 3) {
                            return '(' + value;
                        } else {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3, 11);
                        }
                    case '+33': // France: (X) XX XX XX XX
                        if (value.length <= 1) {
                            return '(' + value;
                        } else if (value.length <= 3) {
                            return '(' + value.substring(0, 1) + ') ' + value.substring(1);
                        } else if (value.length <= 5) {
                            return '(' + value.substring(0, 1) + ') ' + value.substring(1, 3) + ' ' + value.substring(3);
                        } else if (value.length <= 7) {
                            return '(' + value.substring(0, 1) + ') ' + value.substring(1, 3) + ' ' + value.substring(3, 5) + ' ' + value.substring(5);
                        } else {
                            return '(' + value.substring(0, 1) + ') ' + value.substring(1, 3) + ' ' + value.substring(3, 5) + ' ' + value.substring(5, 7) + ' ' + value.substring(7, 9);
                        }
                    case '+7': // Russia: (XXX) XXX-XX-XX
                        if (value.length <= 3) {
                            return '(' + value;
                        } else if (value.length <= 6) {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3);
                        } else if (value.length <= 8) {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3, 6) + '-' + value.substring(6);
                        } else {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3, 6) + '-' + value.substring(6, 8) + '-' + value.substring(8, 10);
                        }
                    default: // Generic format: (XXX) XXX XXXX
                        if (value.length <= 3) {
                            return '(' + value;
                        } else if (value.length <= 6) {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3);
                        } else {
                            return '(' + value.substring(0, 3) + ') ' + value.substring(3, 6) + ' ' + value.substring(6, 10);
                        }
                }
            }

            // Update hidden full phone field
            function updateFullPhone() {
                let countryCode = countryCodeSelect.value;
                // Clean country code (remove any non-numeric suffixes like 'ca' from '+1ca')
                countryCode = countryCode.replace(/[^0-9+]/g, '');
                const phoneNumber = phoneNumberInput.value;
                fullPhoneInput.value = countryCode + ' ' + phoneNumber;
            }

            // Before form submit, ensure full phone is set
            if (form) {
                form.addEventListener('submit', function (e) {
                    updateFullPhone();

                    // Validate phone number has content
                    const rawNumber = phoneNumberInput.value.replace(/\D/g, '');
                    if (rawNumber.length < 7) {
                        e.preventDefault();
                        phoneNumberInput.focus();
                        alert('<?= t('phone') ?>: Lütfen geçerli bir telefon numarası giriniz.');
                        return false;
                    }
                });
            }

            // Smoking quantity toggle
            const smokingSelect = document.getElementById('smokingSelect');
            const smokingQuantityContainer = document.getElementById('smokingQuantityContainer');
            const smokingQuantityInput = document.getElementById('smokingQuantity');

            if (smokingSelect && smokingQuantityContainer) {
                smokingSelect.addEventListener('change', function () {
                    if (this.value === 'yes') {
                        smokingQuantityContainer.style.display = 'block';
                        smokingQuantityInput.focus();
                    } else {
                        smokingQuantityContainer.style.display = 'none';
                        smokingQuantityInput.value = '';
                    }
                });
            }
        });
    </script>
</body>

</html>