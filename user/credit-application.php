<?php
require_once __DIR__ . '/../bootstrap.php';
require_login();
require_role('user');

$pdo = db();
cleanup_expired_rejected_credit_applications($pdo);

$userId = (int)current_user()['id'];
$userStmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$userStmt->execute([$userId]);
$userAcc = $userStmt->fetch(PDO::FETCH_ASSOC) ?: current_user();

// Preserve all purchase parameters
$vehicleId = isset($_GET['vehicle_id']) && is_numeric($_GET['vehicle_id']) ? (int)$_GET['vehicle_id'] : 0;
$creditPackageId = trim((string)($_GET['credit_package_id'] ?? ''));
$jenisBunga = strtolower(trim((string)($_GET['jenis_bunga'] ?? 'flat')));
if (!in_array($jenisBunga, ['flat', 'anuitas', 'sliding'], true)) {
    $jenisBunga = 'flat';
}
$paramDp = isset($_GET['dp']) && is_numeric($_GET['dp']) ? (float)$_GET['dp'] : null;
$paramTenor = isset($_GET['tenor']) && is_numeric($_GET['tenor']) ? (int)$_GET['tenor'] : null;
$fromThread = trim((string)($_GET['from_thread'] ?? ''));

$buildQuery = function ($extra = []) use ($vehicleId, $creditPackageId, $jenisBunga, $paramDp, $paramTenor, $fromThread) {
    $q = [];
    if ($vehicleId > 0) $q['vehicle_id'] = $vehicleId;
    if ($creditPackageId !== '') $q['credit_package_id'] = $creditPackageId;
    if ($jenisBunga !== '') $q['jenis_bunga'] = $jenisBunga;
    if ($paramDp !== null) $q['dp'] = $paramDp;
    if ($paramTenor !== null) $q['tenor'] = $paramTenor;
    if ($fromThread !== '') $q['from_thread'] = $fromThread;
    foreach ($extra as $k => $v) {
        $q[$k] = $v;
    }
    return http_build_query($q);
};

// Fetch vehicle & credit estimate for header summary
$vehicle = null;
if ($vehicleId > 0) {
    $vStmt = $pdo->prepare("SELECT v.*, b.name AS brand_name FROM vehicles v JOIN brands b ON v.brand_id = b.id WHERE v.id = ? LIMIT 1");
    $vStmt->execute([$vehicleId]);
    $vehicle = $vStmt->fetch(PDO::FETCH_ASSOC);
}

$summaryDp = $paramDp;
$summaryTenor = $paramTenor ?: 36;
$summaryRate = 4.2;
$summaryScheme = $jenisBunga;
if ($creditPackageId !== '' && is_numeric($creditPackageId)) {
    $pStmt = $pdo->prepare("SELECT * FROM credit_packages WHERE id = ? LIMIT 1");
    $pStmt->execute([(int)$creditPackageId]);
    if ($pkg = $pStmt->fetch(PDO::FETCH_ASSOC)) {
        $summaryTenor = $paramTenor ?: (int)$pkg['tenor'];
        $summaryRate = (float)$pkg['interest_rate'];
        $summaryScheme = $pkg['jenis_bunga'] ?: $jenisBunga;
    }
}
if ($vehicle && $summaryDp === null) {
    $summaryDp = round((float)$vehicle['price'] * 0.20);
}
$summaryCalc = ($vehicle && $summaryDp !== null && $summaryDp < (float)$vehicle['price'])
    ? calculate_credit((float)$vehicle['price'], (float)$summaryDp, (int)$summaryTenor, (float)$summaryRate, $summaryScheme)
    : null;

// Find existing open (draft or lengkap) application for this user + vehicle, OR create/prefill from latest previous application
$appStmt = $pdo->prepare("
    SELECT * FROM credit_applications
    WHERE user_id = ? AND status IN ('draft', 'lengkap') AND (vehicle_id = ? OR (? = 0 AND vehicle_id IS NULL))
    ORDER BY FIELD(status, 'lengkap', 'draft'), updated_at DESC
    LIMIT 1
");
$appStmt->execute([$userId, $vehicleId, $vehicleId]);
$app = $appStmt->fetch(PDO::FETCH_ASSOC);

$isPrefilledFromHistory = false;
if (!$app) {
    // Check user's latest completed/locked/lengkap application for pre-fill (WITHOUT copying documents!)
    $prevStmt = $pdo->prepare("
        SELECT * FROM credit_applications
        WHERE user_id = ? AND status IN ('lengkap', 'terkunci', 'draft')
        ORDER BY FIELD(status, 'terkunci', 'lengkap', 'draft'), updated_at DESC
        LIMIT 1
    ");
    $prevStmt->execute([$userId]);
    $prev = $prevStmt->fetch(PDO::FETCH_ASSOC);

    if ($prev) {
        $isPrefilledFromHistory = true;
        $insDraft = $pdo->prepare("
            INSERT INTO credit_applications (
                user_id, vehicle_id, status,
                nama_lengkap, nik, tempat_lahir, tanggal_lahir, jenis_kelamin, status_pernikahan, agama, pendidikan, nama_ibu_kandung,
                alamat_lengkap, kelurahan, kecamatan, kota, provinsi, kode_pos, status_tempat_tinggal, lama_tinggal_tahun,
                tidak_ada_cicilan_lain, total_plafon_cicilan_lain, cicilan_bulanan_lain, saldo_outstanding, kolektibilitas,
                jenis_pekerjaan, nama_perusahaan, sektor_usaha, lama_bekerja_tahun, lama_bekerja_bulan, penghasilan_bulanan, penghasilan_lain, jumlah_tanggungan,
                persetujuan_data, persetujuan_at, created_at, updated_at
            ) VALUES (
                ?, ?, 'draft',
                ?, ?, ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, ?, ?, ?,
                0, NULL, NOW(), NOW()
            )
        ");
        $insDraft->execute([
            $userId,
            $vehicleId > 0 ? $vehicleId : null,
            $prev['nama_lengkap'], $prev['nik'], $prev['tempat_lahir'], $prev['tanggal_lahir'], $prev['jenis_kelamin'],
            $prev['status_pernikahan'], $prev['agama'], $prev['pendidikan'], $prev['nama_ibu_kandung'],
            $prev['alamat_lengkap'], $prev['kelurahan'], $prev['kecamatan'], $prev['kota'], $prev['provinsi'], $prev['kode_pos'],
            $prev['status_tempat_tinggal'], $prev['lama_tinggal_tahun'],
            $prev['tidak_ada_cicilan_lain'], $prev['total_plafon_cicilan_lain'], $prev['cicilan_bulanan_lain'], $prev['saldo_outstanding'], $prev['kolektibilitas'],
            $prev['jenis_pekerjaan'], $prev['nama_perusahaan'], $prev['sektor_usaha'], $prev['lama_bekerja_tahun'], $prev['lama_bekerja_bulan'],
            $prev['penghasilan_bulanan'], $prev['penghasilan_lain'], $prev['jumlah_tanggungan'],
        ]);
    } else {
        $insDraft = $pdo->prepare("INSERT INTO credit_applications (user_id, vehicle_id, status, nama_lengkap, created_at, updated_at) VALUES (?, ?, 'draft', ?, NOW(), NOW())");
        $insDraft->execute([$userId, $vehicleId > 0 ? $vehicleId : null, $userAcc['name'] ?? null]);
    }
    $newAppId = (int)$pdo->lastInsertId();
    $appStmt2 = $pdo->prepare("SELECT * FROM credit_applications WHERE id = ?");
    $appStmt2->execute([$newAppId]);
    $app = $appStmt2->fetch(PDO::FETCH_ASSOC);
}

$appId = (int)$app['id'];
$app['nik_plain'] = ca_decrypt($app['nik']);
$app['nama_ibu_plain'] = ca_decrypt($app['nama_ibu_kandung']);
$docsMap = ca_get_application_documents($pdo, $appId);

$labels = ca_labels();
$minAge = (int)credit_app_config('min_age', 21);

$step = (int)($_GET['step'] ?? $_POST['current_step'] ?? 1);
if ($step < 1 || $step > 5) {
    $step = 1;
}

$fieldErrors = [];

$validateStepData = function ($stepNum, $data, $docs) use ($labels, $minAge) {
    $errs = [];
    if ($stepNum === 1) {
        $nama = trim((string)($data['nama_lengkap'] ?? ''));
        $nik = preg_replace('/\D/', '', (string)($data['nik'] ?? ''));
        $tLahir = trim((string)($data['tempat_lahir'] ?? ''));
        $tglLahir = trim((string)($data['tanggal_lahir'] ?? ''));
        $jk = $data['jenis_kelamin'] ?? '';
        $sp = $data['status_pernikahan'] ?? '';
        $pend = $data['pendidikan'] ?? '';
        $ibu = trim((string)($data['nama_ibu_kandung'] ?? ''));

        if ($nama === '' || mb_strlen($nama) > 150) $errs['nama_lengkap'] = 'Nama lengkap wajib diisi (maksimal 150 karakter).';
        if (!preg_match('/^\d{16}$/', $nik)) $errs['nik'] = 'NIK wajib tepat 16 digit angka.';
        if ($tLahir === '' || mb_strlen($tLahir) > 100) $errs['tempat_lahir'] = 'Tempat lahir wajib diisi.';
        if (!validate_date($tglLahir)) {
            $errs['tanggal_lahir'] = 'Tanggal lahir tidak valid.';
        } else {
            $age = ca_calculate_age($tglLahir);
            if ($age < $minAge) {
                $errs['tanggal_lahir'] = "Usia pemohon minimal {$minAge} tahun.";
            }
        }
        if (!in_array($jk, ['L', 'P'], true)) $errs['jenis_kelamin'] = 'Pilih jenis kelamin.';
        if (!isset($labels['status_pernikahan'][$sp])) $errs['status_pernikahan'] = 'Pilih status pernikahan.';
        if (!isset($labels['pendidikan'][$pend])) $errs['pendidikan'] = 'Pilih pendidikan terakhir.';
        if ($ibu === '' || mb_strlen($ibu) > 150) $errs['nama_ibu_kandung'] = 'Nama ibu kandung wajib diisi.';
    } elseif ($stepNum === 2) {
        $alamat = trim((string)($data['alamat_lengkap'] ?? ''));
        $kel = trim((string)($data['kelurahan'] ?? ''));
        $kec = trim((string)($data['kecamatan'] ?? ''));
        $kota = trim((string)($data['kota'] ?? ''));
        $prov = trim((string)($data['provinsi'] ?? ''));
        $kodePos = trim((string)($data['kode_pos'] ?? ''));
        $stt = $data['status_tempat_tinggal'] ?? '';
        $lama = $data['lama_tinggal_tahun'] ?? '';

        if ($alamat === '' || mb_strlen($alamat) > 500) $errs['alamat_lengkap'] = 'Alamat lengkap wajib diisi (maks. 500 karakter).';
        if ($kel === '' || mb_strlen($kel) > 100) $errs['kelurahan'] = 'Kelurahan wajib diisi.';
        if ($kec === '' || mb_strlen($kec) > 100) $errs['kecamatan'] = 'Kecamatan wajib diisi.';
        if ($kota === '' || mb_strlen($kota) > 100) $errs['kota'] = 'Kota/Kabupaten wajib diisi.';
        if ($prov === '' || mb_strlen($prov) > 100) $errs['provinsi'] = 'Provinsi wajib diisi.';
        if (!preg_match('/^\d{5}$/', $kodePos)) $errs['kode_pos'] = 'Kode pos wajib 5 digit angka.';
        if (!isset($labels['status_tempat_tinggal'][$stt])) $errs['status_tempat_tinggal'] = 'Pilih status tempat tinggal.';
        if ($lama === '' || !is_numeric($lama) || (int)$lama < 0 || (int)$lama > 100) $errs['lama_tinggal_tahun'] = 'Lama tinggal tidak valid (0-100 tahun).';
    } elseif ($stepNum === 3) {
        $noOther = !empty($data['tidak_ada_cicilan_lain']);
        if (!$noOther) {
            $plafon = ca_clean_rupiah($data['total_plafon_cicilan_lain'] ?? 0);
            $cicilan = ca_clean_rupiah($data['cicilan_bulanan_lain'] ?? 0);
            $saldo = ca_clean_rupiah($data['saldo_outstanding'] ?? 0);
            $kol = $data['kolektibilitas'] ?? '';
            if ($plafon < 0) $errs['total_plafon_cicilan_lain'] = 'Total plafon cicilan tidak valid.';
            if ($cicilan < 0) $errs['cicilan_bulanan_lain'] = 'Cicilan bulanan lain tidak valid.';
            if ($saldo < 0) $errs['saldo_outstanding'] = 'Saldo outstanding tidak valid.';
            if (!isset($labels['kolektibilitas'][$kol])) $errs['kolektibilitas'] = 'Pilih status kolektibilitas (KOL 1 - KOL 5).';
        }
    } elseif ($stepNum === 4) {
        $jp = $data['jenis_pekerjaan'] ?? '';
        $perusahaan = trim((string)($data['nama_perusahaan'] ?? ''));
        $sektor = trim((string)($data['sektor_usaha'] ?? ''));
        $lbt = $data['lama_bekerja_tahun'] ?? '';
        $lbb = $data['lama_bekerja_bulan'] ?? '';
        $gaji = ca_clean_rupiah($data['penghasilan_bulanan'] ?? 0);
        $lain = ca_clean_rupiah($data['penghasilan_lain'] ?? 0);
        $tanggungan = $data['jumlah_tanggungan'] ?? '';

        if (!isset($labels['jenis_pekerjaan'][$jp])) $errs['jenis_pekerjaan'] = 'Pilih jenis pekerjaan.';
        if ($perusahaan === '' || mb_strlen($perusahaan) > 150) $errs['nama_perusahaan'] = 'Nama perusahaan / usaha wajib diisi.';
        if ($sektor === '' || !in_array($sektor, $labels['sektor_usaha'], true)) $errs['sektor_usaha'] = 'Pilih sektor usaha.';
        if ($lbt === '' || !is_numeric($lbt) || (int)$lbt < 0 || (int)$lbt > 60) $errs['lama_bekerja_tahun'] = 'Lama bekerja (tahun) wajib antara 0-60.';
        if ($lbb === '' || !is_numeric($lbb) || (int)$lbb < 0 || (int)$lbb > 11) $errs['lama_bekerja_bulan'] = 'Lama bekerja (bulan) wajib antara 0-11.';
        if ($gaji <= 0) $errs['penghasilan_bulanan'] = 'Penghasilan per bulan wajib lebih dari Rp 0.';
        if ($lain < 0) $errs['penghasilan_lain'] = 'Penghasilan lain tidak valid.';
        if ($tanggungan === '' || !is_numeric($tanggungan) || (int)$tanggungan < 0 || (int)$tanggungan > 30) $errs['jumlah_tanggungan'] = 'Jumlah tanggungan wajib antara 0-30.';
    } elseif ($stepNum === 5) {
        foreach ($labels['dokumen'] as $docKey => $docMeta) {
            if ($docMeta['required'] && empty($docs[$docKey])) {
                $errs['doc_' . $docKey] = 'Dokumen ' . $docMeta['label'] . ' wajib diunggah.';
            }
        }
    }
    return $errs;
};

// Handle POST: save draft on step change, upload docs, or final submit
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $curStep = (int)($_POST['current_step'] ?? $step);
    $navAction = $_POST['nav_action'] ?? 'next';
    $targetStep = isset($_POST['target_step']) ? (int)$_POST['target_step'] : ($curStep + 1);

    // Save posted step fields into DB (draft auto-save)
    if ($curStep === 1) {
        $nama = mb_substr(trim((string)($_POST['nama_lengkap'] ?? '')), 0, 150);
        $nikDigits = preg_replace('/\D/', '', (string)($_POST['nik'] ?? ''));
        $tLahir = mb_substr(trim((string)($_POST['tempat_lahir'] ?? '')), 0, 100);
        $tglLahir = trim((string)($_POST['tanggal_lahir'] ?? ''));
        $jk = in_array($_POST['jenis_kelamin'] ?? '', ['L', 'P'], true) ? $_POST['jenis_kelamin'] : null;
        $sp = isset($labels['status_pernikahan'][$_POST['status_pernikahan'] ?? '']) ? $_POST['status_pernikahan'] : null;
        $agama = mb_substr(trim((string)($_POST['agama'] ?? '')), 0, 50) ?: null;
        $pend = isset($labels['pendidikan'][$_POST['pendidikan'] ?? '']) ? $_POST['pendidikan'] : null;
        $ibu = mb_substr(trim((string)($_POST['nama_ibu_kandung'] ?? '')), 0, 150);

        $nikEnc = $nikDigits !== '' ? ca_encrypt($nikDigits) : $app['nik'];
        $ibuEnc = $ibu !== '' ? ca_encrypt($ibu) : $app['nama_ibu_kandung'];

        $upd = $pdo->prepare("
            UPDATE credit_applications
            SET nama_lengkap = ?, nik = ?, tempat_lahir = ?, tanggal_lahir = ?, jenis_kelamin = ?, status_pernikahan = ?, agama = ?, pendidikan = ?, nama_ibu_kandung = ?, updated_at = NOW()
            WHERE id = ? AND user_id = ?
        ");
        $upd->execute([
            $nama ?: null,
            $nikEnc,
            $tLahir ?: null,
            validate_date($tglLahir) ? $tglLahir : null,
            $jk,
            $sp,
            $agama,
            $pend,
            $ibuEnc,
            $appId,
            $userId,
        ]);

        // Refresh in-memory values for validation display
        $app['nama_lengkap'] = $nama;
        $app['nik_plain'] = $nikDigits;
        $app['tempat_lahir'] = $tLahir;
        $app['tanggal_lahir'] = $tglLahir;
        $app['jenis_kelamin'] = $jk;
        $app['status_pernikahan'] = $sp;
        $app['agama'] = $agama;
        $app['pendidikan'] = $pend;
        $app['nama_ibu_plain'] = $ibu;
    } elseif ($curStep === 2) {
        $alamat = mb_substr(trim((string)($_POST['alamat_lengkap'] ?? '')), 0, 500);
        $kel = mb_substr(trim((string)($_POST['kelurahan'] ?? '')), 0, 100);
        $kec = mb_substr(trim((string)($_POST['kecamatan'] ?? '')), 0, 100);
        $kota = mb_substr(trim((string)($_POST['kota'] ?? '')), 0, 100);
        $prov = mb_substr(trim((string)($_POST['provinsi'] ?? '')), 0, 100);
        $kodePos = mb_substr(preg_replace('/\D/', '', (string)($_POST['kode_pos'] ?? '')), 0, 10);
        $stt = isset($labels['status_tempat_tinggal'][$_POST['status_tempat_tinggal'] ?? '']) ? $_POST['status_tempat_tinggal'] : null;
        $lama = is_numeric($_POST['lama_tinggal_tahun'] ?? '') ? max(0, (int)$_POST['lama_tinggal_tahun']) : null;

        $upd = $pdo->prepare("
            UPDATE credit_applications
            SET alamat_lengkap = ?, kelurahan = ?, kecamatan = ?, kota = ?, provinsi = ?, kode_pos = ?, status_tempat_tinggal = ?, lama_tinggal_tahun = ?, updated_at = NOW()
            WHERE id = ? AND user_id = ?
        ");
        $upd->execute([$alamat ?: null, $kel ?: null, $kec ?: null, $kota ?: null, $prov ?: null, $kodePos ?: null, $stt, $lama, $appId, $userId]);

        $app['alamat_lengkap'] = $alamat;
        $app['kelurahan'] = $kel;
        $app['kecamatan'] = $kec;
        $app['kota'] = $kota;
        $app['provinsi'] = $prov;
        $app['kode_pos'] = $kodePos;
        $app['status_tempat_tinggal'] = $stt;
        $app['lama_tinggal_tahun'] = $lama;
    } elseif ($curStep === 3) {
        $noOther = !empty($_POST['tidak_ada_cicilan_lain']) ? 1 : 0;
        $plafon = $noOther ? 0.0 : ca_clean_rupiah($_POST['total_plafon_cicilan_lain'] ?? 0);
        $cicilan = $noOther ? 0.0 : ca_clean_rupiah($_POST['cicilan_bulanan_lain'] ?? 0);
        $saldo = $noOther ? 0.0 : ca_clean_rupiah($_POST['saldo_outstanding'] ?? 0);
        $kol = (!$noOther && isset($labels['kolektibilitas'][$_POST['kolektibilitas'] ?? ''])) ? $_POST['kolektibilitas'] : null;

        $upd = $pdo->prepare("
            UPDATE credit_applications
            SET tidak_ada_cicilan_lain = ?, total_plafon_cicilan_lain = ?, cicilan_bulanan_lain = ?, saldo_outstanding = ?, kolektibilitas = ?, updated_at = NOW()
            WHERE id = ? AND user_id = ?
        ");
        $upd->execute([$noOther, $plafon, $cicilan, $saldo, $kol, $appId, $userId]);

        $app['tidak_ada_cicilan_lain'] = $noOther;
        $app['total_plafon_cicilan_lain'] = $plafon;
        $app['cicilan_bulanan_lain'] = $cicilan;
        $app['saldo_outstanding'] = $saldo;
        $app['kolektibilitas'] = $kol;
    } elseif ($curStep === 4) {
        $jp = isset($labels['jenis_pekerjaan'][$_POST['jenis_pekerjaan'] ?? '']) ? $_POST['jenis_pekerjaan'] : null;
        $perusahaan = mb_substr(trim((string)($_POST['nama_perusahaan'] ?? '')), 0, 150);
        $sektor = in_array($_POST['sektor_usaha'] ?? '', $labels['sektor_usaha'], true) ? $_POST['sektor_usaha'] : null;
        $lbt = is_numeric($_POST['lama_bekerja_tahun'] ?? '') ? max(0, (int)$_POST['lama_bekerja_tahun']) : null;
        $lbb = is_numeric($_POST['lama_bekerja_bulan'] ?? '') ? max(0, min(11, (int)$_POST['lama_bekerja_bulan'])) : null;
        $gaji = ca_clean_rupiah($_POST['penghasilan_bulanan'] ?? 0);
        $lain = ca_clean_rupiah($_POST['penghasilan_lain'] ?? 0);
        $tanggungan = is_numeric($_POST['jumlah_tanggungan'] ?? '') ? max(0, (int)$_POST['jumlah_tanggungan']) : 0;

        $upd = $pdo->prepare("
            UPDATE credit_applications
            SET jenis_pekerjaan = ?, nama_perusahaan = ?, sektor_usaha = ?, lama_bekerja_tahun = ?, lama_bekerja_bulan = ?, penghasilan_bulanan = ?, penghasilan_lain = ?, jumlah_tanggungan = ?, updated_at = NOW()
            WHERE id = ? AND user_id = ?
        ");
        $upd->execute([$jp, $perusahaan ?: null, $sektor, $lbt, $lbb, $gaji, $lain, $tanggungan, $appId, $userId]);

        $app['jenis_pekerjaan'] = $jp;
        $app['nama_perusahaan'] = $perusahaan;
        $app['sektor_usaha'] = $sektor;
        $app['lama_bekerja_tahun'] = $lbt;
        $app['lama_bekerja_bulan'] = $lbb;
        $app['penghasilan_bulanan'] = $gaji;
        $app['penghasilan_lain'] = $lain;
        $app['jumlah_tanggungan'] = $tanggungan;
    } elseif ($curStep === 5) {
        // Process any uploaded files on Step 5
        foreach ($labels['dokumen'] as $docKey => $docMeta) {
            if (!empty($_FILES['doc_' . $docKey]['name'])) {
                $res = ca_store_uploaded_document($pdo, $appId, $docKey, $_FILES['doc_' . $docKey]);
                if ($res !== true) {
                    $fieldErrors['doc_' . $docKey] = $res;
                }
            }
        }
        $docsMap = ca_get_application_documents($pdo, $appId);
    }

    // Navigation & Final Submission handling
    if ($navAction === 'prev' || $navAction === 'jump') {
        $go = max(1, min(5, $targetStep));
        redirect('/user/credit-application.php?' . $buildQuery(['step' => $go]));
    } elseif ($navAction === 'upload_docs') {
        $step = 5;
        if (empty($fieldErrors)) {
            flash('success', 'Dokumen berhasil diunggah ke penyimpanan aman.');
            redirect('/user/credit-application.php?' . $buildQuery(['step' => 5]));
        }
    } elseif ($navAction === 'next') {
        $postMap = $_POST;
        $fieldErrors = $validateStepData($curStep, $postMap, $docsMap);
        if (empty($fieldErrors)) {
            $nextStep = min(5, $curStep + 1);
            redirect('/user/credit-application.php?' . $buildQuery(['step' => $nextStep]));
        } else {
            $step = $curStep;
        }
    } elseif ($navAction === 'submit_final') {
        // Validate all 5 steps + 2 checkboxes
        $allErrs = [];
        $dataForCheck1 = [
            'nama_lengkap' => $app['nama_lengkap'],
            'nik' => $app['nik_plain'],
            'tempat_lahir' => $app['tempat_lahir'],
            'tanggal_lahir' => $app['tanggal_lahir'],
            'jenis_kelamin' => $app['jenis_kelamin'],
            'status_pernikahan' => $app['status_pernikahan'],
            'pendidikan' => $app['pendidikan'],
            'nama_ibu_kandung' => $app['nama_ibu_plain'],
        ];
        $dataForCheck2 = [
            'alamat_lengkap' => $app['alamat_lengkap'],
            'kelurahan' => $app['kelurahan'],
            'kecamatan' => $app['kecamatan'],
            'kota' => $app['kota'],
            'provinsi' => $app['provinsi'],
            'kode_pos' => $app['kode_pos'],
            'status_tempat_tinggal' => $app['status_tempat_tinggal'],
            'lama_tinggal_tahun' => $app['lama_tinggal_tahun'],
        ];
        $dataForCheck3 = [
            'tidak_ada_cicilan_lain' => $app['tidak_ada_cicilan_lain'],
            'total_plafon_cicilan_lain' => $app['total_plafon_cicilan_lain'],
            'cicilan_bulanan_lain' => $app['cicilan_bulanan_lain'],
            'saldo_outstanding' => $app['saldo_outstanding'],
            'kolektibilitas' => $app['kolektibilitas'],
        ];
        $dataForCheck4 = [
            'jenis_pekerjaan' => $app['jenis_pekerjaan'],
            'nama_perusahaan' => $app['nama_perusahaan'],
            'sektor_usaha' => $app['sektor_usaha'],
            'lama_bekerja_tahun' => $app['lama_bekerja_tahun'],
            'lama_bekerja_bulan' => $app['lama_bekerja_bulan'],
            'penghasilan_bulanan' => $app['penghasilan_bulanan'],
            'penghasilan_lain' => $app['penghasilan_lain'],
            'jumlah_tanggungan' => $app['jumlah_tanggungan'],
        ];

        $e1 = $validateStepData(1, $dataForCheck1, $docsMap);
        $e2 = $validateStepData(2, $dataForCheck2, $docsMap);
        $e3 = $validateStepData(3, $dataForCheck3, $docsMap);
        $e4 = $validateStepData(4, $dataForCheck4, $docsMap);
        $e5 = $validateStepData(5, [], $docsMap);

        $chkBenar = !empty($_POST['agree_data_benar']);
        $chkProses = !empty($_POST['agree_pemrosesan']);
        if (!$chkBenar) $fieldErrors['agree_data_benar'] = 'Anda wajib menyatakan data yang diisi benar.';
        if (!$chkProses) $fieldErrors['agree_pemrosesan'] = 'Anda wajib menyetujui pemrosesan data pribadi untuk pengajuan kredit.';

        $allErrs = array_merge($e1, $e2, $e3, $e4, $e5, $fieldErrors);
        if (empty($allErrs)) {
            $pdo->prepare("UPDATE credit_applications SET status = 'lengkap', persetujuan_data = 1, persetujuan_at = NOW(), updated_at = NOW() WHERE id = ? AND user_id = ?")
                ->execute([$appId, $userId]);
            log_activity($userId, 'complete_credit_application', 'credit_applications', $appId, "User melengkapi Data Aplikasi Kredit #{$appId}");
            flash('success', 'Data Aplikasi Kredit berhasil dilengkapi! Silakan tinjau dan kirim pengajuan pembelian Anda.');
            redirect('/user/purchase-create.php?' . $buildQuery());
        } else {
            $fieldErrors = $allErrs;
            $step = 5;
        }
    }
}

// Compute completion status per step (for green checkmarks)
$stepComplete = [
    1 => empty($validateStepData(1, [
        'nama_lengkap' => $app['nama_lengkap'],
        'nik' => $app['nik_plain'],
        'tempat_lahir' => $app['tempat_lahir'],
        'tanggal_lahir' => $app['tanggal_lahir'],
        'jenis_kelamin' => $app['jenis_kelamin'],
        'status_pernikahan' => $app['status_pernikahan'],
        'pendidikan' => $app['pendidikan'],
        'nama_ibu_kandung' => $app['nama_ibu_plain'],
    ], $docsMap)),
    2 => empty($validateStepData(2, [
        'alamat_lengkap' => $app['alamat_lengkap'],
        'kelurahan' => $app['kelurahan'],
        'kecamatan' => $app['kecamatan'],
        'kota' => $app['kota'],
        'provinsi' => $app['provinsi'],
        'kode_pos' => $app['kode_pos'],
        'status_tempat_tinggal' => $app['status_tempat_tinggal'],
        'lama_tinggal_tahun' => $app['lama_tinggal_tahun'],
    ], $docsMap)),
    3 => ($app['tidak_ada_cicilan_lain'] == 1 || !empty($app['kolektibilitas'])) && empty($validateStepData(3, [
        'tidak_ada_cicilan_lain' => $app['tidak_ada_cicilan_lain'],
        'total_plafon_cicilan_lain' => $app['total_plafon_cicilan_lain'],
        'cicilan_bulanan_lain' => $app['cicilan_bulanan_lain'],
        'saldo_outstanding' => $app['saldo_outstanding'],
        'kolektibilitas' => $app['kolektibilitas'],
    ], $docsMap)),
    4 => empty($validateStepData(4, [
        'jenis_pekerjaan' => $app['jenis_pekerjaan'],
        'nama_perusahaan' => $app['nama_perusahaan'],
        'sektor_usaha' => $app['sektor_usaha'],
        'lama_bekerja_tahun' => $app['lama_bekerja_tahun'],
        'lama_bekerja_bulan' => $app['lama_bekerja_bulan'],
        'penghasilan_bulanan' => $app['penghasilan_bulanan'],
        'penghasilan_lain' => $app['penghasilan_lain'],
        'jumlah_tanggungan' => $app['jumlah_tanggungan'],
    ], $docsMap)),
    5 => empty($validateStepData(5, [], $docsMap)) && !empty($app['persetujuan_data']),
];

$sidebarTitle = 'User Panel';
$sidebarMenu = [
    ['url' => '/user/dashboard.php', 'label' => 'Dashboard', 'icon' => 'dashboard'],
    ['url' => '/user/simulations.php', 'label' => 'Simulasi Saya', 'icon' => 'percent'],
    ['url' => '/user/purchases.php', 'label' => 'Pengajuan Pembelian', 'icon' => 'cart'],
    ['url' => '/user/trade-ins.php', 'label' => 'Trade-In', 'icon' => 'swap'],
    ['url' => '/user/service-bookings.php', 'label' => 'Booking Servis', 'icon' => 'wrench'],
    ['url' => '/user/profile.php', 'label' => 'Profil', 'icon' => 'user'],
];
$pageTitle = 'Data Aplikasi Kredit';
require_once __DIR__ . '/../includes/header.php';
?>

<style>
.ca-grid { display: grid; grid-template-columns: minmax(0, 1fr) 340px; gap: 24px; align-items: start; }
.ca-sticky-summary { position: sticky; top: 88px; }
.ca-stepper { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; margin-bottom: 24px; }
.ca-step-pill { display: flex; align-items: center; gap: 10px; padding: 12px; border-radius: var(--radius-md); border: 1px solid var(--border); background: var(--white); text-decoration: none; color: var(--text-muted); transition: all 0.2s ease; }
.ca-step-pill.active { border-color: var(--primary); background: var(--surface-blue); color: var(--primary); font-weight: 700; }
.ca-step-pill.done { border-color: var(--success); color: var(--secondary); }
.ca-step-num { width: 28px; height: 28px; border-radius: 50%; display: flex; align-items: center; justify-content: center; font-size: 12px; font-weight: 700; background: var(--surface-low); color: var(--secondary); flex-shrink: 0; }
.ca-step-pill.active .ca-step-num { background: var(--primary); color: var(--white); }
.ca-step-pill.done .ca-step-num { background: var(--success); color: var(--white); }
.ca-step-text { font-size: 12px; line-height: 1.3; font-weight: 600; }
.ca-form-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
.ca-col-span-2 { grid-column: span 2; }
.ca-req-dot { color: var(--danger); font-weight: 700; }
.ca-inline-err { color: var(--danger); font-size: 12px; font-weight: 600; margin-top: 4px; }
.ca-review-section { border: 1px solid var(--border); border-radius: var(--radius); padding: 16px; background: var(--surface); margin-bottom: 14px; }
.ca-review-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
.ca-review-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 16px; font-size: 13px; }
.ca-doc-row { border: 1px solid var(--border); border-radius: var(--radius); padding: 14px; background: var(--surface); margin-bottom: 12px; }
.ca-wizard-actions { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-top: 24px; padding-top: 18px; border-top: 1px solid var(--border); }

@media (max-width: 991px) {
    .ca-grid { grid-template-columns: 1fr; }
    .ca-sticky-summary { position: static; order: -1; }
    .ca-stepper { grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 6px; }
    .ca-step-text { display: none; }
    .ca-step-pill { justify-content: center; padding: 10px 6px; }
}
@media (max-width: 767px) {
    .ca-form-grid, .ca-review-grid { grid-template-columns: 1fr; }
    .ca-col-span-2 { grid-column: span 1; }
    .ca-wizard-actions {
        position: sticky;
        bottom: 0;
        left: 0;
        right: 0;
        background: var(--white);
        border-top: 1px solid var(--border-strong);
        padding: 12px 16px;
        margin: 20px -16px -16px;
        z-index: 20;
        box-shadow: var(--shadow-md);
    }
    .ca-wizard-actions .btn { flex: 1; justify-content: center; }
}
</style>

<div class="dashboard-layout">
    <?php require_once __DIR__ . '/../includes/sidebar.php'; ?>
    <div class="dashboard-main">
        <?php require_once __DIR__ . '/../includes/dashboard_header.php'; ?>
        <div class="dashboard-content">
            <?php require_once __DIR__ . '/../includes/alerts.php'; ?>

            <?php if ($isPrefilledFromHistory): ?>
                <div class="alert alert-info">
                    Data pribadi, tempat tinggal, dan pekerjaan diisi otomatis dari aplikasi Anda sebelumnya. Harap periksa kembali dan unggah ulang seluruh dokumen pendukung.
                </div>
            <?php endif; ?>

            <?php if (!empty($fieldErrors)): ?>
                <div class="alert alert-error">
                    <strong>Mohon periksa kembali data Anda:</strong>
                    <ul style="margin:6px 0 0;padding-left:18px;">
                        <?php foreach ($fieldErrors as $msg): ?>
                            <li><?= e($msg) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <!-- Stepper 5 Langkah -->
            <div class="ca-stepper" role="navigation" aria-label="Progres Data Aplikasi Kredit">
                <?php
                    $stepTitles = [
                        1 => 'Data Pribadi',
                        2 => 'Tempat Tinggal',
                        3 => 'Riwayat Keuangan',
                        4 => 'Pekerjaan',
                        5 => 'Dokumen & Kirim',
                    ];
                ?>
                <?php foreach ($stepTitles as $num => $lbl): ?>
                    <?php
                        $isDone = !empty($stepComplete[$num]);
                        $isCurr = ($step === $num);
                        $cls = $isCurr ? 'active' : ($isDone ? 'done' : '');
                    ?>
                    <a href="?<?= e($buildQuery(['step' => $num])) ?>" class="ca-step-pill <?= $cls ?>">
                        <span class="ca-step-num">
                            <?php if ($isDone && !$isCurr): ?>
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><polyline points="20 6 9 17 4 12"/></svg>
                            <?php else: ?>
                                <?= $num ?>
                            <?php endif; ?>
                        </span>
                        <span class="ca-step-text"><?= $num ?>. <?= e($lbl) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="ca-grid">
                <div>
                    <form method="POST" action="?<?= e($buildQuery(['step' => $step])) ?>" enctype="multipart/form-data" id="creditAppForm" novalidate>
                        <?= csrf_field() ?>
                        <input type="hidden" name="current_step" value="<?= $step ?>">

                        <div class="card">
                            <div class="card-header d-flex justify-content-between align-items-center">
                                <h2 style="margin:0;font-size:17px;font-weight:700;color:var(--secondary);display:flex;align-items:center;gap:8px;">
                                    <span class="badge badge-primary">Langkah <?= $step ?> / 5</span>
                                    <span><?= e($stepTitles[$step]) ?></span>
                                </h2>
                                <span style="font-size:12px;color:var(--text-muted);">Draft tersimpan otomatis saat berpindah langkah</span>
                            </div>
                            <div class="card-body">
                                <?php if ($step === 1): ?>
                                    <div class="ca-form-grid">
                                        <div class="form-group ca-col-span-2">
                                            <label class="form-label" for="nama_lengkap">Nama Lengkap (Sesuai KTP) <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="nama_lengkap" name="nama_lengkap" maxlength="150" class="form-control<?= isset($fieldErrors['nama_lengkap']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['nama_lengkap'] ?? $app['nama_lengkap']) ?>" required>
                                            <?php if (isset($fieldErrors['nama_lengkap'])): ?><div class="ca-inline-err"><?= e($fieldErrors['nama_lengkap']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="nik">NIK (16 Digit Angka) <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="nik" name="nik" maxlength="16" inputmode="numeric" class="form-control<?= isset($fieldErrors['nik']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['nik'] ?? $app['nik_plain']) ?>" placeholder="Contoh: 3201010101900001" required>
                                            <div class="ca-inline-err" id="err_nik"><?= isset($fieldErrors['nik']) ? e($fieldErrors['nik']) : '' ?></div>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="nama_ibu_kandung">Nama Ibu Kandung <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="nama_ibu_kandung" name="nama_ibu_kandung" maxlength="150" class="form-control<?= isset($fieldErrors['nama_ibu_kandung']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['nama_ibu_kandung'] ?? $app['nama_ibu_plain']) ?>" required>
                                            <?php if (isset($fieldErrors['nama_ibu_kandung'])): ?><div class="ca-inline-err"><?= e($fieldErrors['nama_ibu_kandung']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="tempat_lahir">Tempat Lahir <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="tempat_lahir" name="tempat_lahir" maxlength="100" class="form-control<?= isset($fieldErrors['tempat_lahir']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['tempat_lahir'] ?? $app['tempat_lahir']) ?>" required>
                                            <?php if (isset($fieldErrors['tempat_lahir'])): ?><div class="ca-inline-err"><?= e($fieldErrors['tempat_lahir']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="tanggal_lahir">Tanggal Lahir (Usia Min. <?= $minAge ?> Tahun) <span class="ca-req-dot">*</span></label>
                                            <input type="date" id="tanggal_lahir" name="tanggal_lahir" class="form-control<?= isset($fieldErrors['tanggal_lahir']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['tanggal_lahir'] ?? $app['tanggal_lahir']) ?>" required>
                                            <div class="ca-inline-err" id="err_tanggal_lahir"><?= isset($fieldErrors['tanggal_lahir']) ? e($fieldErrors['tanggal_lahir']) : '' ?></div>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="jenis_kelamin">Jenis Kelamin <span class="ca-req-dot">*</span></label>
                                            <?php $valJk = $_POST['jenis_kelamin'] ?? $app['jenis_kelamin']; ?>
                                            <select id="jenis_kelamin" name="jenis_kelamin" class="form-control<?= isset($fieldErrors['jenis_kelamin']) ? ' is-invalid' : '' ?>" required>
                                                <option value="">-- Pilih --</option>
                                                <option value="L" <?= $valJk === 'L' ? 'selected' : '' ?>>Laki-laki</option>
                                                <option value="P" <?= $valJk === 'P' ? 'selected' : '' ?>>Perempuan</option>
                                            </select>
                                            <?php if (isset($fieldErrors['jenis_kelamin'])): ?><div class="ca-inline-err"><?= e($fieldErrors['jenis_kelamin']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="status_pernikahan">Status Pernikahan <span class="ca-req-dot">*</span></label>
                                            <?php $valSp = $_POST['status_pernikahan'] ?? $app['status_pernikahan']; ?>
                                            <select id="status_pernikahan" name="status_pernikahan" class="form-control<?= isset($fieldErrors['status_pernikahan']) ? ' is-invalid' : '' ?>" required>
                                                <option value="">-- Pilih --</option>
                                                <?php foreach ($labels['status_pernikahan'] as $k => $v): ?>
                                                    <option value="<?= e($k) ?>" <?= $valSp === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if (isset($fieldErrors['status_pernikahan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['status_pernikahan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="pendidikan">Pendidikan Terakhir <span class="ca-req-dot">*</span></label>
                                            <?php $valPend = $_POST['pendidikan'] ?? $app['pendidikan']; ?>
                                            <select id="pendidikan" name="pendidikan" class="form-control<?= isset($fieldErrors['pendidikan']) ? ' is-invalid' : '' ?>" required>
                                                <option value="">-- Pilih --</option>
                                                <?php foreach ($labels['pendidikan'] as $k => $v): ?>
                                                    <option value="<?= e($k) ?>" <?= $valPend === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if (isset($fieldErrors['pendidikan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['pendidikan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="agama">Agama (Opsional)</label>
                                            <input type="text" id="agama" name="agama" maxlength="50" class="form-control" value="<?= e($_POST['agama'] ?? $app['agama']) ?>" placeholder="Opsional">
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label">Email Akun (Read-only)</label>
                                            <input type="text" class="form-control" value="<?= e($userAcc['email'] ?? '') ?>" readonly disabled>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label">No. Telepon Akun (Read-only)</label>
                                            <input type="text" class="form-control" value="<?= e($userAcc['phone'] ?? '-') ?>" readonly disabled>
                                        </div>
                                    </div>

                                <?php elseif ($step === 2): ?>
                                    <div class="ca-form-grid">
                                        <div class="form-group ca-col-span-2">
                                            <label class="form-label" for="alamat_lengkap">Alamat Lengkap Domisili <span class="ca-req-dot">*</span></label>
                                            <textarea id="alamat_lengkap" name="alamat_lengkap" rows="3" maxlength="500" class="form-control<?= isset($fieldErrors['alamat_lengkap']) ? ' is-invalid' : '' ?>" required><?= e($_POST['alamat_lengkap'] ?? $app['alamat_lengkap']) ?></textarea>
                                            <?php if (isset($fieldErrors['alamat_lengkap'])): ?><div class="ca-inline-err"><?= e($fieldErrors['alamat_lengkap']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="kelurahan">Kelurahan / Desa <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="kelurahan" name="kelurahan" maxlength="100" class="form-control<?= isset($fieldErrors['kelurahan']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['kelurahan'] ?? $app['kelurahan']) ?>" required>
                                            <?php if (isset($fieldErrors['kelurahan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['kelurahan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="kecamatan">Kecamatan <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="kecamatan" name="kecamatan" maxlength="100" class="form-control<?= isset($fieldErrors['kecamatan']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['kecamatan'] ?? $app['kecamatan']) ?>" required>
                                            <?php if (isset($fieldErrors['kecamatan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['kecamatan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="kota">Kota / Kabupaten <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="kota" name="kota" maxlength="100" class="form-control<?= isset($fieldErrors['kota']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['kota'] ?? $app['kota']) ?>" required>
                                            <?php if (isset($fieldErrors['kota'])): ?><div class="ca-inline-err"><?= e($fieldErrors['kota']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="provinsi">Provinsi <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="provinsi" name="provinsi" maxlength="100" class="form-control<?= isset($fieldErrors['provinsi']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['provinsi'] ?? $app['provinsi']) ?>" required>
                                            <?php if (isset($fieldErrors['provinsi'])): ?><div class="ca-inline-err"><?= e($fieldErrors['provinsi']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="kode_pos">Kode Pos (5 Digit) <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="kode_pos" name="kode_pos" maxlength="5" inputmode="numeric" class="form-control<?= isset($fieldErrors['kode_pos']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['kode_pos'] ?? $app['kode_pos']) ?>" required>
                                            <?php if (isset($fieldErrors['kode_pos'])): ?><div class="ca-inline-err"><?= e($fieldErrors['kode_pos']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="lama_tinggal_tahun">Lama Tinggal (Tahun) <span class="ca-req-dot">*</span></label>
                                            <input type="number" id="lama_tinggal_tahun" name="lama_tinggal_tahun" min="0" max="100" class="form-control<?= isset($fieldErrors['lama_tinggal_tahun']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['lama_tinggal_tahun'] ?? $app['lama_tinggal_tahun']) ?>" required>
                                            <?php if (isset($fieldErrors['lama_tinggal_tahun'])): ?><div class="ca-inline-err"><?= e($fieldErrors['lama_tinggal_tahun']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group ca-col-span-2">
                                            <label class="form-label">Status Tempat Tinggal <span class="ca-req-dot">*</span></label>
                                            <?php $valStt = $_POST['status_tempat_tinggal'] ?? $app['status_tempat_tinggal']; ?>
                                            <div class="ca-form-grid">
                                                <?php foreach ($labels['status_tempat_tinggal'] as $k => $v): ?>
                                                    <label style="display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid var(--border);border-radius:var(--radius);background:var(--surface);cursor:pointer;">
                                                        <input type="radio" name="status_tempat_tinggal" value="<?= e($k) ?>" <?= $valStt === $k ? 'checked' : '' ?> required>
                                                        <span style="font-size:13px;font-weight:600;"><?= e($v) ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if (isset($fieldErrors['status_tempat_tinggal'])): ?><div class="ca-inline-err"><?= e($fieldErrors['status_tempat_tinggal']) ?></div><?php endif; ?>
                                        </div>
                                    </div>

                                <?php elseif ($step === 3): ?>
                                    <div class="alert alert-info" style="font-size:13px;">
                                        Data riwayat kredit ini adalah <strong>pernyataan pemohon</strong>. Pengecekan SLIK OJK resmi tetap dilakukan oleh pihak leasing rekanan pada tahap verifikasi.
                                    </div>

                                    <?php $noOtherChecked = !empty($_POST) ? !empty($_POST['tidak_ada_cicilan_lain']) : !empty($app['tidak_ada_cicilan_lain']); ?>
                                    <div class="form-group mb-4">
                                        <label style="display:flex;align-items:center;gap:10px;padding:12px 14px;border:1px solid var(--border);border-radius:var(--radius);background:var(--surface);cursor:pointer;">
                                            <input type="checkbox" id="tidak_ada_cicilan_lain" name="tidak_ada_cicilan_lain" value="1" <?= $noOtherChecked ? 'checked' : '' ?>>
                                            <span style="font-weight:700;color:var(--secondary);">Tidak ada cicilan / pinjaman aktif lain</span>
                                        </label>
                                    </div>

                                    <div class="ca-form-grid" id="cicilanFieldsWrap">
                                        <div class="form-group">
                                            <label class="form-label" for="total_plafon_cicilan_lain">Total Plafon Cicilan Lain (Rp)</label>
                                            <input type="text" id="total_plafon_cicilan_lain" name="total_plafon_cicilan_lain" inputmode="numeric" class="form-control rupiah-input cicilan-field" value="<?= e($_POST['total_plafon_cicilan_lain'] ?? number_format((float)$app['total_plafon_cicilan_lain'], 0, ',', '.')) ?>">
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="cicilan_bulanan_lain">Cicilan Bulanan Lain (Rp)</label>
                                            <input type="text" id="cicilan_bulanan_lain" name="cicilan_bulanan_lain" inputmode="numeric" class="form-control rupiah-input cicilan-field" value="<?= e($_POST['cicilan_bulanan_lain'] ?? number_format((float)$app['cicilan_bulanan_lain'], 0, ',', '.')) ?>">
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="saldo_outstanding">Saldo Outstanding Saat Ini (Rp)</label>
                                            <input type="text" id="saldo_outstanding" name="saldo_outstanding" inputmode="numeric" class="form-control rupiah-input cicilan-field" value="<?= e($_POST['saldo_outstanding'] ?? number_format((float)$app['saldo_outstanding'], 0, ',', '.')) ?>">
                                        </div>

                                        <div class="form-group ca-col-span-2">
                                            <label class="form-label">Status Kolektibilitas (SLIK) <span class="ca-req-dot">*</span></label>
                                            <?php $valKol = $_POST['kolektibilitas'] ?? $app['kolektibilitas']; ?>
                                            <div style="display:flex;flex-direction:column;gap:8px;">
                                                <?php foreach ($labels['kolektibilitas'] as $k => $v): ?>
                                                    <label style="display:flex;align-items:center;gap:8px;padding:10px 12px;border:1px solid var(--border);border-radius:var(--radius);background:var(--surface);cursor:pointer;">
                                                        <input type="radio" name="kolektibilitas" class="cicilan-radio" value="<?= e($k) ?>" <?= $valKol === $k ? 'checked' : '' ?>>
                                                        <span style="font-size:13px;"><?= e($v) ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if (isset($fieldErrors['kolektibilitas'])): ?><div class="ca-inline-err"><?= e($fieldErrors['kolektibilitas']) ?></div><?php endif; ?>
                                        </div>
                                    </div>

                                <?php elseif ($step === 4): ?>
                                    <div class="ca-form-grid">
                                        <div class="form-group">
                                            <label class="form-label" for="jenis_pekerjaan">Jenis Pekerjaan <span class="ca-req-dot">*</span></label>
                                            <?php $valJp = $_POST['jenis_pekerjaan'] ?? $app['jenis_pekerjaan']; ?>
                                            <select id="jenis_pekerjaan" name="jenis_pekerjaan" class="form-control<?= isset($fieldErrors['jenis_pekerjaan']) ? ' is-invalid' : '' ?>" required>
                                                <option value="">-- Pilih --</option>
                                                <?php foreach ($labels['jenis_pekerjaan'] as $k => $v): ?>
                                                    <option value="<?= e($k) ?>" <?= $valJp === $k ? 'selected' : '' ?>><?= e($v) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if (isset($fieldErrors['jenis_pekerjaan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['jenis_pekerjaan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="nama_perusahaan">Nama Perusahaan / Usaha <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="nama_perusahaan" name="nama_perusahaan" maxlength="150" class="form-control<?= isset($fieldErrors['nama_perusahaan']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['nama_perusahaan'] ?? $app['nama_perusahaan']) ?>" required>
                                            <?php if (isset($fieldErrors['nama_perusahaan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['nama_perusahaan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="sektor_usaha">Sektor Usaha <span class="ca-req-dot">*</span></label>
                                            <?php $valSek = $_POST['sektor_usaha'] ?? $app['sektor_usaha']; ?>
                                            <select id="sektor_usaha" name="sektor_usaha" class="form-control<?= isset($fieldErrors['sektor_usaha']) ? ' is-invalid' : '' ?>" required>
                                                <option value="">-- Pilih Sektor --</option>
                                                <?php foreach ($labels['sektor_usaha'] as $sek): ?>
                                                    <option value="<?= e($sek) ?>" <?= $valSek === $sek ? 'selected' : '' ?>><?= e($sek) ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <?php if (isset($fieldErrors['sektor_usaha'])): ?><div class="ca-inline-err"><?= e($fieldErrors['sektor_usaha']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="jumlah_tanggungan">Jumlah Tanggungan <span class="ca-req-dot">*</span></label>
                                            <input type="number" id="jumlah_tanggungan" name="jumlah_tanggungan" min="0" max="30" class="form-control<?= isset($fieldErrors['jumlah_tanggungan']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['jumlah_tanggungan'] ?? $app['jumlah_tanggungan']) ?>" required>
                                            <?php if (isset($fieldErrors['jumlah_tanggungan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['jumlah_tanggungan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="lama_bekerja_tahun">Lama Bekerja (Tahun) <span class="ca-req-dot">*</span></label>
                                            <input type="number" id="lama_bekerja_tahun" name="lama_bekerja_tahun" min="0" max="60" class="form-control<?= isset($fieldErrors['lama_bekerja_tahun']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['lama_bekerja_tahun'] ?? $app['lama_bekerja_tahun']) ?>" required>
                                            <?php if (isset($fieldErrors['lama_bekerja_tahun'])): ?><div class="ca-inline-err"><?= e($fieldErrors['lama_bekerja_tahun']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="lama_bekerja_bulan">Lama Bekerja (Bulan, 0&ndash;11) <span class="ca-req-dot">*</span></label>
                                            <input type="number" id="lama_bekerja_bulan" name="lama_bekerja_bulan" min="0" max="11" class="form-control<?= isset($fieldErrors['lama_bekerja_bulan']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['lama_bekerja_bulan'] ?? ($app['lama_bekerja_bulan'] ?? 0)) ?>" required>
                                            <?php if (isset($fieldErrors['lama_bekerja_bulan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['lama_bekerja_bulan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="penghasilan_bulanan">Penghasilan per Bulan (Rp) <span class="ca-req-dot">*</span></label>
                                            <input type="text" id="penghasilan_bulanan" name="penghasilan_bulanan" inputmode="numeric" class="form-control rupiah-input<?= isset($fieldErrors['penghasilan_bulanan']) ? ' is-invalid' : '' ?>" value="<?= e($_POST['penghasilan_bulanan'] ?? ((float)$app['penghasilan_bulanan'] > 0 ? number_format((float)$app['penghasilan_bulanan'], 0, ',', '.') : '')) ?>" placeholder="Contoh: 12.000.000" required>
                                            <?php if (isset($fieldErrors['penghasilan_bulanan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['penghasilan_bulanan']) ?></div><?php endif; ?>
                                        </div>

                                        <div class="form-group">
                                            <label class="form-label" for="penghasilan_lain">Penghasilan Tambahan / Lain (Rp)</label>
                                            <input type="text" id="penghasilan_lain" name="penghasilan_lain" inputmode="numeric" class="form-control rupiah-input" value="<?= e($_POST['penghasilan_lain'] ?? number_format((float)$app['penghasilan_lain'], 0, ',', '.')) ?>" placeholder="0">
                                        </div>
                                    </div>

                                <?php elseif ($step === 5): ?>
                                    <h3 style="font-size:15px;font-weight:700;color:var(--secondary);margin:0 0 12px;">1. Unggah Dokumen Pendukung (JPG, PNG, atau PDF, maks 2 MB)</h3>
                                    <?php foreach ($labels['dokumen'] as $docKey => $docMeta): ?>
                                        <?php $existingDoc = $docsMap[$docKey] ?? null; ?>
                                        <div class="ca-doc-row">
                                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                                                <div>
                                                    <strong><?= e($docMeta['label']) ?></strong>
                                                    <?php if ($docMeta['required']): ?>
                                                        <span class="badge badge-danger" style="margin-left:6px;">Wajib</span>
                                                    <?php else: ?>
                                                        <span class="badge badge-info" style="margin-left:6px;">Opsional</span>
                                                    <?php endif; ?>
                                                    <div style="font-size:12px;color:var(--text-muted);margin-top:2px;"><?= e($docMeta['hint']) ?></div>
                                                </div>
                                                <?php if ($existingDoc): ?>
                                                    <div class="d-flex align-items-center gap-2">
                                                        <span class="badge badge-success">Sudah Diunggah</span>
                                                        <a href="/credit-doc-view.php?id=<?= (int)$existingDoc['id'] ?>" target="_blank" class="btn btn-sm btn-secondary">Lihat File</a>
                                                    </div>
                                                <?php endif; ?>
                                            </div>
                                            <input type="file" name="doc_<?= e($docKey) ?>" accept=".jpg,.jpeg,.png,.pdf" class="form-control<?= isset($fieldErrors['doc_' . $docKey]) ? ' is-invalid' : '' ?>">
                                            <?php if ($existingDoc): ?>
                                                <small style="color:var(--text-muted);">File saat ini: <?= e($existingDoc['nama_asli']) ?> (<?= round((int)$existingDoc['ukuran'] / 1024) ?> KB). Mengunggah ulang akan menggantikan file ini.</small>
                                            <?php endif; ?>
                                            <?php if (isset($fieldErrors['doc_' . $docKey])): ?><div class="ca-inline-err"><?= e($fieldErrors['doc_' . $docKey]) ?></div><?php endif; ?>
                                        </div>
                                    <?php endforeach; ?>

                                    <div class="mb-4">
                                        <button type="submit" name="nav_action" value="upload_docs" class="btn btn-secondary btn-sm">Simpan / Unggah Dokumen Sekarang</button>
                                    </div>

                                    <h3 style="font-size:15px;font-weight:700;color:var(--secondary);margin:20px 0 12px;">2. Tinjauan Ringkasan Data</h3>

                                    <div class="ca-review-section">
                                        <div class="ca-review-header">
                                            <strong>1. Data Pribadi</strong>
                                            <a href="?<?= e($buildQuery(['step' => 1])) ?>" class="btn btn-sm btn-secondary">Ubah</a>
                                        </div>
                                        <div class="ca-review-grid">
                                            <div>Nama: <strong><?= e($app['nama_lengkap'] ?: '-') ?></strong></div>
                                            <div>NIK: <strong><?= e($app['nik_plain'] ?: '-') ?></strong></div>
                                            <div>Lahir: <strong><?= e(($app['tempat_lahir'] ?: '-') . ', ' . ($app['tanggal_lahir'] ?: '-')) ?></strong></div>
                                            <div>Ibu Kandung: <strong><?= e($app['nama_ibu_plain'] ?: '-') ?></strong></div>
                                        </div>
                                    </div>

                                    <div class="ca-review-section">
                                        <div class="ca-review-header">
                                            <strong>2. Tempat Tinggal</strong>
                                            <a href="?<?= e($buildQuery(['step' => 2])) ?>" class="btn btn-sm btn-secondary">Ubah</a>
                                        </div>
                                        <div class="ca-review-grid">
                                            <div class="ca-col-span-2">Alamat: <strong><?= e($app['alamat_lengkap'] ?: '-') ?></strong></div>
                                            <div>Wilayah: <strong><?= e(($app['kelurahan'] ?: '-') . ', ' . ($app['kecamatan'] ?: '-') . ', ' . ($app['kota'] ?: '-') . ' ' . ($app['kode_pos'] ?: '')) ?></strong></div>
                                            <div>Status Hunian: <strong><?= e($labels['status_tempat_tinggal'][$app['status_tempat_tinggal'] ?? ''] ?? '-') ?></strong></div>
                                        </div>
                                    </div>

                                    <div class="ca-review-section">
                                        <div class="ca-review-header">
                                            <strong>3. Riwayat Keuangan</strong>
                                            <a href="?<?= e($buildQuery(['step' => 3])) ?>" class="btn btn-sm btn-secondary">Ubah</a>
                                        </div>
                                        <div class="ca-review-grid">
                                            <?php if (!empty($app['tidak_ada_cicilan_lain'])): ?>
                                                <div class="ca-col-span-2">Status: <strong>Tidak ada cicilan lain</strong></div>
                                            <?php else: ?>
                                                <div>Cicilan Bulanan Lain: <strong><?= format_rupiah($app['cicilan_bulanan_lain']) ?></strong></div>
                                                <div>Kolektibilitas: <strong><?= e($labels['kolektibilitas'][$app['kolektibilitas'] ?? ''] ?? '-') ?></strong></div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="ca-review-section">
                                        <div class="ca-review-header">
                                            <strong>4. Pekerjaan &amp; Penghasilan</strong>
                                            <a href="?<?= e($buildQuery(['step' => 4])) ?>" class="btn btn-sm btn-secondary">Ubah</a>
                                        </div>
                                        <div class="ca-review-grid">
                                            <div>Pekerjaan: <strong><?= e(($labels['jenis_pekerjaan'][$app['jenis_pekerjaan'] ?? ''] ?? '-') . ' - ' . ($app['nama_perusahaan'] ?: '-')) ?></strong></div>
                                            <div>Penghasilan Bulanan: <strong><?= format_rupiah($app['penghasilan_bulanan']) ?></strong></div>
                                            <div>Penghasilan Lain: <strong><?= format_rupiah($app['penghasilan_lain']) ?></strong></div>
                                            <div>Tanggungan: <strong><?= (int)$app['jumlah_tanggungan'] ?> orang</strong></div>
                                        </div>
                                    </div>

                                    <div class="ca-review-section">
                                        <h4 style="margin:0 0 10px;font-size:14px;font-weight:700;">3. Pernyataan &amp; Persetujuan</h4>
                                        <label style="display:flex;align-items:flex-start;gap:10px;margin-bottom:10px;cursor:pointer;font-size:13px;">
                                            <input type="checkbox" name="agree_data_benar" value="1" <?= !empty($_POST['agree_data_benar']) ? 'checked' : '' ?>>
                                            <span>Saya menyatakan data yang saya isi dan dokumen yang diunggah adalah benar serta dapat dipertanggungjawabkan.</span>
                                        </label>
                                        <?php if (isset($fieldErrors['agree_data_benar'])): ?><div class="ca-inline-err mb-2"><?= e($fieldErrors['agree_data_benar']) ?></div><?php endif; ?>

                                        <label style="display:flex;align-items:flex-start;gap:10px;cursor:pointer;font-size:13px;">
                                            <input type="checkbox" name="agree_pemrosesan" value="1" <?= !empty($_POST['agree_pemrosesan']) ? 'checked' : '' ?>>
                                            <span>Saya menyetujui pemrosesan data pribadi dan dokumen saya oleh GarasiGo dan rekanan leasing untuk keperluan pengajuan kredit.</span>
                                        </label>
                                        <?php if (isset($fieldErrors['agree_pemrosesan'])): ?><div class="ca-inline-err"><?= e($fieldErrors['agree_pemrosesan']) ?></div><?php endif; ?>
                                    </div>
                                <?php endif; ?>

                                <div class="ca-wizard-actions">
                                    <?php if ($step > 1): ?>
                                        <button type="submit" name="nav_action" value="prev" onclick="this.form.insertAdjacentHTML('beforeend','<input type=hidden name=target_step value=<?= $step - 1 ?>>')" class="btn btn-secondary">
                                            &larr; Kembali
                                        </button>
                                    <?php else: ?>
                                        <a href="<?= $vehicle ? ('/vehicle-detail.php?id=' . $vehicle['id']) : '/vehicles.php' ?>" class="btn btn-secondary">Batal</a>
                                    <?php endif; ?>

                                    <?php if ($step < 5): ?>
                                        <button type="submit" name="nav_action" value="next" class="btn btn-primary">
                                            Simpan &amp; Lanjut &rarr;
                                        </button>
                                    <?php else: ?>
                                        <button type="submit" name="nav_action" value="submit_final" class="btn btn-primary">
                                            Kirim Data Aplikasi
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </form>
                </div>

                <!-- Sticky Header Summary Column -->
                <div class="ca-sticky-summary">
                    <div class="card">
                        <div class="card-header">
                            <h3 style="margin:0;font-size:15px;font-weight:700;color:var(--secondary);">Ringkasan Pengajuan Kredit</h3>
                        </div>
                        <div class="card-body">
                            <?php if ($vehicle): ?>
                                <div style="font-size:12px;font-weight:700;color:var(--primary);text-transform:uppercase;"><?= e($vehicle['brand_name']) ?></div>
                                <div style="font-size:16px;font-weight:800;color:var(--secondary);margin-bottom:10px;"><?= e($vehicle['name']) ?> (<?= e($vehicle['year']) ?>)</div>
                                <table class="finance-table" style="width:100%;font-size:13px;">
                                    <tr><td>Harga OTR</td><td style="text-align:right;font-weight:700;"><?= format_rupiah($vehicle['price']) ?></td></tr>
                                    <tr><td>Estimasi DP</td><td style="text-align:right;font-weight:700;color:var(--primary);"><?= format_rupiah($summaryDp) ?></td></tr>
                                    <tr><td>Tenor</td><td style="text-align:right;font-weight:600;"><?= (int)$summaryTenor ?> Bulan</td></tr>
                                    <tr><td>Jenis Bunga</td><td style="text-align:right;font-weight:600;"><?= e(ucfirst($summaryScheme)) ?></td></tr>
                                    <?php if ($summaryCalc && $summaryCalc['valid']): ?>
                                        <tr><td>Cicilan Estimasi</td><td style="text-align:right;font-weight:800;color:var(--primary);"><?= format_rupiah($summaryCalc['monthly_installment']) ?>/bln</td></tr>
                                    <?php endif; ?>
                                </table>
                            <?php else: ?>
                                <div class="empty-state-box" style="padding:20px;">
                                    <h4>Unit belum dipilih</h4>
                                    <p>Data aplikasi tetap tersimpan untuk pengajuan kredit Anda.</p>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // 1. Format Indonesian rupiah dots on input without rejecting round values
    document.querySelectorAll('.rupiah-input').forEach(function(inp) {
        inp.addEventListener('input', function() {
            var digits = this.value.replace(/\D/g, '');
            if (!digits) {
                this.value = '';
                return;
            }
            this.value = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
        });
    });

    // 2. Step 1 inline validation for NIK (16 digits) & age >= minAge
    var nikInput = document.getElementById('nik');
    var errNik = document.getElementById('err_nik');
    if (nikInput) {
        nikInput.addEventListener('input', function() {
            this.value = this.value.replace(/\D/g, '').slice(0, 16);
            if (this.value.length > 0 && this.value.length !== 16) {
                this.classList.add('is-invalid');
                if (errNik) errNik.textContent = 'NIK wajib tepat 16 digit angka (' + this.value.length + '/16).';
            } else {
                this.classList.remove('is-invalid');
                if (errNik) errNik.textContent = '';
            }
        });
    }

    var dobInput = document.getElementById('tanggal_lahir');
    var errDob = document.getElementById('err_tanggal_lahir');
    var minAge = <?= $minAge ?>;
    if (dobInput) {
        dobInput.addEventListener('change', function() {
            if (!this.value) return;
            var dob = new Date(this.value + 'T00:00:00');
            var today = new Date();
            var age = today.getFullYear() - dob.getFullYear();
            var m = today.getMonth() - dob.getMonth();
            if (m < 0 || (m === 0 && today.getDate() < dob.getDate())) {
                age--;
            }
            if (age < minAge) {
                this.classList.add('is-invalid');
                if (errDob) errDob.textContent = 'Usia pemohon minimal ' + minAge + ' tahun.';
            } else {
                this.classList.remove('is-invalid');
                if (errDob) errDob.textContent = '';
            }
        });
    }

    // 3. Step 3 toggle "Tidak ada cicilan lain"
    var chkNoOther = document.getElementById('tidak_ada_cicilan_lain');
    if (chkNoOther) {
        var fields = document.querySelectorAll('.cicilan-field');
        var radios = document.querySelectorAll('.cicilan-radio');
        function syncCicilanState() {
            var disabled = chkNoOther.checked;
            fields.forEach(function(f) {
                f.disabled = disabled;
                if (disabled) f.value = '0';
            });
            radios.forEach(function(r) {
                r.disabled = disabled;
                if (disabled) r.checked = false;
            });
        }
        chkNoOther.addEventListener('change', syncCicilanState);
        syncCicilanState();
    }
});
</script>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
