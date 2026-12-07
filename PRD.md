# PROMPT ANTIGRAVITY — GARASIGO: SISTEM INFORMASI PENJUALAN & LAYANAN DEALER MOBIL CAMPURAN

## 0. INSTRUKSI UTAMA

Buat dan kembangkan sebuah website **GarasiGo — Sistem Informasi Penjualan dan Layanan Dealer Mobil Campuran (multi-merek, baru dan bekas)** yang benar-benar dapat dijalankan secara lokal.

Aplikasi bukan mockup, bukan sekadar desain frontend, dan bukan kumpulan halaman statis. Seluruh fitur utama harus memiliki alur frontend, backend PHP, validasi, autentikasi, otorisasi, dan penyimpanan data yang benar-benar berfungsi.

Gunakan spesifikasi PRD dan Design System **Precision Velocity** di bawah ini sebagai sumber utama implementasi.

### Identitas proyek: GarasiGo

- Nama brand/website: **GarasiGo**. Tulis persis "GarasiGo" (G dan G kapital) di navbar, title, footer, email, dan seluruh teks.
- Jenis bisnis: dealer mobil campuran. Menjual banyak merek sekaligus (misalnya Toyota, Honda, Daihatsu, Suzuki, Mitsubishi, Hyundai, Wuling, BMW, Mercedes-Benz), baik unit baru maupun bekas.
- Bukan website satu merek. Jangan menampilkan branding, warna, logo, atau teks merek tertentu sebagai identitas situs.
- Logo: wordmark teks "GarasiGo" dan/atau inline SVG buatan sendiri (tanpa file logo pihak ketiga).
- Konfigurasi default: APP_NAME=GarasiGo, DB_DATABASE=garasigo.
- Tagline hero (boleh disesuaikan): "Temukan mobil impianmu, langsung go."
- Untuk unit bekas, tampilkan badge "Terverifikasi GarasiGo" (hasil inspeksi) sesuai data di database, bukan hardcoded.

### Aturan paling penting

- Gunakan **HTML5, CSS3, PHP 8.2+, dan Vanilla JavaScript**.
- Jangan gunakan framework backend.
- Jangan gunakan framework frontend.
- Jangan gunakan library UI/CSS siap pakai.
- Jangan gunakan JavaScript framework.
- Jangan gunakan Node.js sebagai backend.
- Jangan gunakan Laravel.
- Jangan gunakan Bootstrap.
- Jangan gunakan Tailwind CSS.
- Jangan gunakan React, Vue, Angular, Next.js, Nuxt, jQuery, Alpine.js, Livewire, Inertia, atau framework/library sejenis.
- Jangan gunakan Chart.js; buat grafik dengan **HTML/CSS/Vanilla JavaScript/SVG** bila grafik diperlukan.
- Database boleh menggunakan **MySQL/MariaDB** sebagai database server dan PHP dapat mengaksesnya menggunakan **PDO**. MySQL/MariaDB adalah teknologi database, bukan bahasa pemrograman frontend/backend yang menggantikan HTML/CSS/PHP/JS.
- Jangan menggunakan data hardcoded sebagai pengganti database untuk data utama sistem.
- Jangan hanya membuat tampilan. Implementasikan proses CRUD dan business logic sebenarnya.

Jika project sudah tersedia, periksa dan pertahankan struktur/fungsi yang masih relevan. Jangan menghapus file existing tanpa alasan teknis yang jelas.

Jika project belum tersedia, buat struktur project PHP native yang rapi sesuai spesifikasi ini.

---

# 1. TUJUAN SISTEM

Bangun aplikasi web untuk mengelola proses:

- Penjualan kendaraan multi-merek (baru dan bekas)
- Manajemen merek (brand)
- Katalog kendaraan
- Detail kendaraan
- Compare kendaraan
- Simulasi kredit
- Simulasi asuransi
- Booking/pembelian kendaraan
- Trade-in kendaraan
- Booking servis
- Customer management
- Follow-up customer
- Transaksi penjualan
- Manajemen kendaraan
- Manajemen user dan sales
- Manajemen promo
- Manajemen kredit
- Manajemen asuransi
- Dashboard User
- Dashboard Sales
- Dashboard Admin
- Laporan
- Audit aktivitas
- Security dan role-based access

Terdapat 3 role utama:

1. `user`
2. `sales`
3. `admin`

---

# 2. BATASAN TEKNOLOGI

## 2.1 Bahasa yang WAJIB digunakan

Hanya gunakan:

- HTML5
- CSS3
- PHP 8.2+
- Vanilla JavaScript

## 2.2 Database

Gunakan:

- MySQL atau MariaDB
- PDO untuk koneksi PHP ke database
- Prepared statements untuk seluruh query yang menerima input pengguna

Gunakan `.env` atau file konfigurasi lokal yang aman untuk menyimpan:

- DB_HOST
- DB_PORT
- DB_DATABASE
- DB_USERNAME
- DB_PASSWORD
- APP_NAME
- APP_ENV
- APP_URL
- SESSION configuration jika diperlukan

Jangan menyimpan password database langsung di banyak file.

## 2.3 Yang DILARANG

Jangan menggunakan:

- Laravel
- Symfony
- CodeIgniter
- Slim
- React
- Vue
- Angular
- Next.js
- Nuxt
- Svelte
- Node.js sebagai backend
- Express
- Bootstrap
- Tailwind CSS
- Bulma
- Material UI
- jQuery
- Alpine.js
- Livewire
- Inertia
- Chart.js
- Framework/library UI lain yang menggantikan CSS/JS native

Jika membutuhkan icon, prioritaskan:

- inline SVG buatan sendiri
- CSS
- karakter/icon sederhana yang tidak membutuhkan framework

Jangan menambahkan dependency hanya untuk fungsi sederhana yang dapat dibuat dengan PHP, CSS, HTML, atau Vanilla JS.

---

# 3. PRINSIP PENGEMBANGAN

Ikuti prinsip:

1. Modular.
2. Secure by default.
3. Responsive.
4. Reusable.
5. Accessible.
6. Maintainable.
7. Tidak ada duplikasi kode yang tidak perlu.
8. Tidak menaruh seluruh sistem dalam satu file.
9. Pisahkan presentation, business logic, database access, dan utility.
10. Gunakan reusable PHP partial/component sederhana.
11. Gunakan prepared statement.
12. Validasi input di server-side.
13. Gunakan JavaScript hanya sebagai enhancement; validasi penting tetap dilakukan di PHP.
14. Jangan mempercayai ID dari URL tanpa melakukan authorization.
15. Jangan mengekspos password atau data sensitif.
16. Jangan menggunakan `eval`.
17. Jangan menggunakan query SQL dengan string concatenation dari input pengguna.
18. Tangani error dengan aman tanpa membocorkan stack trace ke user.
19. Gunakan session yang aman.
20. Semua perubahan data penting harus dapat ditelusuri.

---

# 4. STRUKTUR PROJECT

Gunakan struktur PHP native yang rapi seperti:

```text
project-root/
│
├── index.php
├── login.php
├── register.php
├── logout.php
├── config.php
├── bootstrap.php
├── .env
├── .env.example
├── .gitignore
│
├── config/
│   ├── app.php
│   ├── database.php
│   └── auth.php
│
├── database/
│   ├── schema.sql
│   ├── seed.sql
│   └── migrations/
│
├── app/
│   ├── Controllers/
│   ├── Models/
│   ├── Services/
│   ├── Repositories/
│   ├── Middleware/
│   ├── Validation/
│   └── Helpers/
│
├── includes/
│   ├── auth.php
│   ├── csrf.php
│   ├── header.php
│   ├── navbar.php
│   ├── sidebar.php
│   ├── footer.php
│   ├── alerts.php
│   └── pagination.php
│
├── public/
│   ├── index.php
│   ├── vehicles.php
│   ├── vehicle-detail.php
│   ├── compare.php
│   ├── credit-simulation.php
│   └── insurance-simulation.php
│
├── user/
│   ├── dashboard.php
│   ├── profile.php
│   ├── purchases.php
│   ├── purchase-create.php
│   ├── purchase-detail.php
│   ├── trade-ins.php
│   ├── trade-in-create.php
│   ├── service-bookings.php
│   └── service-booking-create.php
│
├── sales/
│   ├── dashboard.php
│   ├── customers.php
│   ├── customer-detail.php
│   ├── follow-ups.php
│   ├── purchases.php
│   ├── purchase-detail.php
│   ├── trade-ins.php
│   ├── trade-in-detail.php
│   ├── transactions.php
│   └── transaction-create.php
│
├── admin/
│   ├── dashboard.php
│   ├── vehicles/
│   ├── brands/
│   ├── users/
│   ├── sales/
│   ├── promos/
│   ├── credits/
│   ├── insurance/
│   └── reports/
│
├── assets/
│   ├── css/
│   │   ├── variables.css
│   │   ├── reset.css
│   │   ├── base.css
│   │   ├── layout.css
│   │   ├── components.css
│   │   ├── forms.css
│   │   ├── tables.css
│   │   ├── responsive.css
│   │   └── app.css
│   │
│   ├── js/
│   │   ├── app.js
│   │   ├── auth.js
│   │   ├── compare.js
│   │   ├── credit-simulation.js
│   │   ├── insurance.js
│   │   ├── filters.js
│   │   ├── modal.js
│   │   └── dashboard.js
│   │
│   └── images/
│
├── uploads/
│   ├── vehicles/
│   ├── brands/
│   └── trade-ins/
│
└── storage/
    └── logs/
```

Struktur boleh disesuaikan jika project existing memiliki struktur berbeda, tetapi tetap pertahankan pemisahan tanggung jawab.

---

# 5. ROLE DAN HAK AKSES

## 5.1 USER

User dapat:

- Register
- Login
- Logout
- Melihat Home
- Melihat katalog mobil GarasiGo (semua merek)
- Melihat detail kendaraan
- Compare kendaraan
- Simulasi kredit
- Simulasi asuransi
- Mengajukan pembelian
- Booking kendaraan
- Mengajukan trade-in
- Booking servis
- Melihat dashboard
- Melihat profil
- Melihat riwayat pengajuan
- Melihat status transaksi
- Melihat riwayat booking

User hanya boleh melihat dan mengelola data miliknya sendiri.

## 5.2 SALES

Sales dapat:

- Login
- Melihat dashboard Sales
- Melihat customer yang menjadi tanggung jawabnya
- Melihat detail customer
- Mengelola customer
- Membuat follow-up
- Melihat pengajuan pembelian
- Memproses pengajuan pembelian
- Mengelola pengajuan kredit
- Mengelola transaksi penjualan
- Mengelola trade-in

Sales hanya dapat mengelola customer/transaksi yang menjadi tanggung jawabnya, kecuali aturan sistem memberikan hak khusus.

## 5.3 ADMIN

Admin dapat:

- Login
- Melihat dashboard Admin
- CRUD kendaraan
- CRUD user
- CRUD sales
- CRUD promo
- CRUD paket kredit
- CRUD asuransi
- Mengelola tenor
- Mengelola bunga
- Melihat laporan
- Mengelola data sistem

Admin memiliki hak akses terhadap data utama sistem.

---

# 6. DATABASE

Buat database relational dengan foreign key dan index yang sesuai.

## 6.1 users

Kolom minimal:

- id
- name
- email
- password
- role
- phone
- address
- status
- created_at
- updated_at

Role:

- user
- sales
- admin

Tambahkan unique index untuk email.

## 6.1A brands

Tabel baru untuk mendukung dealer multi-merek.

- id
- name
- slug
- logo (nullable; jika kosong tampilkan inisial merek)
- country (nullable)
- status (aktif / nonaktif)
- created_at
- updated_at

Tambahkan unique index untuk name dan slug. Merek nonaktif tidak tampil di filter publik, tetapi data kendaraannya tetap aman. Merek yang masih dipakai kendaraan tidak boleh dihapus permanen (gunakan nonaktifkan atau tolak dengan pesan jelas).

## 6.2 vehicles

Kolom minimal:

- id
- brand_id (foreign key ke brands)
- name (nama lengkap unit, contoh: Toyota Fortuner 2.4 VRZ)
- model
- type (tipe bodi: SUV, MPV, Sedan, Hatchback, Pickup, LCGC, dll.)
- condition (baru / bekas)
- year
- price
- mileage (kilometer; 0 untuk unit baru)
- transmission (manual / automatic / CVT)
- fuel_type (bensin / diesel / hybrid / listrik)
- engine_capacity (cc, nullable untuk kendaraan listrik)
- color
- location (cabang/kota)
- description
- specification
- features
- stock
- status
- image
- created_at
- updated_at

Catatan: unit bekas umumnya stock 1; unit baru boleh lebih dari 1. Tambahkan index pada brand_id, condition, type, year, price, dan status untuk mendukung filter katalog.

## 6.3 vehicle_images

- id
- vehicle_id
- image
- sort_order
- created_at
- updated_at

## 6.4 promos

- id
- vehicle_id
- name
- description
- discount
- start_date
- end_date
- status
- created_at
- updated_at

## 6.5 credit_packages

- id
- name
- vehicle_condition (baru / bekas / semua; bunga unit bekas boleh berbeda dari unit baru)
- tenor
- interest_rate
- description
- status
- created_at
- updated_at

## 6.6 insurance_products

- id
- name
- type
- price
- description
- status
- created_at
- updated_at

## 6.7 purchase_requests

- id
- user_id
- vehicle_id
- sales_id
- credit_package_id
- dp
- tenor
- interest_rate
- monthly_installment
- status
- notes
- created_at
- updated_at

## 6.8 trade_ins

- id
- user_id
- sales_id
- vehicle_name
- brand
- model
- year
- condition
- estimated_price
- image
- status
- notes
- created_at
- updated_at

## 6.9 service_bookings

- id
- user_id
- vehicle_id (nullable; diisi jika unit dibeli di GarasiGo)
- vehicle_brand (nullable; input manual untuk mobil non-GarasiGo)
- vehicle_model (nullable)
- license_plate (nullable)
- service_type
- service_date
- notes
- status
- created_at
- updated_at

## 6.10 sales_follow_ups

- id
- sales_id
- customer_id
- purchase_request_id
- follow_up_date
- status
- notes
- created_at
- updated_at

## 6.11 transactions

- id
- purchase_request_id
- user_id
- sales_id
- vehicle_id
- transaction_number
- transaction_date
- total_price
- payment_method
- status
- notes
- created_at
- updated_at

## 6.12 activity_logs

Jika memungkinkan dan relevan, gunakan:

- id
- user_id
- action
- table_name
- record_id
- description
- ip_address
- user_agent
- created_at

Tambahkan tabel pendukung jika dibutuhkan untuk implementasi yang lebih baik, tetapi jangan mengurangi tabel inti yang ditentukan di atas.

---

# 7. RELATIONSHIP DATA

Implementasikan relationship secara konsisten.

Contoh:

- User memiliki banyak purchase requests.
- User memiliki banyak trade-ins.
- User memiliki banyak service bookings.
- User dapat memiliki banyak transactions.
- Sales memiliki banyak customer/purchase request yang ditugaskan.
- Brand memiliki banyak vehicles.
- Vehicle memiliki banyak images.
- Vehicle memiliki banyak promos.
- Vehicle memiliki banyak purchase requests.
- Vehicle dapat memiliki banyak service bookings.
- Credit package digunakan oleh purchase request.
- Purchase request dapat menghasilkan transaction.
- Purchase request dapat memiliki follow-up.
- Activity log terkait dengan user dan record tertentu.

Pastikan foreign key tidak menghasilkan orphan records.

---

# 8. AUTHENTICATION

Implementasikan authentication menggunakan PHP native.

Wajib:

- `session_start()`
- `password_hash()`
- `password_verify()`
- Regenerasi session ID setelah login
- Logout yang benar
- Session timeout bila diperlukan
- Proteksi session cookie
- Validasi login server-side

Halaman:

```text
/register
/login
/logout
```

Setelah login:

```text
user  -> /user/dashboard.php
sales -> /sales/dashboard.php
admin -> /admin/dashboard.php
```

Jangan biarkan:

- User mengakses Sales/Admin.
- Sales mengakses Admin.
- User melihat data user lain.
- Sales mengakses data Sales lain tanpa izin.
- Guest mengakses halaman protected.

Gunakan middleware/helper seperti:

```php
require_login();
require_role('admin');
require_role('sales');
require_any_role(['admin', 'sales']);
```

---

# 9. PUBLIC WEBSITE

## 9.1 HOME

Buat:

- Navbar
- Hero section
- Brand quick select (pilih merek dari tabel brands)
- Highlight kendaraan pilihan dari berbagai merek
- Pilihan cepat Mobil Baru / Mobil Bekas
- Kendaraan terbaru
- Promo
- Trust/verification section
- CTA
- Footer

Hero harus menggunakan visual premium automotive dengan layout modern dan tidak terlihat seperti template admin.

## 9.2 KATALOG

Fitur:

- Daftar kendaraan
- Search
- Filter merek
- Filter kondisi (baru / bekas)
- Filter tipe (bodi)
- Filter transmisi
- Filter bahan bakar
- Filter tahun
- Filter harga minimum
- Filter harga maksimum
- Filter status
- Sorting
- Pagination

Vehicle card minimal:

- Foto
- Merek
- Nama
- Model
- Tahun
- Kondisi (badge Baru / Bekas)
- Harga
- Status
- Kilometer
- Transmisi
- Bahan bakar
- Spesifikasi ringkas
- Lokasi jika tersedia
- Verification badge
- Tombol Detail
- Tombol Compare
- Favorite/save action jika diimplementasikan

## 9.3 DETAIL KENDARAAN

Tampilkan:

- Gallery foto
- Merek
- Nama
- Model
- Tahun
- Kondisi
- Kilometer
- Transmisi
- Bahan bakar
- Kapasitas mesin
- Warna
- Lokasi
- Harga
- Spesifikasi
- Fitur
- Deskripsi
- Status
- Promo
- Availability
- Tombol Simulasi Kredit
- Tombol Simulasi Asuransi
- Tombol Booking/Pembelian
- Tombol Compare

Jika kendaraan tidak tersedia:

- tombol booking/pembelian dinonaktifkan
- tampilkan status yang jelas

---

# 10. COMPARE KENDARAAN

User dapat memilih beberapa kendaraan.

Perbandingan harus dapat dilakukan lintas merek dan lintas kondisi (misalnya membandingkan unit baru satu merek dengan unit bekas merek lain).

Tampilkan perbandingan:

- Merek
- Nama
- Model
- Tahun
- Kondisi
- Kilometer
- Transmisi
- Bahan bakar
- Harga
- Tipe
- Spesifikasi
- Fitur
- Status

Gunakan Vanilla JavaScript.

Boleh menggunakan:

- `localStorage`
- URL query parameter
- session

Jangan menggunakan library compare pihak ketiga.

Compare harus:

- mudah dipahami
- responsive
- dapat menghapus kendaraan
- memberikan feedback ketika kendaraan ditambahkan
- mencegah duplikasi kendaraan

---

# 11. SIMULASI KREDIT

Buat:

```text
/credit-simulation.php
```

Input:

- Harga kendaraan (OTR)
- DP (nominal atau persentase cepat 20%, 30%, 40%, 50%)
- Tenor (bulan: 12, 24, 36, 48, 60)
- Bunga (% per tahun)
- Jenis Bunga (skema pembiayaan):
  1. **Flat**: Bunga dihitung rata dari pokok pinjaman awal tiap bulan.
  2. **Efektif (Anuitas)**: Bunga dihitung dari sisa pokok pinjaman setiap periode bulanan dengan total cicilan bulanan yang tetap (seperti kredit kepemilikan mobil perbankan pada umumnya).

### Formula Perhitungan:

1. **Skema Flat**:
   - `pokok = harga - DP`
   - `total_bunga = pokok * (bunga_per_tahun / 100) * (tenor / 12)`
   - `total_bayar = pokok + total_bunga`
   - `cicilan_per_bulan = total_bayar / tenor`

2. **Skema Efektif (Anuitas)**:
   - `pokok = harga - DP`
   - `bunga_bulanan = (bunga_per_tahun / 100) / 12`
   - Jika `bunga_per_tahun == 0`:
     - `cicilan_per_bulan = pokok / tenor`
     - `total_bayar = pokok`
     - `total_bunga = 0`
   - Jika `bunga_per_tahun > 0`:
     - `cicilan_per_bulan = pokok * bunga_bulanan * ((1 + bunga_bulanan)^tenor) / (((1 + bunga_bulanan)^tenor) - 1)`
     - `total_bayar = cicilan_per_bulan * tenor`
     - `total_bunga = total_bayar - pokok`

### Pilihan Paket Pembiayaan & Kustomisasi Manual:
- Dropdown paket leasing rekanan menyajikan paket berpasangan (Flat lalu Anuitas) dengan format label `[Nama Paket] (Tenor [T] Bulan · Bunga [B]% Flat)` dan `[Nama Paket] (Tenor [T] Bulan · Bunga [B]% Anuitas)`.
- Opsi "Kustomisasi Manual (Input Tenor & Bunga Sendiri)" menampilkan pilihan jenis bunga (Flat atau Anuitas) sebelum input tenor dan suku bunga.
- Pilihan paket leasing atau kustomisasi manual otomatis mengaktifkan formula dan jenis bunga terkait.

### Rincian Angsuran (Tabel Amortisasi) Bulanan:
- Khusus skema Anuitas, sediakan tabel amortisasi bulanan interaktif yang dapat dibuka/tutup (collapsible):
  - Nomor Bulan (1 .. tenor)
  - Sisa Pokok Awal
  - Porsi Bunga (`sisa_pokok * bunga_bulanan`) beserta persentase bunga terhadap cicilan bulan tersebut (`(porsi_bunga / cicilan) * 100%`) sehingga terlihat porsi bunga mengecil setiap bulan
  - Porsi Pokok (`cicilan - porsi_bunga`)
  - Total Cicilan Bulanan
  - Sisa Pokok Akhir (`sisa_pokok_awal - porsi_pokok`, bulan terakhir konvergen ke 0)

### Ringkasan & Komposisi Pembayaran:
- Tampilkan ringkasan total bunga dan total pembayaran berdampingan untuk kedua skema (Flat vs Anuitas).
- Sediakan visualisasi persentase porsi pokok vs bunga terhadap total pembayaran (`Pokok XX% · Bunga YY%`) menggunakan bar proporsional berbasis pure CSS (tanpa library chart eksternal).
- Simpan snapshot lengkap (`jenis_bunga`, `monthly_installment`, `total_interest`, `total_payment`, `interest_percentage`, `principal_percentage`) ke `purchase_requests` saat pesanan diajukan.

Gunakan Vanilla JavaScript untuk kalkulasi realtime di frontend.

Validasi:

- Harga > 0
- DP >= 0
- DP tidak boleh lebih besar dari harga
- Tenor valid (> 0)
- Bunga >= 0
- Jenis bunga wajib salah satu dari `flat` atau `anuitas`

Gunakan formula yang jelas dan tampilkan keterangan bahwa hasil merupakan estimasi.

Jika paket kredit dipilih, gunakan data paket dari database.

Server-side PHP harus dapat menghitung ulang kedua skema bunga (flat dan anuitas) ketika data digunakan untuk purchase request, dan menyimpan snapshot `jenis_bunga` pada tabel `purchase_requests`.

---

# 12. SIMULASI ASURANSI

Buat halaman simulasi asuransi.

User dapat memilih:

- Kendaraan
- Jenis perlindungan
- Produk asuransi

Tampilkan:

- Nama produk
- Jenis perlindungan
- Harga/estimasi biaya
- Deskripsi
- Ringkasan pilihan

Data produk berasal dari database.

---

# 13. BOOKING / PEMBELIAN

User dapat mengajukan pembelian.

Form:

- Kendaraan
- Data user
- DP
- Paket kredit
- Tenor
- Catatan

Status:

```text
Diajukan
↓
Diproses
↓
Follow-Up
↓
Menunggu Pembayaran
↓
Selesai
```

Jika ditolak:

```text
Diajukan
↓
Diproses
↓
Ditolak
```

Sales dapat memproses status tersebut.

Semua perubahan status penting harus dicatat pada activity log.

---

# 14. TRADE-IN

User dapat mengajukan kendaraan lama.

Trade-in menerima semua merek. Pilihan merek diambil dari tabel brands, dengan opsi "Lainnya" untuk input manual.

Form:

- Merk
- Model
- Tahun
- Kondisi
- Estimasi harga
- Foto
- Catatan

Status:

```text
Diajukan
↓
Pemeriksaan
↓
Penilaian
↓
Disetujui / Ditolak
↓
Selesai
```

Sales dapat memproses trade-in.

Validasi:

- Tahun valid
- Harga numerik
- File gambar aman
- Ukuran file dibatasi
- MIME type divalidasi
- Nama file tidak dipercaya secara langsung

---

# 15. BOOKING SERVIS

User dapat melakukan booking servis.

Servis melayani berbagai merek.

Input:

- Kendaraan (pilih unit yang dibeli di GarasiGo, atau isi manual merek, model, dan plat nomor untuk mobil lain)
- Jenis servis
- Tanggal servis
- Catatan

Status minimal:

- Diajukan
- Dikonfirmasi
- Selesai
- Dibatalkan

Tampilkan status pada dashboard User.

Validasi:

- Kendaraan harus milik user jika kendaraan tersebut adalah kendaraan user.
- Tanggal harus valid.
- Jangan menerima tanggal yang tidak diperbolehkan sesuai aturan sistem.

---

# 16. USER DASHBOARD

Dashboard User menampilkan:

- Total pengajuan pembelian
- Pengajuan kredit
- Trade-in
- Booking servis
- Status terbaru
- Riwayat transaksi

Tambahkan:

- Quick actions
- Recent activities
- Status cards
- Empty state
- Notification/alert state

User hanya melihat datanya sendiri.

---

# 17. SALES DASHBOARD

Tampilkan:

- Total customer
- Pengajuan baru
- Pengajuan diproses
- Transaksi selesai
- Trade-in
- Booking servis

Tambahkan grafik menggunakan **SVG/HTML/CSS/Vanilla JS**, bukan Chart.js.

Sales dapat melihat:

- Customer
- Pengajuan pembelian
- Follow-up
- Transaksi
- Trade-in

Gunakan data database yang aktual.

---

# 18. CUSTOMER MANAGEMENT

Sales dapat:

- Melihat customer
- Search customer
- Filter customer
- Melihat detail customer
- Melihat riwayat pengajuan
- Melihat transaksi
- Melihat trade-in
- Menambahkan catatan

Jangan izinkan Sales mengakses customer yang bukan tanggung jawabnya tanpa authorization.

---

# 19. FOLLOW-UP CUSTOMER

Sales dapat mencatat:

- Tanggal follow-up
- Status
- Catatan

Status:

- Belum Dihubungi
- Sudah Dihubungi
- Follow-Up
- Berminat
- Tidak Berminat
- Selesai

Tampilkan:

- Timeline/riwayat follow-up
- Sales yang melakukan follow-up
- Tanggal
- Status
- Catatan

---

# 20. TRANSAKSI PENJUALAN

Sales dapat memproses purchase request menjadi transaksi.

Tampilkan:

- Nomor transaksi
- Customer
- Kendaraan
- Sales
- Harga
- DP
- Total
- Metode pembayaran
- Status
- Tanggal transaksi

Transaction number harus unik.

Gunakan transaction/database transaction ketika mengubah purchase request menjadi transaction agar data tetap konsisten.

---

# 21. ADMIN DASHBOARD

Tampilkan:

- Total kendaraan
- Total User
- Total Sales
- Total customer
- Total transaksi
- Total pengajuan
- Total kendaraan tersedia
- Total merek

Grafik:

- Penjualan
- Pengajuan
- Kendaraan
- Kendaraan per merek
- Komposisi unit baru vs bekas

Grafik harus dibuat dengan:

- SVG
- HTML
- CSS
- Vanilla JavaScript

Jangan menggunakan Chart.js.

---

# 22. CRUD KENDARAAN

Admin dapat:

- Create
- Read
- Update
- Delete

Data:

- Merek (dropdown dari tabel brands)
- Nama
- Model
- Tipe
- Kondisi (baru / bekas)
- Tahun
- Harga
- Kilometer
- Transmisi
- Bahan bakar
- Kapasitas mesin
- Warna
- Lokasi
- Deskripsi
- Spesifikasi
- Fitur
- Stock
- Status
- Foto

Gunakan validasi.

Upload gambar harus:

- whitelist extension
- validasi MIME type
- batasi ukuran
- generate nama file server-side
- cegah executable upload
- simpan di folder upload yang aman
- jangan percaya nama file dari client

Jika memungkinkan, gunakan image processing native/server capability tanpa menambah library eksternal.

---

# 22A. CRUD MEREK

Admin dapat:

- Create
- Read
- Update
- Nonaktifkan/Delete (dengan aturan relasi)

Data:

- Nama merek
- Slug (otomatis dari nama, unik)
- Logo (opsional, upload aman sesuai aturan upload)
- Negara asal (opsional)
- Status

Aturan:

- Nama dan slug unik.
- Merek yang masih memiliki kendaraan tidak boleh dihapus permanen.
- Perubahan merek dicatat di activity log.
- Seed awal minimal 8 merek.

---

# 23. CRUD USER DAN SALES

Admin dapat:

- Melihat User
- Tambah User
- Edit User
- Hapus User
- Melihat Sales
- Tambah Sales
- Edit Sales
- Hapus Sales

Password:

- tidak boleh disimpan plaintext
- gunakan `password_hash()`
- gunakan `password_verify()`

Jangan tampilkan password pada halaman admin.

---

# 24. CRUD PROMO

Admin dapat mengatur:

- Nama promo
- Kendaraan
- Deskripsi
- Diskon
- Tanggal mulai
- Tanggal selesai
- Status

Validasi tanggal dan nilai diskon.

Promo aktif hanya jika:

- status aktif
- tanggal mulai <= hari ini
- tanggal selesai >= hari ini

---

# 25. CRUD KREDIT DAN ASURANSI

## Kredit

Admin mengatur:

- Nama paket
- Tenor
- Bunga
- Deskripsi
- Status

## Asuransi

Admin mengatur:

- Nama produk
- Jenis perlindungan
- Harga
- Deskripsi
- Status

---

# 26. LAPORAN

Buat halaman laporan Admin.

Minimal:

- Laporan kendaraan
- Laporan customer
- Laporan pengajuan
- Laporan kredit
- Laporan transaksi
- Laporan penjualan per merek

Tambahkan:

- Filter tanggal
- Filter status
- Filter merek
- Search
- Pagination
- Summary/total

Jika export diperlukan, prioritaskan export yang tidak menambah dependency berat.

Boleh menyediakan:

- CSV yang kompatibel dengan Excel
- HTML print view
- Print stylesheet

Jangan menambahkan library PDF/Excel hanya untuk memenuhi fitur jika library tersebut bertentangan dengan batasan teknologi.

---

# 27. AUDIT LOG

Catat aktivitas penting:

- Login
- Logout
- Tambah kendaraan
- Edit kendaraan
- Hapus kendaraan
- Tambah user
- Edit user
- Perubahan status pengajuan
- Perubahan trade-in
- Perubahan transaksi
- Perubahan promo
- Perubahan paket kredit
- Perubahan asuransi

Data minimal:

- user_id
- action
- table_name
- record_id
- description
- IP
- user agent
- timestamp

---

# 28. DESIGN SYSTEM — PRECISION VELOCITY

Gunakan Design System bernama:

**Precision Velocity**

Tujuan visual:

> Modern, high-trust digital automotive marketplace yang terasa premium, presisi, cepat, terpercaya, dan profesional.

Karakter visual:

- Corporate Modern
- Crisp minimalist
- Automotive premium
- High trust
- Clean
- Technical
- Conversion-oriented tanpa terlihat agresif

Jangan membuat UI yang terlihat seperti template Bootstrap.

---

# 29. COLOR SYSTEM

Gunakan CSS variables.

```css
:root {
    --primary: #0D57E4;
    --primary-dark: #0041B4;
    --secondary: #0F172A;
    --tertiary: #38BDF8;

    --neutral: #64748B;

    --white: #FFFFFF;
    --surface: #F8FAFC;
    --surface-low: #F1F5F9;
    --surface-blue: #E5EEFF;

    --border: #E2E8F0;
    --border-strong: #CBD5E1;

    --text: #0F172A;
    --text-muted: #64748B;

    --success: #16A34A;
    --warning: #D97706;
    --danger: #DC2626;

    --radius-sm: 4px;
    --radius: 8px;
    --radius-md: 12px;
    --radius-lg: 16px;
    --radius-xl: 24px;
    --radius-pill: 9999px;
}
```

Gunakan warna secara konsisten.

Primary blue:

`#0D57E4`

Deep slate:

`#0F172A`

Sky cyan:

`#38BDF8`

Neutral:

`#64748B`

---

# 30. TYPOGRAPHY

Gunakan:

**Plus Jakarta Sans**

Jika external font tidak tersedia atau tidak diinginkan, gunakan fallback:

```css
font-family:
    "Plus Jakarta Sans",
    Inter,
    Arial,
    sans-serif;
```

Hierarchy:

## Hero

- Desktop: 56px / 64px
- Weight: 800
- Letter spacing: -0.025em

Mobile:

- 36px / 42px
- Weight: 800

## Headline XL

- 32px / 40px
- Weight 700

Mobile:

- 26px / 34px

## Headline LG

- 24px / 32px
- Weight 700

## Headline MD

- 20px / 28px
- Weight 600

## Headline SM

- 16px / 24px
- Weight 600

## Body LG

- 18px / 28px

## Body MD

- 15px / 24px

## Body SM

- 13px / 20px

## Label

- 14px / 20px
- Weight 600

## Small label

- 12px / 16px
- Weight 600

## Price

- 20px / 26px
- Weight 700
- Primary blue

---

# 31. SPACING

Gunakan baseline 4px.

Gutter:

- Desktop: 24px
- Mobile: 16px

Maximum content width:

`1280px`

Spacing:

```text
4px
8px
16px
24px
40px
64px
```

Jaga vertical rhythm agar halaman tidak terlalu padat.

---

# 32. RESPONSIVE GRID

## Desktop — 1024px+

- 12 columns
- 24px gutters
- max width 1280px

## Tablet — 768px–1023px

- 8 columns
- 20px gutters
- vehicle grid 2–3 columns sesuai ruang

## Mobile — 320px–767px

- 4 columns
- 16px gutters
- vehicle grid 1 column
- search/filter dock menjadi vertical/drawer/sticky control

Pastikan tidak ada:

- horizontal overflow
- tabel rusak
- button terpotong
- text overflow yang tidak terkendali

---

# 33. ELEVATION

## Level 0

Canvas:

`#F8FAFC`

## Level 1

Card:

```css
box-shadow:
    0 1px 3px rgba(15, 23, 42, 0.04),
    0 1px 2px rgba(15, 23, 42, 0.02);
```

Border:

`1px solid #E2E8F0`

## Level 2

Floating/filter/hover:

```css
box-shadow:
    0 12px 28px -4px rgba(13, 87, 228, 0.08),
    0 4px 12px -2px rgba(15, 23, 42, 0.03);
```

## Level 3

Modal:

```css
box-shadow:
    0 24px 48px -12px rgba(15, 23, 42, 0.16);
```

Gunakan shadow secara halus. Hindari shadow berat.

---

# 34. RADIUS

Gunakan:

- 4px untuk elemen kecil
- 8px untuk input/button
- 12px untuk component
- 16px untuk vehicle card/panel
- 24px untuk hero/banner besar
- 9999px untuk pill

---

# 35. BUTTON SYSTEM

## Primary

- background `#0D57E4`
- text white
- radius 8px
- padding 12px 24px
- hover `#0041B4`
- transition halus

## Secondary

- background transparent
- border 1.5px solid `#E2E8F0`
- text `#0F172A`
- hover background `#F8FAFC`

## Icon Button

- 40px × 40px
- circular
- white/frosted background
- subtle shadow

Button harus memiliki:

- hover
- focus
- active
- disabled
- loading state jika diperlukan

---

# 36. VEHICLE CARD

Vehicle card:

- vertical layout
- radius 16px
- border 1px
- white background
- image ratio 16:10
- favorite icon di kanan atas
- badge kondisi (Baru / Bekas) di kiri atas foto
- merek + nama unit/tahun
- price biru
- specification ribbon
- mileage
- transmission
- engine
- location
- verification pill
- CTA

Contoh struktur visual:

```text
┌──────────────────────────────┐
│                              │
│       VEHICLE IMAGE          │
│                         ♡    │
│                              │
├──────────────────────────────┤
│ Toyota Fortuner 2.4 VRZ      │
│ 2025                          │
│                              │
│ Rp 535.000.000               │
│                              │
│ 12.000 km · Auto · Diesel    │
│                              │
│ Jakarta              Verified│
│                              │
│ [View Detail] [Compare]      │
└──────────────────────────────┘
```

---

# 37. SEARCH & FILTER DOCK

Buat search/filter console yang terasa seperti floating automotive marketplace control.

Elemen:

- Search Cars
- Brand
- Condition (Baru / Bekas)
- Body Type
- Price Range
- Year
- Status
- Search CTA

Desktop:

- inline
- floating
- elevated

Mobile:

- vertical
- collapsible/drawer
- mudah digunakan dengan touch

Gunakan chevron SVG/CSS jika diperlukan.

---

# 38. BADGES DAN CHIPS

Status badge:

- pill
- padding 4px 10px
- background primary dengan opacity rendah
- text primary

Contoh:

- Verified
- New Arrival
- Available
- Sold
- Pending
- Processing
- Completed
- Rejected

Gunakan warna semantic secara konsisten.

---

# 39. BRAND QUICK SELECT

Wajib digunakan di Home dan katalog, datanya dari tabel brands (hanya merek aktif):

- 56px circular white container
- logo/initial
- grayscale default
- active/hover memiliki border primary
- jangan membuat komponen terlalu dekoratif

---

# 40. INPUT DAN FORM

Input:

- background white
- border `#CBD5E1`
- radius 8px
- padding 10px 14px

Focus:

```css
outline: 2px solid #0D57E4;
box-shadow: 0 0 0 4px rgba(56, 189, 248, 0.20);
```

Form harus memiliki:

- label
- helper text bila diperlukan
- error message
- required indicator
- disabled state
- focus state

Jangan mengandalkan placeholder sebagai label.

---

# 41. NAVBAR

Public navbar:

- clean
- white/frosted
- sticky bila sesuai
- logo/brand
- navigation
- CTA
- login/register atau user menu

Gunakan:

- border bottom halus
- backdrop blur bila digunakan
- mobile menu dengan Vanilla JS

---

# 42. SIDEBAR

Untuk dashboard:

- sidebar desktop
- collapsible
- active state biru
- icon + label
- mobile menjadi drawer

Jangan membuat sidebar terlalu gelap jika tidak diperlukan.

Gunakan deep slate untuk anchor section, bukan seluruh UI.

---

# 43. TABLE

Table harus:

- clean
- readable
- responsive
- header jelas
- row hover
- status badge
- action menu/button

Mobile:

- gunakan horizontal scroll terkontrol atau ubah menjadi card list jika lebih cocok.

---

# 44. MODAL

Gunakan Vanilla JS.

Modal harus:

- accessible
- dapat ditutup
- ESC untuk close
- backdrop
- focus yang wajar
- responsive
- tidak menyebabkan body scroll tetap aktif

---

# 45. ALERT / TOAST

Buat reusable:

- success
- error
- warning
- info

Gunakan PHP session flash message untuk response server.

Tambahkan toast JS jika sesuai.

---

# 46. ACCESSIBILITY

Implementasikan:

- semantic HTML
- label form
- keyboard navigation
- visible focus state
- `aria-label` untuk icon button
- modal accessibility
- button bukan `<div>`
- link bukan `<span>`
- warna tidak menjadi satu-satunya penanda status

---

# 47. SECURITY

Wajib implementasikan:

## CSRF

Semua form yang mengubah data harus memiliki CSRF token.

Gunakan helper:

```php
csrf_token();
verify_csrf();
```

## Authentication

Protected pages wajib mengecek session.

## Authorization

Selalu cek role dan ownership.

## Password

Gunakan:

```php
password_hash()
password_verify()
```

## SQL Injection

Gunakan PDO prepared statements.

Jangan:

```php
$sql = "SELECT * FROM users WHERE id = " . $_GET['id'];
```

Gunakan parameter binding.

## XSS

Escape output HTML menggunakan helper yang aman.

Contoh:

```php
e($value);
```

## Mass Assignment

Karena PHP native, jangan menerima seluruh `$_POST` lalu langsung memasukkannya ke database. Whitelist field.

## Upload

Validasi:

- MIME
- extension
- size
- generated filename
- upload error
- storage location

## IDOR

Jangan percaya:

```text
/user/purchase-detail.php?id=123
```

tanpa memastikan purchase tersebut milik user yang sedang login.

## Session

Gunakan:

- secure cookie bila HTTPS
- HttpOnly
- SameSite
- session regeneration
- timeout bila diperlukan

---

# 48. VALIDATION

Server-side validation wajib.

Client-side validation dengan JS hanya sebagai enhancement.

Validasi:

- email
- password
- required fields
- numeric
- date
- status
- role
- ownership
- price
- DP
- interest rate
- tenor
- upload

Error harus ditampilkan dekat field yang bermasalah.

---

# 49. ERROR HANDLING

Development:

- boleh menampilkan detail error secara lokal

Production:

- jangan menampilkan stack trace
- jangan menampilkan password
- jangan menampilkan credentials
- log error ke file

Buat fallback error page:

- 403
- 404
- 419/CSRF jika digunakan
- 500

---

# 50. SEED DATA

Buat data awal agar project langsung dapat dites.

## Admin

Email:

`admin@garasigo.local`

Password:

`password`

## Sales

Email:

`sales@garasigo.local`

Password:

`password`

## User

Email:

`user@garasigo.local`

Password:

`password`

Buat minimal 8 merek (contoh: Toyota, Honda, Daihatsu, Suzuki, Mitsubishi, Hyundai, Wuling, BMW, Mercedes-Benz).

Buat minimal 14 kendaraan dari minimal 6 merek berbeda untuk testing, dengan komposisi:

- Unit baru dan unit bekas (minimal 5 unit bekas dengan kilometer realistis)
- Variasi tipe bodi: MPV, SUV, Hatchback, Sedan, Pickup
- Variasi transmisi dan bahan bakar (bensin, diesel, hybrid/listrik)
- Rentang harga dari LCGC/entry level sampai premium
- Minimal 1 unit dengan status tidak tersedia (untuk menguji tombol booking nonaktif)

Harga adalah data dummy realistis untuk testing, bukan data resmi.

Gunakan data realistis dan konsisten untuk:

- Model
- Tahun
- Harga
- Tipe
- Specification
- Features
- Stock
- Status

Tambahkan:

- Merek (brands)
- Promo
- Paket kredit
- Produk asuransi
- Customer
- Purchase request
- Trade-in
- Service booking
- Follow-up
- Transaction

Password seed hanya untuk development/local testing.

---

# 51. ROUTING

Gunakan routing sederhana yang sesuai dengan PHP native.

Public:

```text
/
 /vehicles.php
 /vehicles.php?brand={slug}&condition={baru|bekas}
 /vehicle-detail.php?id={id}
 /compare.php
 /credit-simulation.php
 /insurance-simulation.php
```

User:

```text
/user/dashboard.php
/user/profile.php
/user/purchases.php
/user/trade-ins.php
/user/service-bookings.php
```

Sales:

```text
/sales/dashboard.php
/sales/customers.php
/sales/follow-ups.php
/sales/purchases.php
/sales/trade-ins.php
/sales/transactions.php
```

Admin:

```text
/admin/dashboard.php
/admin/vehicles/
 /admin/brands/
 /admin/users/
 /admin/sales/
 /admin/promos/
 /admin/credits/
 /admin/insurance/
 /admin/reports/
```

Jika menggunakan front controller/router sederhana, tetap pertahankan URL yang jelas dan mudah dipahami.

---

# 52. PHP ARCHITECTURE

Jangan membuat seluruh business logic di view.

Pisahkan:

## Controllers

Menangani:

- request
- authorization
- validation
- memanggil service
- response/redirect

## Models/Repositories

Menangani:

- query database
- CRUD
- relationship query

## Services

Menangani business logic:

- credit calculation
- purchase workflow
- transaction creation
- status transition
- audit logging

## Views

Menangani:

- HTML
- output escaped
- presentation

## Helpers

Untuk:

- auth
- csrf
- flash
- formatting
- escaping
- URL
- permissions

---

# 53. JAVASCRIPT ARCHITECTURE

Gunakan Vanilla JS modular.

Hindari satu file JS raksasa.

Minimal:

```text
app.js
compare.js
credit-simulation.js
insurance.js
filters.js
modal.js
dashboard.js
```

Gunakan:

- `fetch()` jika membutuhkan AJAX
- `FormData` untuk upload
- event delegation jika relevan
- localStorage untuk compare/favorite bila sesuai

Jangan membuat JS sebagai satu-satunya sumber validasi.

---

# 54. AJAX / FETCH

Jika menggunakan AJAX:

- endpoint tetap divalidasi di PHP
- cek session
- cek role
- cek ownership
- cek CSRF untuk state-changing request
- return JSON terstruktur
- handle loading/error/success di frontend

Format response dapat berupa:

```json
{
  "success": true,
  "message": "Data berhasil disimpan",
  "data": {}
}
```

---

# 55. STATUS WORKFLOW

Gunakan status yang konsisten.

## Purchase

```text
submitted
processing
follow_up
waiting_payment
completed
rejected
```

## Trade-in

```text
submitted
inspection
valuation
approved
rejected
completed
```

## Service

```text
submitted
confirmed
completed
cancelled
```

## Transaction

```text
pending
paid
completed
cancelled
```

Tampilkan label manusiawi di UI, tetapi simpan status yang konsisten di database.

---

# 56. EMPTY STATE

Setiap list penting harus memiliki empty state.

Contoh:

- Belum ada kendaraan.
- Belum ada pengajuan.
- Belum ada transaksi.
- Belum ada follow-up.
- Belum ada booking servis.

Jangan tampilkan halaman kosong.

---

# 57. LOADING STATE

Untuk aksi async:

- tampilkan loading
- disable button selama proses
- cegah double submit
- tampilkan error jika request gagal
- restore state setelah selesai

---

# 58. FORM UX

Form harus:

- terstruktur
- tidak terlalu panjang tanpa section
- memiliki grouping
- menampilkan error
- memiliki confirmation untuk aksi destructive
- memiliki disabled state
- memiliki success feedback

---

# 59. DELETE CONFIRMATION

Untuk delete:

- gunakan confirmation modal/dialog
- jelaskan data yang akan dihapus
- gunakan POST/DELETE-style request, bukan GET
- wajib CSRF
- lakukan authorization ulang di server

---

# 60. DATA OWNERSHIP

Aturan penting:

User:

- hanya data milik sendiri.

Sales:

- hanya customer/pengajuan/transaksi yang menjadi tanggung jawabnya, kecuali Admin.

Admin:

- seluruh data.

Jangan hanya menyembunyikan tombol di UI. Authorization wajib di server.

---

# 61. PERFORMANCE

Gunakan:

- pagination
- indexed columns
- SELECT hanya field yang diperlukan jika relevan
- eager/optimized query sesuai kebutuhan
- image size yang masuk akal
- lazy loading image
- CSS/JS yang terorganisir
- jangan melakukan query berulang yang tidak perlu

Jangan mengorbankan keamanan demi performance.

---

# 62. SEO DAN PUBLIC PAGE

Public pages harus memiliki:

- `<title>` (memuat nama GarasiGo)
- meta description
- semantic heading
- meaningful alt text
- clean URL jika memungkinkan

---

# 63. RESPONSIVE TESTING

Pastikan UI diuji pada:

- 320px
- 375px
- 414px
- 768px
- 1024px
- 1280px
- 1440px

Periksa:

- navbar
- hero
- card
- form
- table
- sidebar
- modal
- dashboard
- filter
- compare

---

# 64. BROWSER TESTING

Minimal uji pada browser modern berbasis Chromium dan Firefox jika environment tersedia.

Periksa:

- login
- logout
- register
- CRUD
- form validation
- upload
- compare
- simulation
- role restriction
- ownership restriction
- responsive layout

---

# 65. PRIORITAS PENGERJAAN

Jangan mengerjakan fitur secara acak.

## PHASE 1 — FOUNDATION

- Periksa project
- Setup PHP
- Setup database
- Config
- PDO
- Session
- Authentication foundation
- Security helper
- CSRF
- Base layout
- CSS variables
- Base responsive system

## PHASE 2 — DATABASE

- Schema
- Foreign keys
- Index
- Seed data
- Models/Repositories
- Database helper

## PHASE 3 — AUTH & ROLE

- Register
- Login
- Logout
- Role middleware
- User dashboard access
- Sales dashboard access
- Admin dashboard access

## PHASE 4 — PUBLIC WEBSITE

- Home
- Navbar
- Hero
- Catalog
- Search
- Filter
- Pagination
- Vehicle detail

## PHASE 5 — VEHICLE MANAGEMENT

- Brand management (CRUD merek)
- Admin vehicle list
- Create
- Edit
- Delete
- Upload
- Gallery
- Status
- Stock

## PHASE 6 — USER FEATURES

- Dashboard
- Purchase request
- Booking
- Purchase history
- Profile

## PHASE 7 — SIMULATIONS

- Credit simulation
- Insurance simulation
- Compare

## PHASE 8 — TRADE-IN & SERVICE

- Trade-in
- Upload
- Service booking
- Status tracking

## PHASE 9 — SALES

- Dashboard
- Customer
- Follow-up
- Purchase processing
- Trade-in processing
- Transaction

## PHASE 10 — ADMIN

- User management
- Sales management
- Promo
- Credit
- Insurance
- Dashboard

## PHASE 11 — REPORTING

- Reports
- Filter
- Search
- Pagination
- CSV/print export

## PHASE 12 — HARDENING

- Security audit
- Authorization audit
- Validation
- Upload security
- CSRF test
- XSS test
- SQL injection test
- IDOR test
- Error handling
- Responsive test
- Bug fixing

---

# 66. ATURAN KERJA ANTIGRAVITY

Jangan hanya memberikan instruksi kepada saya.

Jika memiliki akses untuk membuat atau mengubah file project, langsung implementasikan perubahan pada project.

Untuk setiap phase:

1. Periksa kondisi project saat ini.
2. Identifikasi file yang sudah ada.
3. Jangan menghapus fitur existing tanpa alasan.
4. Buat/ubah file yang diperlukan.
5. Jalankan/siapkan schema database.
6. Jalankan seed data.
7. Jalankan aplikasi PHP lokal.
8. Periksa error.
9. Perbaiki error.
10. Uji fitur.
11. Pastikan authorization.
12. Pastikan responsive.
13. Lanjutkan phase berikutnya.

Jangan berhenti setelah membuat UI jika backend belum selesai.

---

# 67. COMMAND DEVELOPMENT

Karena tidak menggunakan Laravel, jangan gunakan:

```text
php artisan
```

Gunakan PHP native, misalnya:

```bash
php -S localhost:8000
```

Jika project memiliki document root `public`:

```bash
php -S localhost:8000 -t public
```

Database dapat disiapkan melalui MySQL/MariaDB CLI atau tools database yang tersedia.

Contoh:

```bash
mysql -u root -p
```

Kemudian import:

```text
database/schema.sql
database/seed.sql
```

Sesuaikan command dengan environment yang tersedia.

---

# 68. TESTING CHECKLIST

Sebelum menyatakan selesai, test:

## Authentication

- [ ] Register berhasil
- [ ] Duplicate email ditolak
- [ ] Login benar berhasil
- [ ] Password salah ditolak
- [ ] Logout berhasil
- [ ] Session tidak mudah dibypass

## Authorization

- [ ] User tidak bisa masuk Admin
- [ ] User tidak bisa masuk Sales
- [ ] Sales tidak bisa masuk Admin
- [ ] User tidak bisa melihat data user lain
- [ ] Sales tidak bisa mengubah data sales lain tanpa izin

## Vehicles

- [ ] Catalog
- [ ] Search
- [ ] Filter
- [ ] Filter merek dan kondisi
- [ ] Pagination
- [ ] Detail
- [ ] Compare lintas merek
- [ ] Admin CRUD
- [ ] Upload
- [ ] Delete

## Purchase

- [ ] Create purchase request
- [ ] Validation
- [ ] Status transition
- [ ] Sales processing
- [ ] Transaction creation

## Credit

- [ ] Calculation
- [ ] Validation
- [ ] Recalculation server-side

## Insurance

- [ ] Product selection
- [ ] Price display
- [ ] Validation

## Compare

- [ ] Add
- [ ] Remove
- [ ] Duplicate prevention
- [ ] Responsive

## Trade-in

- [ ] Submit
- [ ] Upload
- [ ] Sales processing
- [ ] Status

## Service

- [ ] Booking
- [ ] Validation
- [ ] Status

## Reports

- [ ] Filter
- [ ] Search
- [ ] Pagination
- [ ] Export/print if implemented

## Security

- [ ] CSRF
- [ ] XSS
- [ ] SQL injection
- [ ] IDOR
- [ ] Upload validation
- [ ] Password hashing
- [ ] Session security

---

# 69. UI QUALITY CHECKLIST

Pastikan:

- [ ] Tidak terlihat seperti Bootstrap.
- [ ] Tidak menggunakan template admin generik.
- [ ] Precision Velocity diterapkan konsisten.
- [ ] Primary blue digunakan sebagai accent.
- [ ] Deep slate digunakan untuk typography/navigation.
- [ ] White cards berada di atas cool grey canvas.
- [ ] Border halus.
- [ ] Shadow halus.
- [ ] Radius konsisten.
- [ ] Typography konsisten.
- [ ] Vehicle card premium.
- [ ] Search/filter console modern.
- [ ] Dashboard bersih.
- [ ] Mobile responsive.
- [ ] Focus state terlihat.
- [ ] Hover state tersedia.
- [ ] Disabled state tersedia.
- [ ] Empty state tersedia.
- [ ] Error state tersedia.
- [ ] Loading state tersedia.

---

# 70. DEFINITION OF DONE

Project dianggap selesai jika:

1. Aplikasi dapat dijalankan secara lokal.
2. Database dapat terhubung.
3. Register berfungsi.
4. Login berfungsi.
5. Logout berfungsi.
6. Role User/Sales/Admin berfungsi.
7. Catalog berfungsi (termasuk filter merek dan kondisi).
8. Vehicle detail berfungsi.
9. Compare berfungsi.
10. Credit simulation berfungsi.
11. Insurance simulation berfungsi.
12. Purchase request berfungsi.
13. Booking berfungsi.
14. Trade-in berfungsi.
15. Service booking berfungsi.
16. User dashboard berfungsi.
17. Sales dashboard berfungsi.
18. Customer management berfungsi.
19. Follow-up berfungsi.
20. Transaction management berfungsi.
21. Admin dashboard berfungsi.
22. Vehicle CRUD dan Brand (merek) CRUD berfungsi.
23. User management berfungsi.
24. Sales management berfungsi.
25. Promo management berfungsi.
26. Credit management berfungsi.
27. Insurance management berfungsi.
28. Reports berfungsi.
29. Seed data tersedia.
30. Validation berfungsi.
31. CSRF protection berfungsi.
32. Authorization berfungsi.
33. Ownership protection berfungsi.
34. Password menggunakan hashing.
35. Upload tervalidasi.
36. Audit log tersedia untuk aktivitas penting.
37. Responsive desktop/tablet/mobile.
38. Tidak ada error PHP/JS yang belum ditangani.
39. Tidak ada route/link utama yang rusak.
40. Tidak ada data utama yang masih hardcoded.
41. Tidak menggunakan framework/library yang dilarang.
42. UI mengikuti Precision Velocity.

---

# 71. PRIORITAS FITUR

Gunakan prioritas:

## MUST HAVE

- Authentication
- Role
- Catalog
- Vehicle detail
- Vehicle CRUD
- User dashboard
- Sales dashboard
- Admin dashboard
- Purchase request
- Credit simulation
- Insurance simulation
- Compare
- Trade-in
- Service booking
- Customer management
- Follow-up
- Transaction
- Promo
- Credit management
- Insurance management
- Security
- Database
- Seed
- Responsive UI

## SHOULD HAVE

- Activity log
- Advanced filters
- Dashboard charts
- CSV export
- Print report
- Favorites
- AJAX enhancement
- Better notifications

## COULD HAVE

- Advanced analytics
- Additional dashboard widgets
- Advanced comparison
- Additional reporting

Selesaikan seluruh MUST HAVE sebelum fokus pada SHOULD HAVE atau COULD HAVE.

---

# 72. FINAL INSTRUCTION UNTUK ANTIGRAVITY

Mulai dari **PHASE 1**.

Jangan membuat mockup saja.

Jangan membuat halaman palsu yang tidak terhubung ke backend.

Jangan menggunakan framework yang dilarang.

Jangan menggunakan Bootstrap.

Jangan menggunakan Laravel.

Jangan menggunakan Chart.js.

Gunakan hanya:

- HTML5
- CSS3
- PHP 8.2+
- Vanilla JavaScript

Gunakan MySQL/MariaDB melalui PDO sebagai database bila database server tersedia.

Bangun aplikasi yang benar-benar dapat digunakan secara lokal.

Jika menemukan error:

1. Identifikasi penyebab.
2. Perbaiki sumber masalah.
3. Jalankan ulang test terkait.
4. Pastikan perbaikan tidak merusak fitur lain.
5. Lanjutkan implementasi.

Jangan berhenti hanya karena satu phase selesai. Lanjutkan sampai seluruh MUST HAVE selesai dan lakukan final testing.

Target akhir:

**GarasiGo — Sistem Informasi Penjualan & Layanan Dealer Mobil Campuran — Precision Velocity Edition**

dengan katalog multi-merek (baru dan bekas), UI premium, backend PHP native, database relational, role-based access, security yang benar, responsive design, dan seluruh workflow utama yang benar-benar berfungsi.
