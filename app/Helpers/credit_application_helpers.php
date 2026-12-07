<?php

if (!function_exists('credit_app_config')) {
    function credit_app_config($key = null, $default = null) {
        static $cfg = null;
        if ($cfg === null) {
            $cfg = require __DIR__ . '/../../config/credit_application.php';
        }
        if ($key === null) {
            return $cfg;
        }
        return $cfg[$key] ?? $default;
    }
}

if (!function_exists('ca_encryption_key')) {
    function ca_encryption_key() {
        $raw = (string)credit_app_config('encryption_key', '');
        return hash('sha256', $raw, true);
    }
}

if (!function_exists('ca_encrypt')) {
    /**
     * Encrypt sensitive string using AES-256-GCM.
     */
    function ca_encrypt($plaintext) {
        $plaintext = (string)$plaintext;
        if ($plaintext === '') {
            return null;
        }
        $key = ca_encryption_key();
        $iv = random_bytes(12);
        $tag = '';
        $ciphertext = openssl_encrypt($plaintext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag, '', 16);
        if ($ciphertext === false) {
            throw new RuntimeException('Gagal mengenkripsi data sensitif.');
        }
        return 'enc1:' . base64_encode($iv . $tag . $ciphertext);
    }
}

if (!function_exists('ca_decrypt')) {
    /**
     * Decrypt AES-256-GCM string. Never leaks sensitive text to error_log.
     */
    function ca_decrypt($encoded) {
        if ($encoded === null || $encoded === '') {
            return '';
        }
        $encoded = (string)$encoded;
        if (!str_starts_with($encoded, 'enc1:')) {
            return $encoded;
        }
        $raw = base64_decode(substr($encoded, 5), true);
        if ($raw === false || strlen($raw) <= 28) {
            return '';
        }
        $iv = substr($raw, 0, 12);
        $tag = substr($raw, 12, 16);
        $ciphertext = substr($raw, 28);
        $key = ca_encryption_key();
        $plain = openssl_decrypt($ciphertext, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $iv, $tag);
        return $plain === false ? '' : $plain;
    }
}

if (!function_exists('ca_mask_nik')) {
    function ca_mask_nik($nik) {
        $nik = preg_replace('/\D/', '', (string)$nik);
        $len = strlen($nik);
        if ($len <= 6) {
            return str_repeat('*', $len);
        }
        return substr($nik, 0, 4) . str_repeat('*', $len - 6) . substr($nik, -2);
    }
}

if (!function_exists('ca_clean_rupiah')) {
    /**
     * Strip Indonesian thousand separators (dots) and spaces from numeric inputs.
     */
    function ca_clean_rupiah($value) {
        if ($value === null) {
            return 0.0;
        }
        $s = trim((string)$value);
        if ($s === '') {
            return 0.0;
        }
        $s = str_ireplace(['Rp', ' ', '.'], '', $s);
        $s = str_replace(',', '.', $s);
        return is_numeric($s) ? max(0.0, (float)$s) : 0.0;
    }
}

if (!function_exists('ca_calculate_age')) {
    function ca_calculate_age($birthDate) {
        if (!validate_date($birthDate)) {
            return -1;
        }
        $dob = new DateTime($birthDate);
        $today = new DateTime('today');
        if ($dob > $today) {
            return -1;
        }
        return (int)$dob->diff($today)->y;
    }
}

if (!function_exists('ca_labels')) {
    function ca_labels() {
        return [
            'status_pernikahan' => [
                'belum_kawin' => 'Belum Kawin',
                'kawin' => 'Kawin',
                'cerai_hidup' => 'Cerai Hidup',
                'cerai_mati' => 'Cerai Mati',
            ],
            'pendidikan' => [
                'SD' => 'SD',
                'SMP' => 'SMP',
                'SMA_SMK' => 'SMA / SMK',
                'D3' => 'D3',
                'S1' => 'S1',
                'S2' => 'S2',
                'S3' => 'S3',
            ],
            'status_tempat_tinggal' => [
                'milik_sendiri' => 'Milik Sendiri',
                'kontrak_sewa' => 'Kontrak / Sewa',
                'rumah_orang_tua' => 'Rumah Orang Tua / Keluarga',
                'rumah_dinas' => 'Rumah Dinas',
            ],
            'kolektibilitas' => [
                'kol_1' => 'KOL 1 - Lancar (Pembayaran tepat waktu, tidak ada tunggakan)',
                'kol_2' => 'KOL 2 - Dalam Perhatian Khusus / DPK (Menunggak 1-90 hari)',
                'kol_3' => 'KOL 3 - Kurang Lancar (Menunggak 91-120 hari)',
                'kol_4' => 'KOL 4 - Diragukan (Menunggak 121-180 hari)',
                'kol_5' => 'KOL 5 - Macet (Menunggak lebih dari 180 hari)',
            ],
            'jenis_pekerjaan' => [
                'karyawan_swasta' => 'Karyawan Swasta',
                'pns_bumn' => 'PNS / BUMN / TNI / Polri',
                'wiraswasta' => 'Wiraswasta / Pengusaha',
                'profesional' => 'Profesional (Dokter, Pengacara, Konsultan, dll.)',
                'lainnya' => 'Lainnya',
            ],
            'sektor_usaha' => [
                'Teknologi & Informasi',
                'Perdagangan & Ritel',
                'Manufaktur & Industri',
                'Keuangan & Perbankan',
                'Kesehatan & Farmasi',
                'Pendidikan',
                'Konstruksi & Properti',
                'Transportasi & Logistik',
                'Kuliner & Hospitality',
                'Pertanian & Perkebunan',
                'Pemerintahan',
                'Lainnya',
            ],
            'dokumen' => [
                'ktp' => ['label' => 'KTP Pemohon', 'required' => true, 'hint' => 'Foto / scan e-KTP yang masih berlaku dan terbaca jelas'],
                'kk' => ['label' => 'Kartu Keluarga (KK)', 'required' => true, 'hint' => 'Scan atau foto Kartu Keluarga terbaru'],
                'slip_gaji' => ['label' => 'Slip Gaji / Bukti Penghasilan', 'required' => true, 'hint' => 'Slip gaji 1-3 bulan terakhir atau surat keterangan penghasilan'],
                'rekening_koran' => ['label' => 'Rekening Koran / Mutasi 3 Bulan Terakhir', 'required' => true, 'hint' => 'Mutasi rekening bank 3 bulan terakhir (PDF / gambar)'],
                'foto_dengan_ktp' => ['label' => 'Foto Diri Memegang KTP', 'required' => true, 'hint' => 'Swafoto jelas sambil memegang e-KTP asli'],
                'npwp' => ['label' => 'NPWP', 'required' => false, 'hint' => 'Opsional, dianjurkan untuk mempercepat verifikasi leasing'],
                'slik_opsional' => ['label' => 'Dokumen SLIK / iDeb OJK', 'required' => false, 'hint' => 'Opsional jika sudah memiliki laporan iDeb SLIK OJK pribadi'],
            ],
        ];
    }
}

if (!function_exists('ca_get_ready_application')) {
    /**
     * Find latest 'lengkap' credit_application for this user (matching vehicle_id or general).
     */
    function ca_get_ready_application($pdo, $userId, $vehicleId = null) {
        if ($vehicleId) {
            $stmt = $pdo->prepare("
                SELECT * FROM credit_applications
                WHERE user_id = ? AND status = 'lengkap' AND (vehicle_id = ? OR vehicle_id IS NULL)
                ORDER BY (vehicle_id = ?) DESC, updated_at DESC
                LIMIT 1
            ");
            $stmt->execute([(int)$userId, (int)$vehicleId, (int)$vehicleId]);
        } else {
            $stmt = $pdo->prepare("
                SELECT * FROM credit_applications
                WHERE user_id = ? AND status = 'lengkap'
                ORDER BY updated_at DESC
                LIMIT 1
            ");
            $stmt->execute([(int)$userId]);
        }
        $app = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$app) {
            return null;
        }
        $app['nik_plain'] = ca_decrypt($app['nik']);
        $app['nama_ibu_plain'] = ca_decrypt($app['nama_ibu_kandung']);
        return $app;
    }
}

if (!function_exists('ca_get_application_documents')) {
    function ca_get_application_documents($pdo, $applicationId) {
        $stmt = $pdo->prepare("SELECT * FROM credit_application_documents WHERE application_id = ? ORDER BY id ASC");
        $stmt->execute([(int)$applicationId]);
        $docs = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $docs[$row['jenis']] = $row;
        }
        return $docs;
    }
}

if (!function_exists('ca_store_uploaded_document')) {
    /**
     * Validate and store an uploaded credit application document securely outside public/.
     */
    function ca_store_uploaded_document($pdo, $applicationId, $jenis, $file) {
        $labels = ca_labels()['dokumen'];
        if (!isset($labels[$jenis])) {
            return 'Jenis dokumen tidak valid.';
        }
        if (!isset($file['error']) || is_array($file['error'])) {
            return 'Parameter file unggahan tidak valid.';
        }
        if ($file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
            return 'Ukuran file maksimal 2 MB.';
        }
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return 'Gagal mengunggah file (kode error: ' . (int)$file['error'] . ').';
        }
        $maxSize = (int)credit_app_config('max_file_size', 2 * 1024 * 1024);
        if ((int)$file['size'] <= 0 || (int)$file['size'] > $maxSize) {
            return 'Ukuran file maksimal 2 MB.';
        }

        $origName = basename((string)($file['name'] ?? 'document'));
        $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
        $allowedExt = ['jpg', 'jpeg', 'png', 'pdf'];
        if (!in_array($ext, $allowedExt, true)) {
            return 'Ekstensi file harus JPG, PNG, atau PDF.';
        }

        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = (string)$finfo->file($file['tmp_name']);
        $allowedMimes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'application/pdf' => 'pdf',
        ];
        if (!isset($allowedMimes[$mime])) {
            return 'Format MIME file tidak valid. Hanya JPG, PNG, atau PDF yang diizinkan.';
        }

        $storageDir = credit_app_config('storage_dir');
        if (!is_dir($storageDir)) {
            mkdir($storageDir, 0750, true);
        }

        $safeExt = $allowedMimes[$mime];
        $randomName = 'cdoc_' . (int)$applicationId . '_' . $jenis . '_' . bin2hex(random_bytes(16)) . '.' . $safeExt;
        $destPath = $storageDir . DIRECTORY_SEPARATOR . $randomName;

        $moved = is_uploaded_file($file['tmp_name'])
            ? move_uploaded_file($file['tmp_name'], $destPath)
            : copy($file['tmp_name'], $destPath);

        if (!$moved) {
            return 'Gagal menyimpan file dokumen ke penyimpanan aman.';
        }

        // Delete previous file if replacing
        $oldStmt = $pdo->prepare("SELECT id, file_path FROM credit_application_documents WHERE application_id = ? AND jenis = ?");
        $oldStmt->execute([(int)$applicationId, $jenis]);
        $oldDoc = $oldStmt->fetch(PDO::FETCH_ASSOC);

        if ($oldDoc) {
            $oldFullPath = $storageDir . DIRECTORY_SEPARATOR . basename($oldDoc['file_path']);
            if (is_file($oldFullPath)) {
                @unlink($oldFullPath);
            }
            $upd = $pdo->prepare("
                UPDATE credit_application_documents
                SET file_path = ?, nama_asli = ?, mime = ?, ukuran = ?, status = 'menunggu', catatan_sales = NULL, created_at = NOW()
                WHERE id = ?
            ");
            $upd->execute([$randomName, mb_substr($origName, 0, 250), $mime, (int)$file['size'], $oldDoc['id']]);
        } else {
            $ins = $pdo->prepare("
                INSERT INTO credit_application_documents (application_id, jenis, file_path, nama_asli, mime, ukuran, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, 'menunggu', NOW())
            ");
            $ins->execute([(int)$applicationId, $jenis, $randomName, mb_substr($origName, 0, 250), $mime, (int)$file['size']]);
        }

        return true;
    }
}

if (!function_exists('cleanup_expired_rejected_credit_applications')) {
    /**
     * Automatically purge credit applications & docs for rejected purchase requests after N days (default 30).
     */
    function cleanup_expired_rejected_credit_applications($pdo = null) {
        try {
            $pdo = $pdo ?: db();
            $days = max(1, (int)credit_app_config('rejected_retention_days', 30));
            $storageDir = credit_app_config('storage_dir');

            $stmt = $pdo->prepare("
                SELECT pr.id AS pr_id, pr.credit_application_id
                FROM purchase_requests pr
                JOIN credit_applications ca ON pr.credit_application_id = ca.id
                WHERE pr.status = 'rejected'
                  AND pr.updated_at < NOW() - INTERVAL ? DAY
            ");
            $stmt->execute([$days]);
            $expired = $stmt->fetchAll(PDO::FETCH_ASSOC);

            foreach ($expired as $row) {
                $appId = (int)$row['credit_application_id'];
                $docStmt = $pdo->prepare("SELECT file_path FROM credit_application_documents WHERE application_id = ?");
                $docStmt->execute([$appId]);
                foreach ($docStmt->fetchAll(PDO::FETCH_COLUMN) as $fp) {
                    $full = $storageDir . DIRECTORY_SEPARATOR . basename((string)$fp);
                    if (is_file($full)) {
                        @unlink($full);
                    }
                }
                $pdo->prepare("UPDATE purchase_requests SET credit_application_id = NULL WHERE credit_application_id = ?")->execute([$appId]);
                $pdo->prepare("DELETE FROM credit_applications WHERE id = ?")->execute([$appId]);
                log_activity(null, 'auto_purge_credit_application', 'credit_applications', $appId, "Auto-deleted credit application #{$appId} after {$days} days rejection retention");
            }
        } catch (Throwable $e) {
            error_log('cleanup_expired_rejected_credit_applications error: ' . $e->getMessage());
        }
    }
}
