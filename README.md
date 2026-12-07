# GarasiGo - Sistem Penjualan, Simulasi Kredit, dan Manajemen Dealer Mobil

Aplikasi web dealer mobil multi-merek (baru dan bekas) dengan fitur simulasi kredit 3 skema (Flat, Efektif/Anuitas, dan Efektif Menurun/Sliding), simulasi asuransi, perbandingan spesifikasi mobil, pengajuan pembelian, trade-in, servis, serta panel admin dan sales.

---

## 🚀 Panduan Menjalankan Project (Offline / XAMPP)

### 1. Persyaratan Sistem
- **PHP** versi 8.0 atau lebih baru (dengan ekstensi `pdo_mysql`, `gd`, `mbstring` aktif).
- **MySQL / MariaDB** (bisa menggunakan bawaan XAMPP).
- **Browser modern** (Chrome, Edge, Firefox, dll).

---

### 2. Langkah-Langkah Instalasi & Setup

#### Langkah A: Ekstrak File
Ekstrak berkas ZIP ini ke folder yang diinginkan di komputer Anda, contoh:
- `C:\Projects\GarasiGo`
- atau ke dalam `C:\xampp\htdocs\GarasiGo`

#### Langkah B: Jalankan MySQL
Buka **XAMPP Control Panel**, lalu klik tombol **Start** pada modul **MySQL** (dan Apache jika ingin membuka phpMyAdmin).

#### Langkah C: Import Database
1. Buka browser dan akses **phpMyAdmin** di `http://localhost/phpmyadmin`.
2. Klik tab **Import** (atau tab **SQL**).
3. Pilih dan impor satu file: `database/garasigo.sql` (otomatis membuat database `garasigo`, seluruh 20 tabel InnoDB `utf8mb4`, dan data awal demo).

> *Alternatif via Terminal / Command Prompt:*
> ```bash
> mysql -u root -p < database/garasigo.sql
> ```

#### Langkah D: Konfigurasi `.env`
Pastikan terdapat file `.env` di folder root project. Jika belum ada, salin dari `.env.example`:
```env
APP_NAME=GarasiGo
APP_ENV=development
APP_URL=http://localhost:8000

DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=garasigo
DB_USERNAME=root
DB_PASSWORD=

SESSION_LIFETIME=120
```
*(Sesuaikan `DB_USERNAME` dan `DB_PASSWORD` jika MySQL XAMPP Anda memiliki password)*.

---

### 3. Menjalankan Website

Buka Terminal (PowerShell / Command Prompt) di dalam folder project ini, lalu jalankan:

```bash
php -S localhost:8000
```

Setelah itu, buka browser dan akses:
👉 **[http://localhost:8000](http://localhost:8000)**

---

## 🔑 Akun Demo untuk Uji Coba

Semua akun demo menggunakan password default: **`password`**

| Role | Email Login | Password | Keterangan |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin@garasigo.local` | `password` | Kelola Mobil, Promo, Paket Kredit, User, HRD, Sales, Laporan Bisnis & Export CSV |
| **HRD** | `hrd@garasigo.local` | `password` | Kelola Presensi Sales, Performa Sales, Pengaturan & Laporan Reward Marketing Terbaik |
| **Sales** | `sales@garasigo.local` | `password` | Kelola Pengajuan Pembelian, Verifikasi Aplikasi Kredit, Presensi, Transaksi |
| **User (Customer)** | `user@garasigo.local` | `password` | Simulasi Kredit, Data Aplikasi Kredit, Ajukan Pembelian, Trade-In, Booking Servis |

---

## 💡 Fitur Utama GarasiGo

1. **Katalog & Detail Kendaraan**: Pencarian filter dinamis (Merek, Tipe, Transmisi, Rentang Harga non-bulat realistis $\le$ Rp 200 Juta, Kondisi Baru/Bekas).
2. **Simulasi Kredit 3 Skema**:
   - **Flat**: Beban bunga tetap dihitung dari pokok pinjaman awal.
   - **Efektif (Anuitas)**: Cicilan bulanan tetap, porsi bunga mengecil dan pokok membesar seiring berjalannya waktu.
   - **Efektif Menurun (Sliding)**: Porsi pokok tetap ($\text{plafon}/\text{tenor}$), bunga dihitung dari sisa saldo pokok, cicilan bulanan menurun setiap bulan.
   - Dilengkapi **Tabel Amortisasi Lengkap**, transparansi suku bunga per tahun & per bulan, serta matriks komparasi 3 skema.
3. **Simulasi Asuransi**: Pilihan produk asuransi (All Risk, TLO, Kombinasi).
4. **Bandingkan Mobil (Compare)**: Perbandingan spesifikasi multi-kendaraan secara berdampingan.
5. **Panel Interaktif**:
   - Dashboard User (Pengajuan pembelian, riwayat transaksi, trade-in, servis).
   - Dashboard Sales (Manajemen customer, pipeline status pengajuan, pembuatan transaksi).
   - Dashboard Admin (Statistik omzet, unit terjual, manajemen master data, laporan & ekspor data).
