-- Migration: Add payment_method column to treatments table
-- Date: 2026-01-20
-- Description: Adds payment method field (nakit/kredi kartı/transfer) for nurse use

ALTER TABLE treatments 
ADD COLUMN payment_method ENUM('nakit', 'kredi_karti', 'transfer') DEFAULT NULL 
COMMENT 'Ödeme yöntemi: nakit (Nakit), kredi_karti (Kredi Kartı), transfer (Transfer)';
