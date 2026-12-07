-- =============================================================================
-- GarasiGo Unified Database Schema & Demo Seed
-- Engine: InnoDB | Charset: utf8mb4 | Collation: utf8mb4_unicode_ci
-- =============================================================================

DROP DATABASE IF EXISTS garasigo;
CREATE DATABASE garasigo CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE garasigo;

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 1. Users (user, sales, admin, hrd)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    password VARCHAR(255) NOT NULL,
    role ENUM('user','sales','admin','hrd') NOT NULL DEFAULT 'user',
    phone VARCHAR(20) NULL,
    address TEXT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_users_role_status (role, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Brands
CREATE TABLE brands (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL UNIQUE,
    slug VARCHAR(120) NOT NULL UNIQUE,
    logo VARCHAR(255) NULL,
    country VARCHAR(100) NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Vehicles
CREATE TABLE vehicles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    brand_id INT NOT NULL,
    name VARCHAR(200) NOT NULL,
    model VARCHAR(100) NOT NULL,
    type ENUM('SUV','MPV','Sedan','Hatchback','Pickup','LCGC','Crossover','Sport','Van') NOT NULL,
    `condition` ENUM('baru','bekas') NOT NULL,
    year INT NOT NULL,
    price DECIMAL(15,2) NOT NULL,
    mileage INT NOT NULL DEFAULT 0,
    transmission ENUM('manual','automatic','cvt') NOT NULL,
    fuel_type ENUM('bensin','diesel','hybrid','listrik') NOT NULL,
    engine_capacity INT NULL,
    color VARCHAR(50) NOT NULL,
    location VARCHAR(100) NULL,
    description TEXT NULL,
    specification TEXT NULL,
    features TEXT NULL,
    stock INT NOT NULL DEFAULT 1,
    status ENUM('tersedia','terjual','dipesan','tidak_tersedia') NOT NULL DEFAULT 'tersedia',
    image VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (brand_id) REFERENCES brands(id) ON DELETE RESTRICT,
    INDEX idx_vehicles_filter (brand_id, `condition`, type, year, price, status, transmission, fuel_type)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Vehicle Images
CREATE TABLE vehicle_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    image VARCHAR(255) NOT NULL,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Promos
CREATE TABLE promos (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NULL,
    name VARCHAR(200) NOT NULL,
    description TEXT NULL,
    discount DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Credit Packages
CREATE TABLE credit_packages (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    vehicle_condition ENUM('baru','bekas','semua') NOT NULL DEFAULT 'semua',
    tenor INT NOT NULL,
    interest_rate DECIMAL(5,2) NOT NULL,
    jenis_bunga ENUM('flat','anuitas','sliding') NOT NULL DEFAULT 'flat',
    description TEXT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Insurance Products
CREATE TABLE insurance_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(200) NOT NULL,
    type VARCHAR(100) NOT NULL,
    price DECIMAL(15,2) NOT NULL,
    description TEXT NULL,
    status ENUM('active','inactive') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Credit Applications
CREATE TABLE credit_applications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    vehicle_id INT NULL,
    status ENUM('draft','lengkap','terkunci') NOT NULL DEFAULT 'draft',
    nama_lengkap VARCHAR(150) NULL,
    nik TEXT NULL,
    tempat_lahir VARCHAR(100) NULL,
    tanggal_lahir DATE NULL,
    jenis_kelamin ENUM('L','P') NULL,
    status_pernikahan ENUM('belum_kawin','kawin','cerai_hidup','cerai_mati') NULL,
    agama VARCHAR(50) NULL,
    pendidikan ENUM('SD','SMP','SMA_SMK','D3','S1','S2','S3') NULL,
    nama_ibu_kandung TEXT NULL,
    alamat_lengkap TEXT NULL,
    kelurahan VARCHAR(100) NULL,
    kecamatan VARCHAR(100) NULL,
    kota VARCHAR(100) NULL,
    provinsi VARCHAR(100) NULL,
    kode_pos VARCHAR(10) NULL,
    status_tempat_tinggal ENUM('milik_sendiri','kontrak_sewa','rumah_orang_tua','rumah_dinas') NULL,
    lama_tinggal_tahun INT NULL,
    tidak_ada_cicilan_lain TINYINT(1) NOT NULL DEFAULT 0,
    total_plafon_cicilan_lain DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    cicilan_bulanan_lain DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    saldo_outstanding DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    kolektibilitas ENUM('kol_1','kol_2','kol_3','kol_4','kol_5') NULL,
    jenis_pekerjaan ENUM('karyawan_swasta','pns_bumn','wiraswasta','profesional','lainnya') NULL,
    nama_perusahaan VARCHAR(150) NULL,
    sektor_usaha VARCHAR(100) NULL,
    lama_bekerja_tahun INT NULL,
    lama_bekerja_bulan INT NULL,
    penghasilan_bulanan DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    penghasilan_lain DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    jumlah_tanggungan INT NOT NULL DEFAULT 0,
    persetujuan_data TINYINT(1) NOT NULL DEFAULT 0,
    persetujuan_at DATETIME NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_ca_user_id (user_id),
    INDEX idx_ca_status (status),
    INDEX idx_ca_user_status (user_id, status),
    INDEX idx_ca_vehicle (vehicle_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Credit Application Documents
CREATE TABLE credit_application_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    application_id INT NOT NULL,
    jenis ENUM('ktp','kk','npwp','slip_gaji','rekening_koran','foto_dengan_ktp','slik_opsional') NOT NULL,
    file_path VARCHAR(255) NOT NULL,
    nama_asli VARCHAR(255) NOT NULL,
    mime VARCHAR(100) NOT NULL,
    ukuran INT NOT NULL,
    status ENUM('menunggu','diterima','perlu_perbaikan') NOT NULL DEFAULT 'menunggu',
    catatan_sales TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_cad_application_id (application_id),
    UNIQUE KEY uniq_cad_app_jenis (application_id, jenis),
    FOREIGN KEY (application_id) REFERENCES credit_applications(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Purchase Requests
CREATE TABLE purchase_requests (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    vehicle_id INT NOT NULL,
    sales_id INT NULL,
    credit_package_id INT NULL,
    credit_application_id INT NULL,
    dp DECIMAL(15,2) NULL,
    tenor INT NULL,
    interest_rate DECIMAL(5,2) NULL,
    jenis_bunga ENUM('flat','anuitas','sliding') NOT NULL DEFAULT 'flat',
    monthly_installment DECIMAL(15,2) NULL,
    total_interest DECIMAL(15,2) NULL,
    total_payment DECIMAL(15,2) NULL,
    interest_percentage DECIMAL(5,2) NULL,
    principal_percentage DECIMAL(5,2) NULL,
    status ENUM('submitted','processing','follow_up','waiting_payment','completed','rejected') NOT NULL DEFAULT 'submitted',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE RESTRICT,
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (credit_package_id) REFERENCES credit_packages(id) ON DELETE SET NULL,
    FOREIGN KEY (credit_application_id) REFERENCES credit_applications(id) ON DELETE SET NULL,
    INDEX idx_pr_lookup (user_id, vehicle_id, sales_id, status),
    INDEX idx_pr_credit_app (credit_application_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. Trade-Ins
CREATE TABLE trade_ins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    sales_id INT NULL,
    vehicle_name VARCHAR(200) NOT NULL,
    brand VARCHAR(100) NOT NULL,
    model VARCHAR(100) NOT NULL,
    year INT NOT NULL,
    `condition` VARCHAR(50) NOT NULL,
    estimated_price DECIMAL(15,2) NULL,
    image VARCHAR(255) NULL,
    status ENUM('submitted','inspection','valuation','approved','rejected','completed') NOT NULL DEFAULT 'submitted',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. Service Bookings
CREATE TABLE service_bookings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    vehicle_id INT NULL,
    vehicle_brand VARCHAR(100) NULL,
    vehicle_model VARCHAR(100) NULL,
    license_plate VARCHAR(20) NULL,
    service_type VARCHAR(100) NOT NULL,
    service_date DATE NOT NULL,
    notes TEXT NULL,
    status ENUM('submitted','confirmed','completed','cancelled') NOT NULL DEFAULT 'submitted',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. Sales Follow Ups
CREATE TABLE sales_follow_ups (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sales_id INT NOT NULL,
    customer_id INT NOT NULL,
    purchase_request_id INT NULL,
    follow_up_date DATE NOT NULL,
    status ENUM('belum_dihubungi','sudah_dihubungi','follow_up','berminat','tidak_berminat','selesai') NOT NULL DEFAULT 'belum_dihubungi',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. Transactions
CREATE TABLE transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    purchase_request_id INT NULL,
    user_id INT NOT NULL,
    sales_id INT NULL,
    vehicle_id INT NOT NULL,
    transaction_number VARCHAR(50) NOT NULL UNIQUE,
    transaction_date DATE NOT NULL,
    total_price DECIMAL(15,2) NOT NULL,
    payment_method ENUM('cash','credit') NOT NULL,
    status ENUM('pending','paid','completed','cancelled') NOT NULL DEFAULT 'pending',
    notes TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests(id) ON DELETE SET NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. Activity Logs
CREATE TABLE activity_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(100) NULL,
    record_id INT NULL,
    description TEXT NULL,
    ip_address VARCHAR(45) NULL,
    user_agent TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. Credit Simulations (Two-way negotiation threads)
CREATE TABLE credit_simulations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    vehicle_id INT NOT NULL,
    user_id INT NOT NULL,
    sales_id INT NULL,
    purchase_request_id INT NULL,
    parent_id INT NULL,
    thread_code VARCHAR(50) NOT NULL,
    pengirim_role ENUM('user','sales') NOT NULL,
    jenis_bunga ENUM('flat','anuitas','sliding') NOT NULL DEFAULT 'flat',
    credit_package_id INT NULL,
    harga_otr DECIMAL(15,2) NOT NULL,
    dp DECIMAL(15,2) NOT NULL,
    plafon DECIMAL(15,2) NOT NULL,
    tenor INT NOT NULL,
    bunga_per_tahun DECIMAL(5,2) NOT NULL,
    cicilan_awal DECIMAL(15,2) NOT NULL,
    cicilan_akhir DECIMAL(15,2) NOT NULL,
    total_bunga DECIMAL(15,2) NOT NULL,
    total_bayar DECIMAL(15,2) NOT NULL,
    catatan TEXT NULL,
    status ENUM('terkirim','dilihat','disetujui','ditolak','kedaluwarsa') NOT NULL DEFAULT 'terkirim',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests(id) ON DELETE SET NULL,
    FOREIGN KEY (parent_id) REFERENCES credit_simulations(id) ON DELETE SET NULL,
    FOREIGN KEY (credit_package_id) REFERENCES credit_packages(id) ON DELETE SET NULL,
    INDEX idx_cs_user (user_id),
    INDEX idx_cs_sales (sales_id),
    INDEX idx_cs_vehicle (vehicle_id),
    INDEX idx_cs_thread (thread_code),
    INDEX idx_cs_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. Sales Attendance (Presensi)
CREATE TABLE sales_attendance (
    id INT AUTO_INCREMENT PRIMARY KEY,
    sales_id INT NOT NULL,
    tanggal DATE NOT NULL,
    jam_masuk TIME NULL,
    jam_pulang TIME NULL,
    status ENUM('hadir','terlambat','izin','sakit','alpha') NOT NULL DEFAULT 'hadir',
    keterangan TEXT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_sales_tanggal (sales_id, tanggal),
    INDEX idx_attendance_tanggal (tanggal),
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. Sales Reviews
CREATE TABLE sales_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    purchase_request_id INT NOT NULL,
    user_id INT NOT NULL,
    sales_id INT NOT NULL,
    rating TINYINT NOT NULL,
    komentar TEXT NULL,
    status ENUM('tampil','disembunyikan') NOT NULL DEFAULT 'tampil',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_review_pr (purchase_request_id),
    INDEX idx_review_sales (sales_id, status),
    FOREIGN KEY (purchase_request_id) REFERENCES purchase_requests(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. Reward Settings
CREATE TABLE reward_settings (
    id INT AUTO_INCREMENT PRIMARY KEY,
    bobot_presensi INT NOT NULL DEFAULT 30,
    bobot_penjualan INT NOT NULL DEFAULT 40,
    bobot_review INT NOT NULL DEFAULT 30,
    jam_batas_masuk TIME NOT NULL DEFAULT '09:00:00',
    min_review INT NOT NULL DEFAULT 3,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. Reward Winners
CREATE TABLE reward_winners (
    id INT AUTO_INCREMENT PRIMARY KEY,
    periode_awal DATE NOT NULL,
    periode_akhir DATE NOT NULL,
    sales_id INT NOT NULL,
    skor_akhir DECIMAL(6,2) NOT NULL DEFAULT 0.00,
    peringkat INT NOT NULL,
    catatan TEXT NULL,
    ditetapkan_oleh INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uniq_winner_period_sales (periode_awal, periode_akhir, sales_id),
    INDEX idx_winner_period (periode_awal, periode_akhir),
    FOREIGN KEY (sales_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (ditetapkan_oleh) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================================
-- SEED DATA
-- =============================================================================

-- Demo Accounts (password for all accounts: 'password')
INSERT INTO users (id, name, email, password, role, phone, address, status) VALUES
(1, 'Administrator', 'admin@garasigo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin', '081200000001', 'Showroom GarasiGo Pusat, Jakarta', 'active'),
(2, 'Ahmad Rizky', 'sales@garasigo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'sales', '081200000002', 'Jakarta Selatan', 'active'),
(3, 'Budi Santoso', 'user@garasigo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user', '081299998888', 'Jl. Kemang Raya No. 12, Jakarta', 'active'),
(4, 'Dewi Lestari', 'dewi@garasigo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'user', '081200000004', 'Jl. Dago No. 45, Bandung', 'active'),
(5, 'Siti Nurhaliza', 'sales2@garasigo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'sales', '081200000005', 'Surabaya', 'active'),
(6, 'Rendra Pratama', 'sales3@garasigo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'sales', '081290002222', 'Bandung', 'active'),
(7, 'Hana Rahmawati', 'hrd@garasigo.local', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'hrd', '081290001111', 'Kantor Pusat GarasiGo, Jakarta', 'active');

-- Brands
INSERT INTO `brands` (`id`, `name`, `slug`, `logo`, `country`, `status`) VALUES
(1, 'Toyota', 'toyota', 'toyota.svg', 'japan', 'active'),
(2, 'Honda', 'honda', 'honda.svg', 'japan', 'active'),
(3, 'Daihatsu', 'daihatsu', 'daihatsu.svg', 'japan', 'active'),
(4, 'Suzuki', 'suzuki', 'brand_6aaf8d8d00c2f.jpg', 'japan', 'active'),
(5, 'Mitsubishi', 'mitsubishi', 'mitsubishi.svg', 'japan', 'active'),
(6, 'Hyundai', 'hyundai', 'brand_6aaf8cc3a3b81.jpg', 'south-korea', 'active'),
(7, 'Wuling', 'wuling', 'wuling.svg', 'china', 'active'),
(8, 'BMW', 'bmw', 'brand_6aaf8cabd9560.jpg', 'germany', 'active'),
(9, 'Mercedes-Benz', 'mercedes-benz', 'mercedes-benz.svg', 'germany', 'active');

-- Vehicles
INSERT INTO `vehicles` (`id`, `brand_id`, `name`, `model`, `type`, `condition`, `year`, `price`, `mileage`, `transmission`, `fuel_type`, `engine_capacity`, `color`, `location`, `description`, `specification`, `features`, `stock`, `status`, `image`) VALUES
(1, 1, 'Toyota Fortuner 2.4 VRZ', 'Fortuner', 'SUV', 'baru', 2025, '198750000.00', 0, 'automatic', 'diesel', 2393, 'Hitam', 'Jakarta', 'SUV tangguh untuk segala medan', 'Mesin 2.4L Diesel', 'ABS, Airbags, Keyless', 5, 'terjual', 'veh_1_hero.jpg'),
(2, 1, 'Toyota Avanza 1.5 G', 'Avanza', 'MPV', 'baru', 2025, '167850000.00', 0, 'cvt', 'bensin', 1496, 'Putih', 'Surabaya', 'MPV idaman keluarga', 'Mesin 1.5L Bensin', 'ABS, Head unit layar sentuh', 3, 'terjual', 'veh_2_hero.jpg'),
(3, 2, 'Honda HR-V 1.5 Turbo RS', 'HR-V', 'SUV', 'baru', 2025, '194199995.00', 0, 'manual', 'bensin', 1498, 'Merah', 'Bandung', 'Crossover stylish bertenaga turbo', 'Mesin 1.5L Turbo', 'Honda Sensing, Panoramic Roof', 2, 'tersedia', 'veh_6ad08b9f77e15.webp'),
(4, 2, 'Honda Brio RS', 'Brio', 'Hatchback', 'baru', 2025, '154600000.00', 0, 'manual', 'bensin', 1199, 'Kuning', 'Jakarta', 'City car lincah', 'Mesin 1.2L Bensin', 'Sporty Alloy Wheels', 4, 'tersedia', 'veh_6ad08c54e1a9a.jpg'),
(5, 3, 'Daihatsu Xenia 1.5 R Deluxe', 'Xenia', 'MPV', 'bekas', 2023, '138450000.00', 25000, 'manual', 'bensin', 1496, 'Perak', 'Jakarta', 'Mobil keluarga ekonomis', 'Mesin 1.5L', 'AC Double Blower', 1, 'tersedia', 'veh_5_hero.jpg'),
(6, 4, 'Suzuki XL7 Alpha', 'XL7', 'SUV', 'bekas', 2022, '159250000.00', 35000, 'automatic', 'bensin', 1462, 'Oranye', 'Surabaya', 'LSUV tangguh', 'Mesin 1.5L', 'Smart E-Mirror', 1, 'tersedia', 'veh_6_hero.jpg'),
(7, 5, 'Mitsubishi Pajero Sport Dakar', 'Pajero Sport', 'SUV', 'bekas', 2023, '196400000.00', 18000, 'automatic', 'diesel', 2442, 'Hitam', 'Bandung', 'SUV gagah berkelas', 'Mesin 2.4L Diesel', 'Sunroof, Blind Spot Warning', 1, 'tidak_tersedia', 'veh_7_hero.jpg'),
(8, 6, 'Hyundai Creta Prime', 'Creta', 'SUV', 'baru', 2025, '182900000.00', 0, 'cvt', 'bensin', 1497, 'Biru', 'Jakarta', 'Compact SUV canggih', 'Mesin 1.5L', 'Bose Premium Sound System', 3, 'tersedia', 'veh_8_hero.jpg'),
(9, 6, 'Hyundai Stargazer X', 'Stargazer', 'MPV', 'baru', 2025, '174350000.00', 0, 'cvt', 'bensin', 1497, 'Putih', 'Surabaya', 'MPV masa depan', 'Mesin 1.5L', 'Captain Seat', 2, 'tersedia', 'veh_9_hero.jpg'),
(10, 7, 'Wuling Air EV', 'Air EV', 'Hatchback', 'baru', 2025, '148800000.00', 0, 'automatic', 'listrik', NULL, 'Biru Muda', 'Jakarta', 'Mobil listrik perkotaan', 'Baterai 26.7 kWh', 'WIND, IoV', 5, 'tersedia', 'veh_10_hero.jpg'),
(11, 8, 'BMW X3 sDrive20i', 'X3', 'SUV', 'bekas', 2022, '199650000.00', 22000, 'automatic', 'bensin', 1998, 'Hitam', 'Jakarta', 'SAV premium mewah', 'Mesin 2.0L TwinPower Turbo', 'iDrive, Panoramic', 1, 'tersedia', 'veh_11_hero.jpg'),
(12, 9, 'Mercedes-Benz C200 Avantgarde', 'C-Class', 'Sedan', 'bekas', 2023, '197800000.00', 12000, 'automatic', 'bensin', 1496, 'Putih', 'Bandung', 'Sedan eksekutif', 'Mesin 1.5L EQ Boost', 'MBUX, Ambient Lighting', 1, 'tersedia', 'veh_12_hero.jpg'),
(13, 1, 'Toyota Hilux D-Cab V', 'Hilux', 'Pickup', 'baru', 2025, '189500000.00', 0, 'automatic', 'diesel', 2393, 'Perak', 'Surabaya', 'Double cabin tangguh', 'Mesin 2.4L Diesel', '4x4, Differential Lock', 2, 'tersedia', 'veh_13_hero.jpg'),
(14, 4, 'Suzuki Ertiga GX', 'Ertiga', 'MPV', 'baru', 2025, '162300000.00', 0, 'automatic', 'bensin', 1462, 'Abu-abu', 'Jakarta', 'Nyaman untuk keluarga', 'Mesin 1.5L', 'Smartplay Studio', 3, 'tersedia', 'veh_14_hero.jpg'),
(15, 3, 'Daihatsu Rocky 1.0 Turbo R ADS', 'Rocky', 'SUV', 'baru', 2025, '156750000.00', 0, 'cvt', 'bensin', 998, 'Kuning', 'Bandung', 'Compact SUV bertenaga turbo', 'Mesin 1.0L Turbo', 'A.S.A, ADS', 2, 'tersedia', 'veh_15_hero.jpg'),
(16, 5, 'Mitsubishi Xpander Cross', 'Xpander Cross', 'Crossover', 'baru', 2025, '179400000.00', 0, 'automatic', 'bensin', 1499, 'Putih', 'Jakarta', 'Crossover stylish', 'Mesin 1.5L', 'AYC, Digital AC', 4, 'tersedia', 'veh_16_hero.jpg'),
(17, 1, 'Toyota Corolla Altis 1.8 V', 'Corolla Altis', 'Sedan', 'baru', 2025, '190000000.00', 0, 'manual', 'bensin', 1800, 'Hitam Metalik', 'Jakarta', 'Sedan mewah dan nyaman', 'Mesin 1.8L DOHC Dual VVT-i', 'Toyota Safety Sense, Sunroof', 3, 'tersedia', 'veh_6ad08a76eaf3b.png'),
(18, 8, 'BMW M3 Touring', 'G81', 'Hatchback', 'baru', 2025, '199850000.00', 0, 'automatic', 'bensin', 3, 'Putih', 'Jakarta Selatan', 'BMW M3 Competition Touring 2025 warna putih (Alpine White) adalah mobil wagon performa tinggi yang memadukan tenaga mobil balap dengan fungsi praktis kendaraan keluarga', 'BMW M3 Competition Touring (LCI) 2025 warna putih (Alpine White / Mineral White) adalah mobil wagon atau estate performa tinggi dengan mesin 6-silinder 3.0L twin-turbo bertenaga 530 hp dan sistem penggerak all-wheel drive M xDrive', 'BMW M3 Touring (2025/LCI) warna putih adalah mobil estate performa tinggi dengan mesin 3.0L 6-silinder twin-turbo yang menghasilkan tenaga hingga 510–530 hp dan sistem penggerak All-Wheel Drive (M xDrive)', 1, 'tersedia', 'veh_6aafaf5047363.jpg');

-- Vehicle Images
INSERT INTO `vehicle_images` (`id`, `vehicle_id`, `image`, `sort_order`) VALUES
(1, 1, 'veh_1_hero.jpg', 0),
(2, 1, 'veh_1_rear.jpg', 1),
(3, 1, 'veh_1_interior.jpg', 2),
(4, 1, 'veh_1_side.jpg', 3),
(5, 2, 'veh_2_hero.jpg', 0),
(6, 2, 'veh_2_rear.jpg', 1),
(7, 2, 'veh_2_interior.jpg', 2),
(8, 2, 'veh_2_side.jpg', 3),
(9, 3, 'veh_6ad08b9f77e15.webp', 0),
(13, 4, 'veh_6ad08c54e1a9a.jpg', 0),
(17, 5, 'veh_5_hero.jpg', 0),
(18, 5, 'veh_5_rear.jpg', 1),
(19, 5, 'veh_5_interior.jpg', 2),
(20, 5, 'veh_5_side.jpg', 3),
(21, 6, 'veh_6_hero.jpg', 0),
(22, 6, 'veh_6_rear.jpg', 1),
(23, 6, 'veh_6_interior.jpg', 2),
(24, 6, 'veh_6_side.jpg', 3),
(25, 7, 'veh_7_hero.jpg', 0),
(26, 7, 'veh_7_rear.jpg', 1),
(27, 7, 'veh_7_interior.jpg', 2),
(28, 7, 'veh_7_side.jpg', 3),
(29, 8, 'veh_8_hero.jpg', 0),
(30, 8, 'veh_8_rear.jpg', 1),
(31, 8, 'veh_8_interior.jpg', 2),
(32, 8, 'veh_8_side.jpg', 3),
(33, 9, 'veh_9_hero.jpg', 0),
(34, 9, 'veh_9_rear.jpg', 1),
(35, 9, 'veh_9_interior.jpg', 2),
(36, 9, 'veh_9_side.jpg', 3),
(37, 10, 'veh_10_hero.jpg', 0),
(38, 10, 'veh_10_rear.jpg', 1),
(39, 10, 'veh_10_interior.jpg', 2),
(40, 10, 'veh_10_side.jpg', 3),
(41, 11, 'veh_11_hero.jpg', 0),
(42, 11, 'veh_11_rear.jpg', 1),
(43, 11, 'veh_11_interior.jpg', 2),
(44, 11, 'veh_11_side.jpg', 3),
(45, 12, 'veh_12_hero.jpg', 0),
(46, 12, 'veh_12_rear.jpg', 1),
(47, 12, 'veh_12_interior.jpg', 2),
(48, 12, 'veh_12_side.jpg', 3),
(49, 13, 'veh_13_hero.jpg', 0),
(50, 13, 'veh_13_rear.jpg', 1),
(51, 13, 'veh_13_interior.jpg', 2),
(52, 13, 'veh_13_side.jpg', 3),
(53, 14, 'veh_14_hero.jpg', 0),
(54, 14, 'veh_14_rear.jpg', 1),
(55, 14, 'veh_14_interior.jpg', 2),
(56, 14, 'veh_14_side.jpg', 3),
(57, 15, 'veh_15_hero.jpg', 0),
(58, 15, 'veh_15_rear.jpg', 1),
(59, 15, 'veh_15_interior.jpg', 2),
(60, 15, 'veh_15_side.jpg', 3),
(61, 16, 'veh_16_hero.jpg', 0),
(62, 16, 'veh_16_rear.jpg', 1),
(63, 16, 'veh_16_interior.jpg', 2),
(64, 16, 'veh_16_side.jpg', 3),
(65, 17, 'veh_6ad08a76eaf3b.png', 0),
(69, 18, 'veh_6aafaf5047363.jpg', 0),
(70, 18, 'veh_18_rear.jpg', 1),
(71, 18, 'veh_18_interior.jpg', 2),
(72, 18, 'veh_18_side.jpg', 3),
(74, 17, 'veh_6ad08a76ec731.png', 4),
(75, 17, 'veh_6ad08a76ecf97.webp', 5),
(76, 17, 'veh_6ad08aea26570.jpg', 6),
(77, 17, 'veh_6ad08aea26d82.jpg', 7),
(78, 3, 'veh_6ad08be2a4d7d.jpg', 1),
(79, 3, 'veh_6ad08be2a55e9.webp', 2),
(80, 3, 'veh_6ad08be2a5d24.webp', 3),
(81, 3, 'veh_6ad08be2a6490.webp', 4),
(82, 4, 'veh_6ad08c6c4400a.jpg', 1);

-- Credit Packages
INSERT INTO `credit_packages` (`id`, `name`, `vehicle_condition`, `tenor`, `interest_rate`, `jenis_bunga`, `description`, `status`) VALUES
(1, 'Kredit Ringan Mobil Baru', 'baru', 12, '3.50', 'flat', 'Cicilan ringan tenor pendek', 'active'),
(2, 'Kredit Standar Mobil Baru', 'baru', 36, '4.20', 'flat', 'Kredit standar mobil baru tenor 3 tahun', 'active'),
(3, 'Kredit Panjang Mobil Baru', 'baru', 60, '5.00', 'flat', 'Kredit dengan cicilan terjangkau 5 tahun', 'active'),
(4, 'Kredit Mobil Bekas Reguler', 'bekas', 36, '6.50', 'flat', 'Kredit mobil bekas 3 tahun', 'active'),
(5, 'Kredit Mobil Bekas Panjang', 'bekas', 48, '7.00', 'flat', 'Kredit mobil bekas 4 tahun', 'active'),
(6, 'Kredit Fleksibel', 'semua', 24, '4.80', 'flat', 'Fleksibel untuk semua mobil', 'active'),
(9, 'Kredit Ringan Mobil Baru', 'baru', 12, '3.50', 'anuitas', 'Cicilan ringan tenor pendek', 'active'),
(10, 'Kredit Standar Mobil Baru', 'baru', 36, '4.20', 'anuitas', 'Kredit standar mobil baru tenor 3 tahun', 'active'),
(11, 'Kredit Panjang Mobil Baru', 'baru', 60, '5.00', 'anuitas', 'Kredit dengan cicilan terjangkau 5 tahun', 'active'),
(12, 'Kredit Mobil Bekas Reguler', 'bekas', 36, '6.50', 'anuitas', 'Kredit mobil bekas 3 tahun', 'active'),
(13, 'Kredit Mobil Bekas Panjang', 'bekas', 48, '7.00', 'anuitas', 'Kredit mobil bekas 4 tahun', 'active'),
(14, 'Kredit Fleksibel', 'semua', 24, '4.80', 'anuitas', 'Fleksibel untuk semua mobil', 'active'),
(15, 'Kredit Ringan Mobil Baru', 'baru', 12, '3.50', 'sliding', 'Cicilan awal lebih besar menurun tiap bulan tenor 1 tahun bunga sliding', 'active'),
(16, 'Kredit Standar Mobil Baru', 'baru', 36, '4.20', 'sliding', 'Cicilan awal lebih besar menurun tiap bulan tenor 3 tahun bunga sliding', 'active'),
(17, 'Kredit Panjang Mobil Baru', 'baru', 60, '5.00', 'sliding', 'Cicilan menurun tiap bulan tenor 5 tahun bunga sliding', 'active'),
(18, 'Kredit Mobil Bekas Reguler', 'bekas', 36, '6.50', 'sliding', 'Kredit mobil bekas cicilan menurun tenor 3 tahun bunga sliding', 'active'),
(19, 'Kredit Mobil Bekas Panjang', 'bekas', 48, '7.00', 'sliding', 'Kredit mobil bekas cicilan menurun tenor 4 tahun bunga sliding', 'active'),
(20, 'Kredit Fleksibel', 'semua', 24, '4.80', 'sliding', 'Fleksibel cicilan menurun untuk semua mobil bunga sliding', 'active');

-- Insurance Products
INSERT INTO `insurance_products` (`id`, `name`, `type`, `price`, `description`, `status`) VALUES
(1, 'Asuransi All Risk Premium', 'All Risk', '5500000.00', 'Perlindungan menyeluruh premium', 'active'),
(2, 'Asuransi TLO Standard', 'TLO', '1800000.00', 'Perlindungan total loss only', 'active'),
(3, 'Asuransi All Risk Basic', 'All Risk', '3200000.00', 'Perlindungan all risk dasar', 'active'),
(4, 'Asuransi Kombinasi', 'Kombinasi', '4000000.00', 'Kombinasi All Risk dan TLO', 'active');

-- Promos
INSERT INTO `promos` (`id`, `vehicle_id`, `name`, `description`, `discount`, `start_date`, `end_date`, `status`) VALUES
(1, 1, 'Promo Akhir Tahun', 'Diskon besar akhir tahun', '7500000.00', '2025-01-01', '2026-12-31', 'active'),
(2, 3, 'Promo Spesial HR-V', 'Potongan harga khusus', '5500000.00', '2025-01-01', '2025-12-31', 'active'),
(3, 9, 'Promo Trade-in Bonus', 'Tambahan diskon trade in', '3250000.00', '2025-01-01', '2025-12-31', 'active');

-- Reward Settings
INSERT INTO reward_settings (id, bobot_presensi, bobot_penjualan, bobot_review, jam_batas_masuk, min_review) VALUES (1, 30, 40, 30, '09:00:00', 3);

-- Trade-Ins
INSERT INTO trade_ins (id, user_id, sales_id, vehicle_name, brand, model, year, `condition`, estimated_price, status, notes) VALUES
(1, 3, 2, 'Toyota Avanza 1.3 G 2019', 'Toyota', 'Avanza', 2019, 'Sangat Baik', 145000000.00, 'submitted', 'Ingin tukar tambah Fortuner'),
(2, 4, 5, 'Honda Jazz RS 2020', 'Honda', 'Jazz', 2020, 'Baik', 165000000.00, 'inspection', 'Pemeriksaan fisik dijadwalkan');

-- Service Bookings
INSERT INTO service_bookings (id, user_id, vehicle_id, vehicle_brand, vehicle_model, license_plate, service_type, service_date, notes, status) VALUES
(1, 3, 9, 'Hyundai', 'Stargazer X', 'B 1234 XYZ', 'Servis Berkala', DATE_ADD(CURDATE(), INTERVAL 14 DAY), 'Servis 10.000 km', 'submitted'),
(2, 4, NULL, 'Honda', 'Jazz', 'D 4321 ABC', 'Ganti Oli', DATE_ADD(CURDATE(), INTERVAL 7 DAY), 'Sekalian cek rem', 'confirmed');

-- Purchase Requests (completed across 6+ months + exact 3-month and 1-year boundaries + active pipeline)
INSERT INTO purchase_requests (id, user_id, vehicle_id, sales_id, credit_package_id, dp, tenor, interest_rate, jenis_bunga, monthly_installment, status, notes, created_at, updated_at) VALUES
(1, 3, 1, 2, 4, 39750000.00, 36, 4.20, 'flat', 4970958.33, 'processing', 'Menunggu proses leasing', DATE_SUB(NOW(), INTERVAL 3 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(2, 4, 3, 2, NULL, 50000000.00, NULL, NULL, 'flat', NULL, 'submitted', 'Minat cash', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(3, 3, 9, 5, 1, 35000000.00, 12, 3.50, 'flat', 12019445.83, 'completed', 'Selesai serah terima', DATE_SUB(CURDATE(), INTERVAL 180 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 175 DAY), ' 15:30:00')),
(4, 3, 1, 2, 4, 49687500.00, 36, 4.20, 'flat', 4660104.17, 'completed', 'Penjualan selesai #1', DATE_SUB(CURDATE(), INTERVAL 7 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 5 DAY), ' 15:30:00')),
(5, 4, 2, 2, 5, 41962500.00, 36, 4.20, 'anuitas', 3726100.00, 'completed', 'Penjualan selesai #2', DATE_SUB(CURDATE(), INTERVAL 14 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 12 DAY), ' 15:30:00')),
(6, 3, 3, 2, 4, 48550000.00, 36, 4.20, 'flat', 4553433.33, 'completed', 'Penjualan selesai #3', DATE_SUB(CURDATE(), INTERVAL 20 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 18 DAY), ' 15:30:00')),
(7, 4, 4, 2, 1, 38650000.00, 12, 3.50, 'flat', 10000683.33, 'completed', 'Penjualan selesai #4', DATE_SUB(CURDATE(), INTERVAL 27 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 25 DAY), ' 15:30:00')),
(8, 3, 5, 2, 10, 34612500.00, 36, 6.50, 'flat', 3447000.00, 'completed', 'Penjualan selesai #5', DATE_SUB(CURDATE(), INTERVAL 42 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 40 DAY), ' 15:30:00')),
(9, 4, 6, 2, 10, 39812500.00, 36, 6.50, 'flat', 3964000.00, 'completed', 'Penjualan selesai #6', DATE_SUB(CURDATE(), INTERVAL 67 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 65 DAY), ' 15:30:00')),
(10, 3, 8, 2, 4, 45725000.00, 36, 4.20, 'flat', 4288000.00, 'completed', 'Penjualan tepat batas 3 bulan', DATE_SUB(DATE_SUB(CURDATE(), INTERVAL 3 MONTH), INTERVAL 2 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 3 MONTH), ' 15:30:00')),
(11, 4, 10, 2, 4, 37200000.00, 36, 4.20, 'flat', 3488000.00, 'completed', 'Penjualan selesai #8', DATE_SUB(CURDATE(), INTERVAL 127 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 125 DAY), ' 15:30:00')),
(12, 3, 11, 2, 10, 49912500.00, 36, 6.50, 'flat', 4970000.00, 'completed', 'Penjualan selesai #9', DATE_SUB(CURDATE(), INTERVAL 162 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 160 DAY), ' 15:30:00')),
(13, 4, 2, 5, 4, 41962500.00, 36, 4.20, 'flat', 3935000.00, 'completed', 'Penjualan selesai #10', DATE_SUB(CURDATE(), INTERVAL 10 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 8 DAY), ' 15:30:00')),
(14, 3, 3, 5, 4, 48550000.00, 36, 4.20, 'flat', 4553000.00, 'completed', 'Penjualan selesai #11', DATE_SUB(CURDATE(), INTERVAL 22 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 20 DAY), ' 15:30:00')),
(15, 4, 7, 5, 10, 49100000.00, 36, 6.50, 'flat', 4889000.00, 'completed', 'Penjualan selesai #12', DATE_SUB(CURDATE(), INTERVAL 50 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 48 DAY), ' 15:30:00')),
(16, 3, 12, 5, 10, 49450000.00, 36, 6.50, 'flat', 4924000.00, 'completed', 'Penjualan selesai #13', DATE_SUB(CURDATE(), INTERVAL 77 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 75 DAY), ' 15:30:00')),
(17, 4, 13, 5, 4, 47375000.00, 36, 4.20, 'flat', 4442000.00, 'completed', 'Penjualan selesai #14', DATE_SUB(CURDATE(), INTERVAL 112 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 110 DAY), ' 15:30:00')),
(18, 3, 14, 5, 4, 40575000.00, 36, 4.20, 'flat', 3805000.00, 'completed', 'Penjualan selesai #15', DATE_SUB(CURDATE(), INTERVAL 147 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 145 DAY), ' 15:30:00')),
(19, 4, 4, 6, 4, 38650000.00, 36, 4.20, 'flat', 3624000.00, 'completed', 'Penjualan selesai #16', DATE_SUB(CURDATE(), INTERVAL 16 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 14 DAY), ' 15:30:00')),
(20, 3, 15, 6, 4, 39187500.00, 36, 4.20, 'flat', 3675000.00, 'completed', 'Penjualan selesai #17', DATE_SUB(CURDATE(), INTERVAL 57 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 55 DAY), ' 15:30:00')),
(21, 4, 16, 6, 4, 44850000.00, 36, 4.20, 'flat', 4206000.00, 'completed', 'Penjualan selesai #18', DATE_SUB(CURDATE(), INTERVAL 132 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 130 DAY), ' 15:30:00')),
(22, 3, 18, 6, 4, 49962500.00, 36, 4.20, 'flat', 4685000.00, 'completed', 'Penjualan tepat batas 1 tahun', DATE_SUB(DATE_SUB(CURDATE(), INTERVAL 1 YEAR), INTERVAL 2 DAY), CONCAT(DATE_SUB(CURDATE(), INTERVAL 1 YEAR), ' 15:30:00')),
(23, 4, 1, 5, NULL, 40000000.00, NULL, NULL, 'flat', NULL, 'rejected', 'Batal pengajuan', DATE_SUB(NOW(), INTERVAL 15 DAY), DATE_SUB(NOW(), INTERVAL 14 DAY)),
(24, 3, 2, 6, NULL, 35000000.00, NULL, NULL, 'flat', NULL, 'follow_up', 'Masih negosiasi DP', DATE_SUB(NOW(), INTERVAL 4 DAY), DATE_SUB(NOW(), INTERVAL 3 DAY)),
(25, 4, 5, 6, NULL, 30000000.00, NULL, NULL, 'flat', NULL, 'rejected', 'Ditolak karena dokumen belum siap', DATE_SUB(NOW(), INTERVAL 10 DAY), DATE_SUB(NOW(), INTERVAL 9 DAY));

-- Sales Follow Ups
INSERT INTO sales_follow_ups (id, sales_id, customer_id, purchase_request_id, follow_up_date, status, notes) VALUES
(1, 2, 3, 1, CURDATE(), 'follow_up', 'Follow up berkas leasing'),
(2, 2, 4, 2, DATE_ADD(CURDATE(), INTERVAL 1 DAY), 'belum_dihubungi', 'Hubungi besok pagi');

-- Transactions (matching completed purchase requests)
INSERT INTO transactions (purchase_request_id, user_id, sales_id, vehicle_id, transaction_number, transaction_date, total_price, payment_method, status, notes, created_at, updated_at)
SELECT pr.id, pr.user_id, pr.sales_id, pr.vehicle_id,
       CONCAT('TRX-', DATE_FORMAT(pr.updated_at, '%Y%m%d'), '-', LPAD(pr.id, 3, '0')),
       DATE(pr.updated_at), v.price, 'credit', 'completed', 'Transaksi penjualan selesai', pr.updated_at, pr.updated_at
FROM purchase_requests pr
JOIN vehicles v ON pr.vehicle_id = v.id
WHERE pr.status = 'completed';

-- Activity Logs (status completed timestamps + demo logs)
INSERT INTO activity_logs (user_id, action, table_name, record_id, description, created_at) VALUES
(1, 'login', 'users', 1, 'Admin logged in', DATE_SUB(NOW(), INTERVAL 2 DAY)),
(1, 'create', 'vehicles', 1, 'Created Toyota Fortuner 2.4 VRZ', DATE_SUB(NOW(), INTERVAL 30 DAY));

INSERT INTO activity_logs (user_id, action, table_name, record_id, description, created_at)
SELECT pr.sales_id, 'update_status', 'purchase_requests', pr.id, CONCAT('Status changed to completed (Seed PR #', pr.id, ')'), pr.updated_at
FROM purchase_requests pr
WHERE pr.status = 'completed';

-- Credit Simulations (Two-way threads)
INSERT INTO credit_simulations (id, vehicle_id, user_id, sales_id, parent_id, thread_code, pengirim_role, jenis_bunga, credit_package_id, harga_otr, dp, plafon, tenor, bunga_per_tahun, cicilan_awal, cicilan_akhir, total_bunga, total_bayar, catatan, status, created_at, updated_at) VALUES
(1, 1, 3, 2, NULL, 'SIM-202611-0001', 'user', 'flat', NULL, 198750000.00, 50000000.00, 148750000.00, 36, 4.20, 4654236.11, 4654236.11, 18742500.00, 167492500.00, 'Halo Pak Ahmad, mohon dicek apakah simulasi DP 50jt tenor 3 tahun untuk Fortuner bisa diproses dengan bunga flat ini?', 'terkirim', DATE_SUB(NOW(), INTERVAL 2 DAY), DATE_SUB(NOW(), INTERVAL 2 DAY)),
(2, 3, 3, 2, NULL, 'SIM-202611-0002', 'user', 'anuitas', NULL, 194200000.00, 60000000.00, 134200000.00, 24, 4.50, 5857211.77, 5857211.77, 6373082.48, 140573082.48, 'Saya tertarik dengan unit HR-V ini dengan estimasi DP 60jt tenor 2 tahun skema anuitas. Apakah ada penawaran bunga lebih hemat?', 'dilihat', DATE_SUB(NOW(), INTERVAL 1 DAY), DATE_SUB(NOW(), INTERVAL 1 DAY)),
(3, 3, 3, 2, 2, 'SIM-202611-0002', 'sales', 'anuitas', NULL, 194200000.00, 65000000.00, 129200000.00, 24, 3.80, 5599723.16, 5599723.16, 5193355.84, 134393355.84, 'Halo Pak Budi, kami ada promo paket bunga spesial 3,8% jika DP dinaikkan ke 65 juta. Silakan disetujui jika cocok.', 'terkirim', DATE_SUB(NOW(), INTERVAL 12 HOUR), DATE_SUB(NOW(), INTERVAL 12 HOUR));

-- Sales Attendance (2 months of weekday attendance for 3 sales)
INSERT INTO sales_attendance (sales_id, tanggal, jam_masuk, jam_pulang, status, keterangan)
SELECT s.id AS sales_id,
       d.tgl AS tanggal,
       CASE
           WHEN (s.id = 2 AND MOD(DAY(d.tgl), 12) = 0) OR (s.id = 5 AND MOD(DAY(d.tgl), 9) = 0) OR (s.id = 6 AND MOD(DAY(d.tgl), 7) = 0) THEN '09:20:00'
           WHEN (s.id = 5 AND MOD(DAY(d.tgl), 11) = 0) OR (s.id = 6 AND MOD(DAY(d.tgl), 10) = 0) OR (s.id = 6 AND MOD(DAY(d.tgl), 13) = 0) THEN NULL
           ELSE '08:35:00'
       END AS jam_masuk,
       CASE
           WHEN (s.id = 5 AND MOD(DAY(d.tgl), 11) = 0) OR (s.id = 6 AND MOD(DAY(d.tgl), 10) = 0) OR (s.id = 6 AND MOD(DAY(d.tgl), 13) = 0) THEN NULL
           ELSE '17:05:00'
       END AS jam_pulang,
       CASE
           WHEN s.id = 2 AND MOD(DAY(d.tgl), 12) = 0 THEN 'terlambat'
           WHEN s.id = 5 AND MOD(DAY(d.tgl), 9) = 0 THEN 'terlambat'
           WHEN s.id = 5 AND MOD(DAY(d.tgl), 11) = 0 THEN 'izin'
           WHEN s.id = 6 AND MOD(DAY(d.tgl), 7) = 0 THEN 'terlambat'
           WHEN s.id = 6 AND MOD(DAY(d.tgl), 10) = 0 THEN 'sakit'
           WHEN s.id = 6 AND MOD(DAY(d.tgl), 13) = 0 THEN 'alpha'
           ELSE 'hadir'
       END AS status,
       CASE
           WHEN s.id = 5 AND MOD(DAY(d.tgl), 11) = 0 THEN 'Izin keperluan keluarga'
           WHEN s.id = 6 AND MOD(DAY(d.tgl), 10) = 0 THEN 'Sakit dengan surat dokter'
           WHEN s.id = 6 AND MOD(DAY(d.tgl), 13) = 0 THEN 'Tidak hadir tanpa keterangan'
           ELSE NULL
       END AS keterangan
FROM (
    SELECT DATE_SUB(CURDATE(), INTERVAL seq.n DAY) AS tgl
    FROM (
        SELECT a.i + b.i * 10 AS n
        FROM (SELECT 0 i UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9) a
        CROSS JOIN (SELECT 0 i UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6) b
    ) seq
    WHERE seq.n BETWEEN 1 AND 60
      AND WEEKDAY(DATE_SUB(CURDATE(), INTERVAL seq.n DAY)) < 5
) d
CROSS JOIN (SELECT id FROM users WHERE id IN (2, 5, 6)) s;

-- Sales Reviews (10 customer reviews with varied ratings)
INSERT INTO sales_reviews (purchase_request_id, user_id, sales_id, rating, komentar, status, created_at) VALUES
(4, 3, 2, 5, 'Pelayanan sangat ramah, proses kredit cepat dan transparan.', 'tampil', DATE_SUB(NOW(), INTERVAL 4 DAY)),
(5, 4, 2, 4, 'Respon cepat dan informatif, terima kasih.', 'tampil', DATE_SUB(NOW(), INTERVAL 10 DAY)),
(6, 3, 2, 5, 'Sangat puas dengan penjelasan skema cicilan dan promo yang diberikan.', 'tampil', DATE_SUB(NOW(), INTERVAL 15 DAY)),
(7, 4, 2, 4, 'Profesional dan sabar menjawab semua pertanyaan kami.', 'tampil', DATE_SUB(NOW(), INTERVAL 20 DAY)),
(13, 4, 5, 5, 'Unit sesuai deskripsi, sales sangat membantu dari awal sampai serah terima.', 'tampil', DATE_SUB(NOW(), INTERVAL 6 DAY)),
(14, 3, 5, 4, 'Komunikasi lancar via WhatsApp dan showroom bersih.', 'tampil', DATE_SUB(NOW(), INTERVAL 17 DAY)),
(15, 4, 5, 3, 'Cukup baik, meski proses administrasi agak lama.', 'tampil', DATE_SUB(NOW(), INTERVAL 24 DAY)),
(16, 3, 5, 5, 'Rekomendasi terbaik, mobil langsung siap jalan.', 'tampil', DATE_SUB(NOW(), INTERVAL 28 DAY)),
(19, 4, 6, 2, 'Kurang tepat waktu saat janji temu, namun unit bagus.', 'tampil', DATE_SUB(NOW(), INTERVAL 12 DAY)),
(20, 3, 6, 5, 'Mantap! Proses cepat tanpa ribet.', 'tampil', DATE_SUB(NOW(), INTERVAL 19 DAY));

SET FOREIGN_KEY_CHECKS = 1;
