-- Data awal (database/schema.sql). Admin pertama dibuat lewat seed (ACC-01).
-- Kredensial HANYA untuk pengembangan lokal:
--   username: admin   password: Admin#12345   -> WAJIB diganti setelah login pertama.
--   Admin wajib verifikasi dua langkah: kode login dikirim ke admin@example.test (lihat kotak masuk Mailpit).
USE adminlte_v2;

INSERT INTO users
  (username, email, password_hash, nama_lengkap, role, status, tier,
   member_number, joined_at, email_verified_at, two_step_enabled)
VALUES
  ('admin', 'admin@example.test',
   '$2y$10$1D13e4WiTQQCRL7kR5RlauAPZSer48diBBPEmvofGOqjfoCnfW9w6',
   'Administrator', 'admin', 'active', 'aktif',
   CONCAT('MBR-', YEAR(NOW()), '-0001'), NOW(), NOW(), 1);
