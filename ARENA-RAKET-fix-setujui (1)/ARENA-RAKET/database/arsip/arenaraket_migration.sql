-- Migrasi idempoten dari database arenaraket lama; impor setelah arenaraket_schema.sql.
USE arena_raket;

INSERT IGNORE INTO sports (id, name)
SELECT id, name FROM arenaraket.sports;

INSERT IGNORE INTO users
  (id, nama_lengkap, username, email, no_hp, password, role, status, created_at)
SELECT id, full_name, CONCAT('legacy_', id), email, COALESCE(phone, ''), password_hash,
       CASE role WHEN 'STAFF' THEN 'MANAGER' ELSE role END, 'AKTIF', created_at
FROM arenaraket.users;

INSERT IGNORE INTO courts
  (id, sport_id, code, name, court_type, location, facilities, session_rate, is_active, created_at)
SELECT id, sport_id, code, name, court_type, location, facilities, session_rate, is_active, created_at
FROM arenaraket.courts;

INSERT IGNORE INTO equipment
  (id, sport_id, sku, name, category, rental_rate, stock_quantity, is_active)
SELECT id, sport_id, sku, name, category, rental_rate, stock_quantity, is_active
FROM arenaraket.equipment;

INSERT IGNORE INTO reservations
  (id, booking_code, customer_id, court_id, sport_id, customer_name, customer_phone, players, notes,
   starts_at, ends_at, court_amount, equipment_amount, total_amount, dp_required, status, approved_by,
   approved_at, checked_in_at, completed_at, created_at, updated_at)
SELECT id, booking_code, customer_id, court_id, sport_id, customer_name, customer_phone, players, notes,
       starts_at, ends_at, court_amount, equipment_amount, total_amount, dp_required, status, approved_by,
       approved_at, checked_in_at, completed_at, created_at, updated_at
FROM arenaraket.reservations;

INSERT IGNORE INTO reservation_equipment (reservation_id, equipment_id, quantity, unit_rate)
SELECT reservation_id, equipment_id, quantity, unit_rate
FROM arenaraket.reservation_equipment;

INSERT IGNORE INTO payments
  (id, reservation_id, payment_type, amount, status, payment_method, transaction_reference,
   proof_file_path, proof_mime_type, proof_uploaded_at, verified_by, verified_at, paid_at, created_at)
SELECT id, reservation_id, payment_type, amount, status, payment_method, transaction_reference,
       proof_file_path, proof_mime_type, proof_uploaded_at, verified_by, verified_at, paid_at, created_at
FROM arenaraket.payments;

INSERT IGNORE INTO rental_handoffs
  (id, reservation_id, equipment_id, quantity_issued, quantity_returned, issued_by, returned_by,
   issued_at, returned_at, return_condition, notes)
SELECT id, reservation_id, equipment_id, quantity_issued, quantity_returned, issued_by, returned_by,
       issued_at, returned_at, return_condition, notes
FROM arenaraket.rental_handoffs;

