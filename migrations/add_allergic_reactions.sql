-- Alerjik reaksiyonlar ve sigara adeti sütunları ekleme
-- Tarih: 2026-01-27

ALTER TABLE patients ADD COLUMN allergic_reactions TEXT AFTER chronic_diseases;
ALTER TABLE patients ADD COLUMN smoking_quantity INT NULL AFTER smoking;
