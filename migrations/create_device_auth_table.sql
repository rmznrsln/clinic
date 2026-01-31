-- Cihaz Yetkilendirme Sistemi Migration
-- Güvenlik için sadece yetkili cihazlardan giriş kontrolü
-- CİHAZ BAZLI (Kullanıcı bazlı DEĞİL)

USE clinic_db;

-- Yetkili cihazlar tablosu
CREATE TABLE IF NOT EXISTS authorized_devices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    device_fingerprint VARCHAR(64) NOT NULL UNIQUE COMMENT 'Browser fingerprint hash (BENZERSIZ)',
    device_name VARCHAR(200) DEFAULT NULL COMMENT 'Cihaz açıklaması',
    device_info JSON DEFAULT NULL COMMENT 'User agent, IP, browser details',
    status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    approved_by INT NULL COMMENT 'Onaylayan admin user_id',
    approved_at TIMESTAMP NULL,
    last_used_at TIMESTAMP NULL COMMENT 'Son kullanım zamanı',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    
    FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    
    INDEX idx_status (status),
    INDEX idx_fingerprint (device_fingerprint)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- İlk admin cihazını otomatik onayla
-- Bu sayede admin kilitlenmez
INSERT INTO authorized_devices (
    device_fingerprint, 
    device_name, 
    device_info,
    status, 
    approved_by, 
    approved_at
) VALUES (
    'initial_admin_device', 
    'İlk Cihaz (Otomatik)', 
    JSON_OBJECT(
        'note', 'Migration sırasında otomatik oluşturulmuştur',
        'auto_generated', true
    ),
    'approved', 
    1, 
    NOW()
) ON DUPLICATE KEY UPDATE status = status;

