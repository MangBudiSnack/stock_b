<?php include 'db.php'; ?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Scan QR Code</title>

<!-- favicon -->
<link rel="icon" type="image/png" href="assets/img/logo.png">
<link rel="shortcut icon" href="assets/img/logo.png">
<meta name="theme-color" content="#ffffff">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
</head>
<body>
<div class="container mt-4">
    <div class="card p-4 position-relative">
      <div class="d-flex align-items-center justify-content-between mb-3">
        <div class="d-flex align-items-center">
          <a href="index.php" title="Kembali ke Daftar" class="me-3">
            <img src="assets/img/logo.png" alt="Logo" style="height:36px; max-height:36px;" onerror="this.style.display='none'">
          </a>
          <h4 class="mb-0">Scan QR Code</h4>
        </div>
        <!-- right side kept empty for consistency -->
      </div>
        
        <div class="text-center">
            <div id="reader"></div>
            <div id="result"></div>
        </div>

        <div class="text-center mt-3">
            <a href="index.php" class="btn btn-secondary">Kembali</a>
        </div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode"></script>
<script>
function onScanSuccess(decodedText, decodedResult) {
    document.getElementById('result').innerHTML = `
        <div class="alert alert-success">
            QR Code terdeteksi: ${decodedText}
        </div>
    `;
    // Tambahkan logika untuk mencari data berdasarkan QR code
    window.location.href = 'index.php?search=' + encodeURIComponent(decodedText);
}

let html5QrcodeScanner = new Html5QrcodeScanner(
    "reader", { fps: 10, qrbox: 250 });
html5QrcodeScanner.render(onScanSuccess);
</script>
</body>
</html>