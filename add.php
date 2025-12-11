<?php
include 'db.php';
include 'phpqrcode/qrlib.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $type_kain = $conn->real_escape_string($_POST['type_kain'] ?? '');
    $customer = $conn->real_escape_string($_POST['customer'] ?? '');
    $no_roll = $conn->real_escape_string($_POST['no_roll'] ?? '');
    $lokasi = $conn->real_escape_string($_POST['lokasi'] ?? '');

    // tanggal_input dihapus (tidak disimpan)
 
    // --- new fields ---
    $mc = $conn->real_escape_string($_POST['mc'] ?? '');
    $wb = $conn->real_escape_string($_POST['wb'] ?? '');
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
    $cut_mark = $conn->real_escape_string($_POST['cut_mark'] ?? '');
    $status = $conn->real_escape_string($_POST['status'] ?? '');
    // sebab_kerusakan renamed to remark
    $remark = $conn->real_escape_string($_POST['remark'] ?? '');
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
    // --- end new fields ---

    // cek duplikat berdasarkan no_roll (sama seperti sebelumnya)
    $dupStmt = $conn->prepare("SELECT id FROM data WHERE no_roll = ? LIMIT 1");
    $dupStmt->bind_param('s', $no_roll);
    $dupStmt->execute();
    $dupRes = $dupStmt->get_result();
    if ($dupRes && $dupRes->num_rows > 0) {
        $dupRow = $dupRes->fetch_assoc();
        $error = "Data dengan No Roll '{$no_roll}' sudah ada (ID: " . intval($dupRow['id']) . ").";
        $dupStmt->close();
    } else {
        $dupStmt->close();

        // handle file upload (optional)
        $uploadedFile = null;
        $uploadDir = 'uploads/';
        $fileName = '';
        if (isset($_FILES['file']) && $_FILES['file']['error'] === UPLOAD_ERR_OK) {
            $fileName = basename($_FILES['file']['name']);
            $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '_', $fileName);
            $filePath = $uploadDir . $fileName;
            if (move_uploaded_file($_FILES['file']['tmp_name'], $filePath)) {
                $uploadedFile = $filePath;
            } else {
                $error = 'Gagal mengupload file.';
            }
        }
        $uploadedFile = $uploadedFile ?? '';

        // INSERT termasuk kolom baru (tanggal_input dihilangkan)
        $stmt = $conn->prepare("INSERT INTO data (type_kain, customer, no_roll, lokasi, file, mc, wb, date_woven, cut_mark, status, remark, settlement_of_account) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $types = str_repeat('s', 12); // 12 string fields (tanggal_input dihapus)
        $stmt->bind_param($types, $type_kain, $customer, $no_roll, $lokasi, $uploadedFile, $mc, $wb, $date_woven, $cut_mark, $status, $remark, $settlement_of_account);

        if ($stmt->execute()) {
            $id = $stmt->insert_id;
            $stmt->close();

            // buat qrcode seperti sebelumnya
            if (!is_dir(__DIR__ . '/qrcodes')) mkdir(__DIR__ . '/qrcodes', 0755, true);
            $safeNoRoll = trim($no_roll) === '' ? $id : trim($no_roll);
            $safeNoRoll = preg_replace('/[\/\\\\:\*\?"<>\|]/', '_', $safeNoRoll);
            $qrFilename = $safeNoRoll . '.png';
            $qrPathRel = 'qrcodes/' . $qrFilename;
            $qrText = "ID:$id|Customer:$customer|Type:$type_kain|NoRoll:$no_roll";
            QRcode::png($qrText, __DIR__ . '/' . $qrPathRel, QR_ECLEVEL_L, 5);
            $updateStmt = $conn->prepare("UPDATE data SET qrcode = ? WHERE id = ?");
            $updateStmt->bind_param('si', $qrPathRel, $id);
            $updateStmt->execute();
            $updateStmt->close();

            header('Location: index.php');
            exit;
        } else {
            $error = 'Error: ' . $stmt->error;
            $stmt->close();
        }
    }
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Tambah Data</title>

<!-- favicon -->
<link rel="icon" type="image/png" href="assets/img/logo.png">
<link rel="shortcut icon" href="assets/img/logo.png">
<meta name="theme-color" content="#ffffff">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/flatpickr/dist/flatpickr.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
<!-- ...existing code... -->
</head>
<body>
<div class="container mt-4">
  <div class="card p-4">
    <div class="d-flex align-items-center justify-content-between mb-3">
      <div class="d-flex align-items-center">
        <a href="index.php" title="Kembali ke Daftar" class="me-3">
          <img src="assets/img/logo.png" alt="Logo" class="logo-inline" style="height:36px; max-height:36px;">
        </a>
        <h4 class="mb-0">Tambah Data</h4>
      </div>
      <!-- right side kept empty for future controls -->
    </div>

    <?php if (!empty($error)): ?>
      <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php endif; ?>

    <form method="post" enctype="multipart/form-data">
      <!-- baris 1: Customer | Type Kain | No Roll | Date Woven + Mc/WB/CutMark/Status di samping -->
      <div class="row g-2 mb-3">
        <div class="col-md-2">
          <label class="form-label">Customer</label>
          <input name="customer" class="form-control form-control-sm" required value="<?= htmlspecialchars($_POST['customer'] ?? '') ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">Type Kain</label>
          <input name="type_kain" class="form-control form-control-sm" required value="<?= htmlspecialchars($_POST['type_kain'] ?? '') ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">No Roll</label>
          <input type="number" name="no_roll" class="form-control form-control-sm" required value="<?= htmlspecialchars($_POST['no_roll'] ?? '') ?>">
        </div>

        <div class="col-md-1">
          <label class="form-label">Mc</label>
          <input name="mc" class="form-control form-control-sm" value="<?= htmlspecialchars($_POST['mc'] ?? '') ?>">
        </div>
        <div class="col-md-1">
          <label class="form-label">WB</label>
          <input name="wb" class="form-control form-control-sm" value="<?= htmlspecialchars($_POST['wb'] ?? '') ?>">
        </div>
        <div class="col-md-2">
          <label class="form-label">Date Woven</label>
          <input type="text" id="date_woven" name="date_woven" class="form-control form-control-sm" placeholder="dd-mm-yyyy" value="<?= htmlspecialchars($_POST['date_woven'] ?? '') ?>">
        </div>      
        <div class="col-md-1">
          <label class="form-label">Cut Mark</label>
          <input name="cut_mark" class="form-control form-control-sm" value="<?= htmlspecialchars($_POST['cut_mark'] ?? '') ?>">
        </div>
        <div class="col-md-1">
          <label class="form-label">Status</label>
          <input name="status" class="form-control form-control-sm" value="<?= htmlspecialchars($_POST['status'] ?? '') ?>">
        </div>
      </div>

      <!-- baris 2: Sebab Kerusakan (full width) -->
      <div class="mb-3">
        <label class="form-label">Remark</label>
        <textarea name="remark" class="form-control" rows="2"><?= htmlspecialchars($_POST['remark'] ?? '') ?></textarea>
      </div>

      <!-- baris 3: Settlement of Account | Lokasi | Upload File (kecil) -->
      <div class="row g-2 mb-3">
        <div class="col-md-3">
          <label class="form-label">Settlement of Account</label>
          <input type="text" id="settlement_of_account" name="settlement_of_account" class="form-control form-control-sm" placeholder="dd-mm-yyyy" value="<?= htmlspecialchars($_POST['settlement_of_account'] ?? '') ?>">
        </div>

        <div class="col-md-3">
          <label class="form-label">Lokasi</label>
          <input name="lokasi" class="form-control form-control-sm" value="<?= htmlspecialchars($_POST['lokasi'] ?? '') ?>">
        </div>

        <div class="col-md-6">
          <label class="form-label">Upload File (Opsional)</label>
          <div class="input-group input-group-sm">
            <button type="button" class="btn btn-outline-secondary" id="btnSelectFile">Pilih File</button>
            <span class="form-control" id="fileNameDisplay" style="overflow:hidden;white-space:nowrap;text-overflow:ellipsis;">Belum ada file</span>
            <button type="button" class="btn btn-outline-danger" id="btnClearFile" title="Hapus file" aria-label="Hapus file" disabled>
              <i class="bi bi-trash"></i>
            </button>
            <input type="file" name="file" id="fileInput" class="d-none" />
          </div>
        </div>
      </div>

      <button class="btn btn-primary" type="submit">Simpan</button>
      <a href="index.php" class="btn btn-secondary">Batal</a>
    </form>
  </div>
</div>

<!-- scripts -->
<script src="https://cdn.jsdelivr.net/npm/flatpickr"></script>
<script>
  flatpickr("#date_woven", { dateFormat: "d-m-Y", allowInput: true, altInput: false });
  flatpickr("#settlement_of_account", { dateFormat: "d-m-Y", allowInput: true, altInput: false });
</script>
<script>
  (function(){
    const fileInput = document.getElementById('fileInput');
    const btnSelect = document.getElementById('btnSelectFile');
    const btnClear = document.getElementById('btnClearFile');
    const display = document.getElementById('fileNameDisplay');

    if (!fileInput || !btnSelect || !btnClear || !display) return;

    // klik tombol pilih -> buka file dialog
    btnSelect.addEventListener('click', () => fileInput.click());

    // ketika ada perubahan file
    fileInput.addEventListener('change', () => {
      if (fileInput.files && fileInput.files.length > 0) {
        display.textContent = fileInput.files[0].name;
        btnClear.disabled = false;
      } else {
        display.textContent = 'Belum ada file';
        btnClear.disabled = true;
      }
    });

    // tombol hapus: kosongkan pilihan file
    btnClear.addEventListener('click', () => {
      // clear selection
      try {
        fileInput.value = '';
      } catch (e) {
        // fallback: buat input baru jika browser menolak assignment
        const newInput = fileInput.cloneNode();
        fileInput.parentNode.replaceChild(newInput, fileInput);
      }
      display.textContent = 'Belum ada file';
      btnClear.disabled = true;
    });

    // init: disable tombol hapus jika belum ada file terpilih
    btnClear.disabled = !(fileInput && fileInput.files && fileInput.files.length > 0);
  })();
</script>
</body>
</html>