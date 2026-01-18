<?php
/**
 * Excel Export
 */

require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../config/database.php';

requireLogin();

$db = Database::getInstance();
$type = $_GET['type'] ?? 'patients';
$startDate = $_GET['start_date'] ?? date('Y-m-01');
$endDate = $_GET['end_date'] ?? date('Y-m-d');

// Excel header
header('Content-Type: application/vnd.ms-excel; charset=utf-8');
header('Content-Disposition: attachment; filename="rapor_' . $type . '_' . date('Y-m-d_H-i') . '.xls"');
header('Pragma: no-cache');
header('Expires: 0');

// UTF-8 BOM for Excel
echo "\xEF\xBB\xBF";

switch ($type) {
    case 'patients':
        // Tüm hastalar
        $patients = $db->fetchAll("
            SELECT p.*, t.treatment_type, t.diagnosis, t.price, t.currency
            FROM patients p
            LEFT JOIN treatments t ON p.id = t.patient_id
            WHERE DATE(p.created_at) BETWEEN ? AND ?
            ORDER BY p.created_at DESC
        ", [$startDate, $endDate]);

        echo "<table border='1'>";
        echo "<tr>
            <th>ID</th>
            <th>Ad</th>
            <th>Soyad</th>
            <th>Telefon</th>
            <th>E-posta</th>
            <th>Uyruk</th>
            <th>Doğum Tarihi</th>
            <th>Cinsiyet</th>
            <th>Kronik Hastalıklar</th>
            <th>Sigara</th>
            <th>İlaçlar</th>
            <th>Geçmiş Ameliyatlar</th>
            <th>Nasıl Ulaştı</th>
            <th>Tedavi</th>
            <th>Teşhis</th>
            <th>Fiyat</th>
            <th>Durum</th>
            <th>Kayıt Tarihi</th>
        </tr>";

        foreach ($patients as $p) {
            $gender = ['male' => 'Erkek', 'female' => 'Kadın', 'other' => 'Diğer', 'not_specified' => 'Belirtilmedi'][$p['gender']] ?? '';
            $smoking = ['yes' => 'Evet', 'no' => 'Hayır', 'quit' => 'Bıraktım'][$p['smoking']] ?? '';
            $howFound = ['social_media' => 'Sosyal Medya', 'website' => 'Web Sitesi', 'reference' => 'Referans', 'recommendation' => 'Tavsiye', 'other' => 'Diğer'][$p['how_found']] ?? '';
            $status = ['waiting' => 'Bekliyor', 'in_treatment' => 'Tedavide', 'completed' => 'Tamamlandı', 'cancelled' => 'İptal'][$p['status']] ?? '';

            echo "<tr>
                <td>{$p['id']}</td>
                <td>{$p['first_name']}</td>
                <td>{$p['last_name']}</td>
                <td>{$p['phone']}</td>
                <td>{$p['email']}</td>
                <td>{$p['nationality']}</td>
                <td>{$p['birth_date']}</td>
                <td>{$gender}</td>
                <td>{$p['chronic_diseases']}</td>
                <td>{$smoking}</td>
                <td>{$p['medications']}</td>
                <td>{$p['past_surgeries']}</td>
                <td>{$howFound}</td>
                <td>{$p['treatment_type']}</td>
                <td>{$p['diagnosis']}</td>
                <td>{$p['price']} {$p['currency']}</td>
                <td>{$status}</td>
                <td>{$p['created_at']}</td>
            </tr>";
        }
        echo "</table>";
        break;

    case 'treatments':
        // Tedavi raporu
        $treatments = $db->fetchAll("
            SELECT t.*, p.first_name, p.last_name, p.phone, p.nationality
            FROM treatments t
            JOIN patients p ON t.patient_id = p.id
            WHERE DATE(t.created_at) BETWEEN ? AND ?
            ORDER BY t.created_at DESC
        ", [$startDate, $endDate]);

        echo "<table border='1'>";
        echo "<tr>
            <th>Hasta</th>
            <th>Telefon</th>
            <th>Uyruk</th>
            <th>Tedavi Türü</th>
            <th>Teşhis</th>
            <th>Doktor Notları</th>
            <th>Hemşire Notları</th>
            <th>Fiyat</th>
            <th>Durum</th>
            <th>Başlangıç</th>
            <th>Tamamlanma</th>
        </tr>";

        foreach ($treatments as $t) {
            $status = ['pending' => 'Beklemede', 'in_progress' => 'Devam Ediyor', 'completed' => 'Tamamlandı', 'cancelled' => 'İptal'][$t['status']] ?? '';
            echo "<tr>
                <td>{$t['first_name']} {$t['last_name']}</td>
                <td>{$t['phone']}</td>
                <td>{$t['nationality']}</td>
                <td>{$t['treatment_type']}</td>
                <td>{$t['diagnosis']}</td>
                <td>{$t['doctor_notes']}</td>
                <td>{$t['nurse_notes']}</td>
                <td>{$t['price']} {$t['currency']}</td>
                <td>{$status}</td>
                <td>{$t['started_at']}</td>
                <td>{$t['completed_at']}</td>
            </tr>";
        }
        echo "</table>";
        break;

    case 'nationality':
        // Uyruk raporu
        $stats = $db->fetchAll("
            SELECT
                COALESCE(NULLIF(nationality, ''), 'Belirtilmemiş') as nationality,
                COUNT(*) as count,
                SUM(CASE WHEN gender = 'male' THEN 1 ELSE 0 END) as male_count,
                SUM(CASE WHEN gender = 'female' THEN 1 ELSE 0 END) as female_count
            FROM patients
            WHERE DATE(created_at) BETWEEN ? AND ?
            GROUP BY nationality
            ORDER BY count DESC
        ", [$startDate, $endDate]);

        echo "<table border='1'>";
        echo "<tr><th>Uyruk</th><th>Toplam</th><th>Erkek</th><th>Kadın</th></tr>";
        foreach ($stats as $s) {
            echo "<tr>
                <td>{$s['nationality']}</td>
                <td>{$s['count']}</td>
                <td>{$s['male_count']}</td>
                <td>{$s['female_count']}</td>
            </tr>";
        }
        echo "</table>";
        break;

    case 'revenue':
        // Gelir raporu
        $stats = $db->fetchAll("
            SELECT
                COALESCE(NULLIF(treatment_type, ''), 'Belirtilmemiş') as treatment_type,
                COUNT(*) as count,
                SUM(price) as total,
                AVG(price) as average,
                currency
            FROM treatments
            WHERE status = 'completed'
            AND DATE(completed_at) BETWEEN ? AND ?
            GROUP BY treatment_type, currency
            ORDER BY total DESC
        ", [$startDate, $endDate]);

        echo "<table border='1'>";
        echo "<tr><th>Tedavi</th><th>Adet</th><th>Toplam</th><th>Ortalama</th><th>Para Birimi</th></tr>";
        foreach ($stats as $s) {
            echo "<tr>
                <td>{$s['treatment_type']}</td>
                <td>{$s['count']}</td>
                <td>" . number_format($s['total'], 2) . "</td>
                <td>" . number_format($s['average'], 2) . "</td>
                <td>{$s['currency']}</td>
            </tr>";
        }
        echo "</table>";
        break;
}
