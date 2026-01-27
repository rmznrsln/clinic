-- Tedavi türlerine EUR ve USD fiyat sütunları ekleme
-- Tarih: 2026-01-27

ALTER TABLE treatment_types ADD COLUMN base_price_eur DECIMAL(10, 2) DEFAULT 0.00 AFTER base_price;
ALTER TABLE treatment_types ADD COLUMN base_price_usd DECIMAL(10, 2) DEFAULT 0.00 AFTER base_price_eur;

-- Mevcut base_price sütununu base_price_try olarak yeniden adlandır (opsiyonel)
-- ALTER TABLE treatment_types CHANGE base_price base_price_try DECIMAL(10, 2) DEFAULT 0.00;
