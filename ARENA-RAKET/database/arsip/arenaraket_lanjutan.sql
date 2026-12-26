-- Data contoh peralatan sewa (tarif per sesi sewa). Jalankan sekali setelah arenaraket_schema.sql.
USE arena_raket;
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
