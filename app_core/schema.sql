CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(160) NOT NULL UNIQUE,
  whatsapp VARCHAR(20) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner', 'admin') NOT NULL DEFAULT 'owner',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  province VARCHAR(80) NOT NULL,
  city VARCHAR(80) NOT NULL,
  city_slug VARCHAR(100) NOT NULL,
  landmark VARCHAR(120) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  INDEX idx_loc_prov_city (province, city),
  INDEX idx_loc_city_slug (city_slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS properties (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id BIGINT UNSIGNED NOT NULL,
  location_id INT UNSIGNED DEFAULT NULL,
  category ENUM('kos', 'homestay', 'apartemen', 'penginapan', 'oleh-oleh', 'rental', 'olahraga-urban', 'laundry') NOT NULL,
  title VARCHAR(180) NOT NULL,
  slug VARCHAR(200) NOT NULL UNIQUE,
  province VARCHAR(80) NOT NULL,
  city VARCHAR(80) NOT NULL,
  city_slug VARCHAR(100) NOT NULL,
  landmark VARCHAR(120) NOT NULL,
  price_amount INT UNSIGNED NOT NULL,
  price_unit ENUM('malam', 'bulan', 'tahun', 'hari', 'jam', 'paket', 'sesi', 'kg') NOT NULL DEFAULT 'bulan',
  whatsapp VARCHAR(20) NOT NULL,
  facilities VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NOT NULL,
  views_count INT UNSIGNED NOT NULL DEFAULT 0,
  wa_clicks INT UNSIGNED NOT NULL DEFAULT 0,
  is_verified TINYINT(1) NOT NULL DEFAULT 0,
  is_featured TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('pending', 'published', 'rejected') NOT NULL DEFAULT 'published',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_prop_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_prop_loc FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  INDEX idx_prop_search (status, is_featured, category, province, city_slug),
  INDEX idx_prop_owner (owner_id),
  INDEX idx_prop_popular (status, views_count)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS property_photos (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id BIGINT UNSIGNED NOT NULL,
  owner_id BIGINT UNSIGNED NOT NULL,
  file_path VARCHAR(255) NOT NULL,
  is_cover TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_photo_prop FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
  CONSTRAINT fk_photo_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
  INDEX idx_photo_prop (property_id, is_cover)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subscriptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  property_id BIGINT UNSIGNED NOT NULL,
  owner_id BIGINT UNSIGNED NOT NULL,
  plan_name VARCHAR(60) NOT NULL,
  amount INT UNSIGNED NOT NULL,
  starts_at DATETIME NOT NULL,
  ends_at DATETIME NOT NULL,
  payment_status ENUM('unpaid', 'paid', 'expired') NOT NULL DEFAULT 'unpaid',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_sub_prop FOREIGN KEY (property_id) REFERENCES properties(id) ON DELETE CASCADE,
  INDEX idx_sub_active (property_id, payment_status, ends_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rate_limits (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  action_hash CHAR(64) NOT NULL,
  attempted_at INT UNSIGNED NOT NULL,
  INDEX idx_rl_bucket (action_hash, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS security_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id BIGINT UNSIGNED DEFAULT NULL,
  event_type VARCHAR(60) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  detail VARCHAR(255) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sec_user_time (user_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO locations (province, city, city_slug, landmark, slug) VALUES
('Banten', 'Tangerang', 'tangerang', 'Dekat Bandara Soekarno-Hatta', 'banten-tangerang-bandara-soetta'),
('Banten', 'Tangerang Selatan', 'tangerang-selatan', 'Sekitar BSD City & ICE BSD', 'banten-tangsel-bsd-city'),
('DKI Jakarta', 'Jakarta Selatan', 'jakarta-selatan', 'Dekat MRT Blok M & SCBD', 'dki-jakarta-selatan-scbd'),
('Jawa Barat', 'Bandung', 'bandung', 'Sekitar Dago & Kampus ITB', 'jawa-barat-bandung-dago'),
('Jawa Tengah', 'Wonosobo', 'wonosobo', 'Homestay Rombongan Dieng', 'jawa-tengah-wonosobo-dieng'),
('DI Yogyakarta', 'Sleman', 'sleman', 'Dekat Kampus UGM & Jakal', 'diy-sleman-ugm'),
('Jawa Timur', 'Surabaya', 'surabaya', 'Dekat Bandara Juanda', 'jawa-timur-surabaya-juanda'),
('Bali', 'Badung', 'badung', 'Sekitar Canggu & Seminyak', 'bali-badung-canggu');

-- VIST v10.69.0 10,000+ multi-tenant composite scale indexes
ALTER TABLE properties ADD INDEX idx_props_owner_created (owner_id, created_at);
ALTER TABLE properties ADD INDEX idx_props_cat_city_price (status, category, city_slug, price_amount);
ALTER TABLE property_photos ADD INDEX idx_photos_prop_cover (property_id, is_cover, id);
