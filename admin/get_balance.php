<?php
/**
 * Günlük Bilanço API - Sadece Doktor Erişebilir
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

header('Content-Type: application/json');

requireLogin();

$db = Database::getInstance();
$user = getCurrentUser();

// Sadece doktor erişebilir
if ($user['role'] !== 'doctor') {
    echo json_encode(['success' => false, 'error' => 'Yetkiniz yok']);
    exit;
}

$date = $_GET['date'] ?? date('Y-m-d');

// Belirtilen tarihteki TAMAMLANMIŞ tedavileri getir
$balanceData = $db->fetchAll("
    SELECT 
        p.first_name,
        p.last_name,
        p.nationality,
        p.responsible_name,
        t.treatment_type,
        t.price,
        t.currency,
        t.payment_method,
        t.completed_at
    FROM treatments t
    JOIN patients p ON t.patient_id = p.id
    WHERE DATE(t.completed_at) = ? AND t.status = 'completed'
    ORDER BY t.completed_at DESC
", [$date]);

// Ödeme yöntemi çevirisi
$paymentMethodLabels = [
    'nakit' => '💵 Nakit',
    'kredi_karti' => '💳 Kredi Kartı',
    'transfer' => '🏦 Transfer',
    'nakit_kredi' => '💵💳 Nakit / Kredi Kartı',
    'nakit_transfer' => '💵🏦 Nakit / Transfer',
    'kredi_transfer' => '💳🏦 Kredi Kartı / Transfer'
];

// Toplam hesaplama
$totals = [
    'TRY' => 0,
    'USD' => 0,
    'EUR' => 0
];

$result = [];
foreach ($balanceData as $row) {
    $currency = $row['currency'] ?? 'TRY';
    $price = (float) ($row['price'] ?? 0);

    $totals[$currency] += $price;

    // Para birimi sembolü
    $currencySymbol = '₺';
    if ($currency === 'USD')
        $currencySymbol = '$';
    if ($currency === 'EUR')
        $currencySymbol = '€';

    $result[] = [
        'name' => $row['first_name'] . ' ' . $row['last_name'],
        'nationality' => getNationalityText($row['nationality'] ?? ''),
        'responsible_name' => $row['responsible_name'] ?? '-',
        'treatment_type' => $row['treatment_type'] ?? '-',
        'price' => number_format($price, 2, ',', '.') . ' ' . $currencySymbol,
        'price_raw' => $price,
        'currency' => $currency,
        'payment_method' => $paymentMethodLabels[$row['payment_method']] ?? '-'
    ];
}

// Toplam formatla
$formattedTotals = [];
if ($totals['TRY'] > 0) {
    $formattedTotals[] = number_format($totals['TRY'], 2, ',', '.') . ' ₺';
}
if ($totals['USD'] > 0) {
    $formattedTotals[] = number_format($totals['USD'], 2, ',', '.') . ' $';
}
if ($totals['EUR'] > 0) {
    $formattedTotals[] = number_format($totals['EUR'], 2, ',', '.') . ' €';
}

echo json_encode([
    'success' => true,
    'data' => $result,
    'totals' => $formattedTotals,
    'count' => count($result),
    'date' => $date
]);
