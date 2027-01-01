-- Migrasi untuk database yang SUDAH dibuat dengan schema.sql versi Tahap 5 awal (tanpa kolom verify_token).
-- Database baru dari schema.sql terbaru tidak perlu menjalankan berkas ini.
-- Jalankan sekali (HeidiSQL/phpMyAdmin: pilih database adminlte_v2, lalu jalankan), atau:
--   mysql -u root adminlte_v2 < database/migrations/2026-12-23_verify_token.sql
-- Token untuk akun yang sudah ada dibuat otomatis oleh aplikasi (saat admin membuka menu Members atau pemilik membuka kartunya).

ALTER TABLE users
  ADD COLUMN verify_token CHAR(32) NULL UNIQUE AFTER member_number;
