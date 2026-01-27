-- Hasta Sorumlusu Tablosu - Manuel Giriş İçin
-- Mevcut tabloyu sil ve yeniden oluştur

DROP TABLE IF EXISTS patient_responsibles;

CREATE TABLE IF NOT EXISTS patient_responsibles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
