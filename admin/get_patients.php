<?php
/**
 * Hasta Listesi API - Raporlar için
 * Filtreleme kriterlerine göre hasta listesi döndürür
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

// Giriş kontrolü
if (!isLoggedIn()) {
    jsonResponse(['success' => false, 'error' => 'Yetkisiz erişim'], 401);
}

$db = Database::getInstance();

// Parametreleri al
$filterType = $_GET['filter_type'] ?? '';
$filterValue = $_GET['filter_value'] ?? '';
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Güvenlik kontrolleri
$filterType = sanitize($filterType);
$filterValue = sanitize($filterValue);

// Temel sorgu
$sql = "SELECT p.* FROM patients p";
$params = [];
$where = ["DATE(p.created_at) BETWEEN ? AND ?"];
$params[] = $startDate;
$params[] = $endDate;

// Filtreleme tipine göre sorguyu oluştur
switch ($filterType) {
    case 'nationality':
        if ($filterValue === 'Belirtilmemiş' || empty($filterValue)) {
            $where[] = "(p.nationality IS NULL OR p.nationality = '')";
        } else {
            $where[] = "p.nationality = ?";
            $params[] = $filterValue;
        }
        break;

    case 'gender':
        $where[] = "p.gender = ?";
        $params[] = $filterValue;
        break;

    case 'status':
        $where[] = "p.status = ?";
        $params[] = $filterValue;
        break;

    case 'how_found':
        $where[] = "p.how_found = ?";
        $params[] = $filterValue;
        break;

    case 'treatment':
        // Tedavi tablosu ile birleştir
        $sql = "SELECT DISTINCT p.* FROM patients p 
                JOIN treatments t ON p.id = t.patient_id";
        if ($filterValue === 'Belirtilmemiş' || empty($filterValue)) {
            $where[] = "(t.treatment_type IS NULL OR t.treatment_type = '')";
        } else {
            $where[] = "t.treatment_type = ?";
            $params[] = $filterValue;
        }
        // Tedavi tarihi filtresi
        $where[0] = "DATE(t.completed_at) BETWEEN ? AND ?";
        break;

    case 'date':
        // Belirli bir gün
        $where = ["DATE(p.created_at) = ?"];
        $params = [$filterValue];
        break;

    default:
        jsonResponse(['success' => false, 'error' => 'Geçersiz filtre tipi'], 400);
}

// Sorguyu oluştur ve çalıştır
$sql .= " WHERE " . implode(" AND ", $where);
$sql .= " ORDER BY p.created_at DESC LIMIT 100";

try {
    $patients = $db->fetchAll($sql, $params);
    
    jsonResponse([
        'success' => true,
        'patients' => $patients,
        'count' => count($patients),
        'filter' => [
            'type' => $filterType,
            'value' => $filterValue,
            'start_date' => $startDate,
            'end_date' => $endDate
        ]
    ]);
} catch (Exception $e) {
    jsonResponse(['success' => false, 'error' => 'Veritabanı hatası'], 500);
}
