-- Migration: Update payment_method column to include combined options
-- Date: 2026-01-27
-- Description: Adds combined payment method options (nakit/kredi, nakit/transfer, kredi/transfer)

ALTER TABLE treatments 
MODIFY COLUMN payment_method ENUM('nakit', 'kredi_karti', 'transfer', 'nakit_kredi', 'nakit_transfer', 'kredi_transfer') DEFAULT NULL 
COMMENT 'Ödeme yöntemi: nakit, kredi_karti, transfer, nakit_kredi, nakit_transfer, kredi_transfer';
