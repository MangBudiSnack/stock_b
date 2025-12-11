<?php
include 'db.php';
include 'phpqrcode/qrlib.php';

$id = intval($_GET['id'] ?? 0);
if ($id <= 0) {
    header('Location: index.php');
    exit;
}

// ambil data record dengan prepared statement
$stmt = $conn->prepare("SELECT * FROM data WHERE id = ?");
$stmt->bind_param('i', $id);
$stmt->execute();
$res = $stmt->get_result();
$data = $res->fetch_assoc();
$stmt->close();

if (!$data) {
    echo "Data tidak ditemukan.";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // cek apakah user menandai file untuk dihapus
    $deleteFile = isset($_POST['delete_file']) && $_POST['delete_file'] === '1';
    
    $uploadDir = 'uploads/';
    $filePath = $data['file'] ?? ''; // default: file lama
    
    // jika user menandai delete file, hapus file lama dari disk
    if ($deleteFile) {
        if (!empty($data['file']) && file_exists(__DIR__ . '/' . $data['file'])) {
            @unlink(__DIR__ . '/' . $data['file']);
        }
        $filePath = ''; // kosongkan file path agar DB menjadi NULL/kosong
    }
    
    // jika user upload file baru, ganti filePath
    if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
        // gunakan nama file original (sanitasi untuk keamanan)
        $fileName = basename($_FILES['file']['name']);
        $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName); // ganti char invalid dengan _

        $filePathNew = $uploadDir . $fileName;
        if (move_uploaded_file($_FILES['file']['tmp_name'], $filePathNew)) {
            $filePath = $filePathNew; // update filePath dengan file baru
        } else {
            $error = 'Gagal mengupload file.';
        }
    }
     
    // simpan ke database
    $customer = $conn->real_escape_string($_POST['customer'] ?? '');
    $type_kain = $conn->real_escape_string($_POST['type_kain'] ?? '');
    $no_roll = $conn->real_escape_string($_POST['no_roll'] ?? '');
    $lokasi = $conn->real_escape_string($_POST['lokasi'] ?? '');

    // mc, wb, date_woven, cut_mark, status, sebab_kerusakan, settlement_of_account
    $mc = $conn->real_escape_string($_POST['mc'] ?? '');
    $wb = $conn->real_escape_string($_POST['wb'] ?? '');
    $cut_mark = $conn->real_escape_string($_POST['cut_mark'] ?? '');
    $status = $conn->real_escape_string($_POST['status'] ?? '');
    $remark = $conn->real_escape_string($_POST['remark'] ?? '');
    
    // date_woven — accept dd-mm-yyyy or yyyy-mm-dd, store as Y-m-d or NULL if empty
    $rawDateWoven = trim($_POST['date_woven'] ?? '');
    if ($rawDateWoven === '') {
        $date_woven = null;
    } else {
        if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $rawDateWoven)) {
            $dw = DateTime::createFromFormat('d-m-Y', $rawDateWoven);
        } else {
            $dw = DateTime::createFromFormat('Y-m-d', $rawDateWoven);
        }
        $date_woven = $dw ? $dw->format('Y-m-d') : null;
    }
    
    // settlement_of_account: accept date input (dd-mm-yyyy or yyyy-mm-dd) and store as Y-m-d or NULL if empty
    $rawSettlement = trim($_POST['settlement_of_account'] ?? '');
    if ($rawSettlement === '') {
        $settlement_of_account = null;
    } else {
        if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $rawSettlement)) {
            $sdt = DateTime::createFromFormat('d-m-Y', $rawSettlement);
        } else {
            $sdt = DateTime::createFromFormat('Y-m-d', $rawSettlement);
        }
        $settlement_of_account = $sdt ? $sdt->format('Y-m-d') : null;
    }

    // buat folder qrcodes jika belum ada dan buat file qrcode
    if (!is_dir(__DIR__ . '/qrcodes')) mkdir(__DIR__ . '/qrcodes', 0755, true);

    // buat nama file dari no_roll (sanitasi minimal), fallback ke id jika kosong
    $safeNoRoll = trim($no_roll);
    $safeNoRoll = $safeNoRoll === '' ? $id : $safeNoRoll;
    $safeNoRoll = preg_replace('/[\/\\\\:\*\?"<>\|]/', '_', $safeNoRoll);
    $qrFilename = $safeNoRoll . '.png';
    $qrPathRel = 'qrcodes/' . $qrFilename;

    // teks QR
    $qrText = "ID:$id | Customer:$customer | Type:$type_kain | NoRoll:$no_roll";

    // generate QR (akan menimpa file dengan nama sama)
    QRcode::png($qrText, __DIR__ . '/' . $qrPathRel, QR_ECLEVEL_L, 5);

    // jika ada file qrcode lama dan nama/path berbeda, hapus file lama untuk mencegah file usang
    if (!empty($data['qrcode']) && $data['qrcode'] !== $qrPathRel && file_exists(__DIR__ . '/' . $data['qrcode'])) {
        @unlink(__DIR__ . '/' . $data['qrcode']);
    }

    // update record (termasuk kolom baru) — 13 kolom string + 1 integer
    $stmt = $conn->prepare("UPDATE data SET customer = ?, type_kain = ?, no_roll = ?, lokasi = ?, file = ?, mc = ?, wb = ?, date_woven = ?, cut_mark = ?, status = ?, remark = ?, settlement_of_account = ?, qrcode = ? WHERE id = ?");
    // types: 13 strings + 1 int
    $stmt->bind_param('sssssssssssssi', $customer, $type_kain, $no_roll, $lokasi, $filePath, $mc, $wb, $date_woven, $cut_mark, $status, $remark, $settlement_of_account, $qrPathRel, $id);
    
    if ($stmt->execute()) {
        header('Location: index.php');
        exit;
    } else {
        echo "Error: " . $stmt->error;
    }
    $stmt->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8">
<title>Edit Data</title>

<!-- favicon -->
<link rel="icon" type="image/png" href="assets/img/logo.png">
<link rel="shortcut icon" href="assets/img/logo.png">
<meta name="theme-color" content="#ffffff">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<!-- flatpickr CSS & bootstrap icons (untuk kalender) -->
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
</head>
<body class="bg-light">
<div class="container mt-5">
    <div class="card p-4 shadow-sm position-relative">
        <div class="d-flex align-items-center justify-content-between mb-3">
            <div class="d-flex align-items-center">
                <a href="index.php" class="me-3" title="Kembali ke Daftar">
                    <img src="assets/img/logo.png" alt="Logo" style="height:36px;max-height:36px;" onerror="this.style.display='none'">
                </a>
                <h3 class="mb-0">Edit Data</h3>
            </div>
            <!-- right side kept empty for consistent layout -->
        </div>
        <form method="POST" enctype="multipart/form-data">
            <!-- baris 1: Customer | Type Kain | No Roll | Date Woven + Mc/WB/CutMark/Status -->
            <div class="row g-2 mb-3">
                <div class="col-md-2">
                    <label class="form-label">Customer</label>
                    <input name="customer" class="form-control form-control-sm" required value="<?= htmlspecialchars($data['customer'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Type Kain</label>
                    <input name="type_kain" class="form-control form-control-sm" required value="<?= htmlspecialchars($data['type_kain'] ?? '') ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">No Roll</label>
                    <input type="number" name="no_roll" class="form-control form-control-sm" required value="<?= htmlspecialchars($data['no_roll'] ?? '') ?>">
                </div>

                <div class="col-md-2">
                    <label class="form-label">Date Woven</label>
                    <input type="text" id="date_woven" name="date_woven" class="form-control form-control-sm" placeholder="dd-mm-yyyy" value="<?= htmlspecialchars(!empty($data['date_woven']) ? date('d-m-Y', strtotime($data['date_woven'])) : '') ?>">
                </div>

                <div class="col-md-1">
                    <label class="form-label">Mc</label>
                    <input name="mc" class="form-control form-control-sm" value="<?= htmlspecialchars($data['mc'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label class="form-label">WB</label>
                    <input name="wb" class="form-control form-control-sm" value="<?= htmlspecialchars($data['wb'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label class="form-label">Cut Mark</label>
                    <input name="cut_mark" class="form-control form-control-sm" value="<?= htmlspecialchars($data['cut_mark'] ?? '') ?>">
                </div>
                <div class="col-md-1">
                    <label class="form-label">Status</label>
                    <input name="status" class="form-control form-control-sm" value="<?= htmlspecialchars($data['status'] ?? '') ?>">
                </div>
            </div>

            <!-- baris 2: Sebab Kerusakan (full width) -->
            <div class="mb-3">
                <label class="form-label">Remark</label>
                <textarea name="remark" class="form-control" rows="2"><?= htmlspecialchars($data['remark'] ?? '') ?></textarea>
            </div>

            <!-- baris 3: Settlement of Account | Lokasi | Upload File (kecil) -->
            <div class="row g-2 mb-3">
                <div class="col-md-3">
                    <label class="form-label">Settlement of Account</label>
                    <input type="text" id="settlement_of_account" name="settlement_of_account" class="form-control form-control-sm" placeholder="dd-mm-yyyy" value="<?= htmlspecialchars(!empty($data['settlement_of_account']) ? date('d-m-Y', strtotime($data['settlement_of_account'])) : '') ?>">
                </div>

                <div class="col-md-3">
                    <label class="form-label">Lokasi</label>
                    <input name="lokasi" class="form-control form-control-sm" value="<?= htmlspecialchars($data['lokasi'] ?? '') ?>">
                </div>

                <div class="col-md-6">
                    <label class="form-label">Upload File (Opsional)</label>
                    <div class="input-group input-group-sm">
                        <button type="button" class="btn btn-outline-secondary" id="btnSelectFile">Pilih File</button>
                        <span class="form-control" id="fileNameDisplay" style="overflow:hidden;white-space:nowrap;text-overflow:ellipsis;">
                            <?= !empty($data['file']) ? htmlspecialchars(basename($data['file'])) : 'Belum ada file' ?>
                        </span>
                        <button type="button" class="btn btn-outline-danger" id="btnFileAction" title="" aria-label="Aksi file">
                            <i class="bi bi-trash"></i>
                        </button>
                        <input type="file" name="file" id="fileInput" class="d-none" />
                    </div>

                    <div class="mt-2" id="existingFileInfo" style="font-size:0.85rem;">
                        <?php if (!empty($data['file'])): ?>
                            <small class="text-muted">File saat ini: <a href="<?= htmlspecialchars($data['file']) ?>" target="_blank">lihat</a></small>
                        <?php endif; ?>
                    </div>

                    <input type="hidden" name="delete_file" value="0" id="deleteFileInput">
                </div>
            </div>

            <!-- QR Code yang sudah terbentuk -->
            <div class="text-center mb-3">
                <?php if (!empty($data['qrcode']) && file_exists(__DIR__ . '/' . $data['qrcode'])): ?>
                    <img src="<?= htmlspecialchars($data['qrcode']) ?>" width="120" alt="QR Code">
                <?php else: ?>
                    <p class="text-muted">QR Code belum ada</p>
                <?php endif; ?>
            </div>

            <div class="d-flex justify-content-between">
                <a href="index.php" class="btn btn-secondary">Kembali</a>
                <button type="submit" name="update" class="btn btn-primary">Update</button>
            </div>
        </form>
    </div>
</div>

<!-- flatpickr JS -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
  // flatpickr init
  flatpickr("#date_woven", { dateFormat: "d-m-Y", allowInput: true, altInput: false });
  flatpickr("#settlement_of_account", { dateFormat: "d-m-Y", allowInput: true, altInput: false });

  (function(){
    const fileInput = document.getElementById('fileInput');
    const btnSelect = document.getElementById('btnSelectFile');
    const btnAction = document.getElementById('btnFileAction');
    const display = document.getElementById('fileNameDisplay');
    const deleteFileInput = document.getElementById('deleteFileInput');
    const existingInfo = document.getElementById('existingFileInfo');

    if (!fileInput || !btnSelect || !btnAction || !display) return;

    // mode: 'none' | 'delete-existing' | 'clear-temp'
    let mode = 'none';
    const hasExisting = <?= !empty($data['file']) ? 'true' : 'false' ?>;

    function updateActionButton() {
      if (fileInput.files && fileInput.files.length > 0) {
        // user selected a new file -> action = clear temp selection
        mode = 'clear-temp';
        btnAction.disabled = false;
        btnAction.title = 'Hapus pilihan file';
        btnAction.innerHTML = '<i class="bi bi-x-lg"></i>';
      } else if (hasExisting && deleteFileInput.value === '0') {
        // no temp file and existing file present -> action = delete existing
        mode = 'delete-existing';
        btnAction.disabled = false;
        btnAction.title = 'Hapus file tersimpan';
        btnAction.innerHTML = '<i class="bi bi-trash"></i>';
      } else {
        // nothing to do
        mode = 'none';
        btnAction.disabled = true;
        btnAction.title = '';
        btnAction.innerHTML = '<i class="bi bi-trash"></i>';
      }
    }

    // init button state
    updateActionButton();

    // open file dialog
    btnSelect.addEventListener('click', function () {
      fileInput.click();
    });

    // when user selects a file
    fileInput.addEventListener('change', function () {
      if (fileInput.files && fileInput.files.length > 0) {
        display.textContent = fileInput.files[0].name;
        // if user selects a new file, cancel delete existing flag
        if (deleteFileInput) deleteFileInput.value = '0';
        if (existingInfo) existingInfo.style.display = 'none';
      } else {
        display.textContent = 'Belum ada file';
      }
      updateActionButton();
    });

    // single action button: either clear temp selection or mark delete existing
    btnAction.addEventListener('click', function () {
      if (mode === 'clear-temp') {
        // clear the selected (temporary) file
        try {
          fileInput.value = '';
        } catch (e) {
          const newInput = fileInput.cloneNode();
          fileInput.parentNode.replaceChild(newInput, fileInput);
        }
        display.textContent = 'Belum ada file';
        // restore existing info if present and not marked deleted
        if (hasExisting && deleteFileInput.value === '0' && existingInfo) existingInfo.style.display = '';
      } else if (mode === 'delete-existing') {
        if (!confirm('Yakin hapus file yang tersimpan?')) return;
        // mark for deletion
        deleteFileInput.value = '1'; // pastikan value set
        // remove existing info and display
        if (existingInfo) existingInfo.innerHTML = '<small class="text-muted text-danger">File akan dihapus saat update</small>';
        display.textContent = 'Belum ada file';
      }
      // after action update button
      updateActionButton();
    });

    // in case page had existing selection (rare), ensure state updated
    updateActionButton();
  })();
</script>
</body>
</html>