-- ARENA RAKET: DATABASE BARU (lengkap)
-- PERHATIAN: berkas ini MENGHAPUS database arena_raket yang sudah ada lalu membuatnya ulang.
-- Berisi: tabel, data olahraga dan lapangan, data contoh peralatan, dan 3 akun demo.
SET NAMES utf8mb4;
DROP DATABASE IF EXISTS arena_raket;
-- Impor skema ini lebih dahulu. Untuk menyalin data dari database arenaraket lama,
-- lanjutkan dengan mengimpor arenaraket_migration.sql.
CREATE DATABASE IF NOT EXISTS arena_raket
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE arena_raket;

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  nama_lengkap VARCHAR(100) NOT NULL,
  username VARCHAR(40) NOT NULL,
  email VARCHAR(190) NOT NULL,
  no_hp VARCHAR(30) NOT NULL,
  password VARCHAR(255) NOT NULL,
  role ENUM('ADMIN', 'MANAGER', 'CUSTOMER') NOT NULL DEFAULT 'CUSTOMER',
  status ENUM('AKTIF', 'NONAKTIF') NOT NULL DEFAULT 'AKTIF',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS log_login (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  waktu_login DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  status_login ENUM('BERHASIL', 'GAGAL') NOT NULL,
  PRIMARY KEY (id),
  KEY idx_log_login_user_time (user_id, waktu_login),
  CONSTRAINT fk_log_login_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sports (
  id SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(40) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_sports_name (name)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS courts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sport_id SMALLINT UNSIGNED NOT NULL,
  code VARCHAR(30) NOT NULL,
  name VARCHAR(80) NOT NULL,
  court_type ENUM('INDOOR', 'OUTDOOR') NOT NULL,
  location VARCHAR(80) NOT NULL DEFAULT '',
  facilities VARCHAR(255) NULL,
  session_rate DECIMAL(12,2) UNSIGNED NOT NULL,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_courts_code (code),
  KEY idx_courts_sport_active (sport_id, is_active),
  CONSTRAINT fk_courts_sport FOREIGN KEY (sport_id) REFERENCES sports (id),
  CONSTRAINT chk_courts_rate CHECK (session_rate >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS equipment (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sport_id SMALLINT UNSIGNED NOT NULL,
  sku VARCHAR(30) NOT NULL,
  name VARCHAR(100) NOT NULL,
  category ENUM('RACKET', 'BALL', 'SHUTTLECOCK', 'OTHER') NOT NULL,
  rental_rate DECIMAL(12,2) UNSIGNED NOT NULL,
  stock_quantity INT UNSIGNED NOT NULL DEFAULT 0,
  is_active BOOLEAN NOT NULL DEFAULT TRUE,
  PRIMARY KEY (id),
  UNIQUE KEY uq_equipment_sku (sku),
  KEY idx_equipment_sport_active (sport_id, is_active),
  CONSTRAINT fk_equipment_sport FOREIGN KEY (sport_id) REFERENCES sports (id),
  CONSTRAINT chk_equipment_rate CHECK (rental_rate >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservations (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  booking_code VARCHAR(24) NOT NULL,
  customer_id BIGINT UNSIGNED NOT NULL,
  court_id BIGINT UNSIGNED NOT NULL,
  sport_id SMALLINT UNSIGNED NOT NULL,
  customer_name VARCHAR(100) NULL,
  customer_phone VARCHAR(30) NULL,
  players SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  notes VARCHAR(500) NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  court_amount DECIMAL(12,2) UNSIGNED NOT NULL,
  equipment_amount DECIMAL(12,2) UNSIGNED NOT NULL DEFAULT 0,
  total_amount DECIMAL(12,2) UNSIGNED NOT NULL,
  dp_required DECIMAL(12,2) UNSIGNED NOT NULL,
  status ENUM(
    'WAITING_DP',
    'WAITING_APPROVAL',
    'APPROVED',
    'CHECKED_IN',
    'COMPLETED',
    'REJECTED',
    'CANCELLED'
  ) NOT NULL DEFAULT 'WAITING_DP',
  approved_by BIGINT UNSIGNED NULL,
  approved_at DATETIME NULL,
  checked_in_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reservations_code (booking_code),
  KEY idx_reservations_court_schedule (court_id, starts_at, ends_at, status),
  KEY idx_reservations_customer_date (customer_id, starts_at),
  KEY idx_reservations_status_date (status, starts_at),
  CONSTRAINT fk_reservations_customer FOREIGN KEY (customer_id) REFERENCES users (id),
  CONSTRAINT fk_reservations_court FOREIGN KEY (court_id) REFERENCES courts (id),
  CONSTRAINT fk_reservations_sport FOREIGN KEY (sport_id) REFERENCES sports (id),
  CONSTRAINT fk_reservations_approver FOREIGN KEY (approved_by) REFERENCES users (id),
  CONSTRAINT chk_reservations_interval CHECK (ends_at > starts_at),
  CONSTRAINT chk_reservations_amounts CHECK (
    total_amount = court_amount + equipment_amount
    AND dp_required <= total_amount
  )
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservation_equipment (
  reservation_id BIGINT UNSIGNED NOT NULL,
  equipment_id BIGINT UNSIGNED NOT NULL,
  quantity SMALLINT UNSIGNED NOT NULL,
  unit_rate DECIMAL(12,2) UNSIGNED NOT NULL,
  PRIMARY KEY (reservation_id, equipment_id),
  KEY idx_reservation_equipment_item (equipment_id),
  CONSTRAINT fk_reservation_equipment_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
  CONSTRAINT fk_reservation_equipment_item
    FOREIGN KEY (equipment_id) REFERENCES equipment (id),
  CONSTRAINT chk_reservation_equipment_quantity CHECK (quantity > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id BIGINT UNSIGNED NOT NULL,
  payment_type ENUM('DP', 'BALANCE') NOT NULL,
  amount DECIMAL(12,2) UNSIGNED NOT NULL,
  status ENUM('PENDING', 'PAID', 'FAILED', 'REFUNDED') NOT NULL DEFAULT 'PENDING',
  payment_method ENUM('QRIS', 'BANK_TRANSFER', 'E_WALLET', 'CASH') NULL,
  transaction_reference VARCHAR(120) NULL,
  proof_file_path VARCHAR(500) NULL,
  proof_mime_type VARCHAR(80) NULL,
  proof_uploaded_at DATETIME NULL,
  verified_by BIGINT UNSIGNED NULL,
  verified_at DATETIME NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_payments_reservation_status (reservation_id, status),
  UNIQUE KEY uq_payments_transaction_reference (transaction_reference),
  CONSTRAINT fk_payments_reservation
    FOREIGN KEY (reservation_id) REFERENCES reservations (id),
  CONSTRAINT fk_payments_verifier
    FOREIGN KEY (verified_by) REFERENCES users (id),
  CONSTRAINT chk_payments_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS rental_handoffs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reservation_id BIGINT UNSIGNED NOT NULL,
  equipment_id BIGINT UNSIGNED NOT NULL,
  quantity_issued SMALLINT UNSIGNED NOT NULL,
  quantity_returned SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  issued_by BIGINT UNSIGNED NULL,
  returned_by BIGINT UNSIGNED NULL,
  issued_at DATETIME NULL,
  returned_at DATETIME NULL,
  return_condition ENUM('GOOD', 'DAMAGED', 'MISSING') NULL,
  notes VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_handoff_reservation_item (reservation_id, equipment_id),
  CONSTRAINT fk_handoffs_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id),
  CONSTRAINT fk_handoffs_equipment FOREIGN KEY (equipment_id) REFERENCES equipment (id),
  CONSTRAINT fk_handoffs_issuer FOREIGN KEY (issued_by) REFERENCES users (id),
  CONSTRAINT fk_handoffs_receiver FOREIGN KEY (returned_by) REFERENCES users (id),
  CONSTRAINT chk_handoff_quantities CHECK (
    quantity_issued > 0 AND quantity_returned <= quantity_issued
  )
) ENGINE=InnoDB;

INSERT IGNORE INTO sports (name) VALUES
  ('Badminton'),
  ('Padel'),
  ('Pickleball'),
  ('Tennis'),
  ('Tenis Meja');

ALTER TABLE courts
  ADD COLUMN IF NOT EXISTS location VARCHAR(80) NOT NULL DEFAULT '';

ALTER TABLE reservations
  ADD COLUMN IF NOT EXISTS customer_name VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS customer_phone VARCHAR(30) NULL,
  ADD COLUMN IF NOT EXISTS players SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  ADD COLUMN IF NOT EXISTS notes VARCHAR(500) NULL;

INSERT IGNORE INTO courts
  (sport_id, code, name, court_type, location, facilities, session_rate, is_active)
SELECT sports.id, seed.code, seed.name, seed.court_type, seed.location, seed.facilities, seed.session_rate, TRUE
FROM (
  SELECT 'SEED-001' AS code, 'Lapangan Badminton 01' AS name, 'INDOOR' AS court_type,
         'Gedung B' AS location, 'Lantai vinyl, tribun, ruang ganti' AS facilities, 50000 AS session_rate, 'Badminton' AS sport
  UNION ALL
  SELECT 'SEED-002', 'Lapangan Tenis 01', 'OUTDOOR', 'Area Utara',
         'Hard court, net standar, lampu', 100000, 'Tennis'
  UNION ALL
  SELECT 'SEED-003', 'Lapangan Tenis Meja 01', 'INDOOR', 'Gedung B',
         'Meja profesional, net, paddle', 35000, 'Tenis Meja'
  UNION ALL
  SELECT 'SEED-004', 'Lapangan Padel 01', 'OUTDOOR', 'Area Selatan',
         'Kaca panoramik, rumput sintetis', 200000, 'Padel'
  UNION ALL
  SELECT 'SEED-005', 'Lapangan Pickleball 01', 'INDOOR', 'Gedung C',
         'Lantai vinyl, net portabel, paddle', 75000, 'Pickleball'
) AS seed
JOIN sports ON sports.name = seed.sport
WHERE NOT EXISTS (SELECT 1 FROM courts);

-- Data contoh peralatan sewa
INSERT IGNORE INTO equipment (sport_id, sku, name, category, rental_rate, stock_quantity)
SELECT s.id, x.sku, x.name, x.category, x.rate, x.stock FROM sports s JOIN (
  SELECT 'Badminton' AS sport, 'BD-RKT' AS sku, 'Raket badminton' AS name, 'RACKET' AS category, 15000 AS rate, 10 AS stock
  UNION ALL SELECT 'Badminton', 'BD-SHT', 'Shuttlecock (1 tabung)', 'SHUTTLECOCK', 25000, 20
  UNION ALL SELECT 'Tenis Lapangan', 'TN-RKT', 'Raket tenis', 'RACKET', 20000, 8
  UNION ALL SELECT 'Tenis Lapangan', 'TN-BAL', 'Bola tenis (1 set)', 'BALL', 15000, 10
  UNION ALL SELECT 'Tenis Meja', 'TM-BAT', 'Bet tenis meja', 'RACKET', 8000, 10
  UNION ALL SELECT 'Tenis Meja', 'TM-BAL', 'Bola tenis meja (1 set)', 'BALL', 5000, 20
  UNION ALL SELECT 'Padel', 'PD-RKT', 'Raket padel', 'RACKET', 30000, 8
  UNION ALL SELECT 'Padel', 'PD-BAL', 'Bola padel (1 set)', 'BALL', 15000, 10
  UNION ALL SELECT 'Pickleball', 'PB-PDL', 'Paddle pickleball', 'RACKET', 15000, 10
  UNION ALL SELECT 'Pickleball', 'PB-BAL', 'Bola pickleball (1 set)', 'BALL', 10000, 20
) x ON x.sport = s.name OR (x.sport = 'Tenis Lapangan' AND s.name IN ('Tennis', 'Tenis Lapangan'));

-- Akun demo (GANTI kata sandi atau hapus akun ini sebelum web dibuka untuk umum).
INSERT INTO users (nama_lengkap, username, email, no_hp, password, role) VALUES
('Admin Arena', 'admin', 'admin@arena.test', '081200000001', '$2y$10$iiftJt2fZnJ8FQfQRYIgBO11OMThisJXKtCWuDgYHkJlvByw7xqkG', 'ADMIN'),
('Manager Arena', 'manager', 'manager@arena.test', '081200000002', '$2y$10$nbiNtkPtOdDohNUVbDdJbuX.EpCH5x5KN8nmyk4UT4RU.DESkijI.', 'MANAGER'),
('Pengguna Demo', 'pengguna', 'pengguna@arena.test', '081200000003', '$2y$10$L7ZbjOvZud6yts.y56dZe.btKDmJaf0Ap6STPaDsvSre/EAbqUjyK', 'CUSTOMER');
