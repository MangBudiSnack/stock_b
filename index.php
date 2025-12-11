<?php
clearstatcache();
include 'db.php'; ?>

<?php
// helper function untuk build pagination URL sambil preserve params lain
function buildPaginationUrl($pageNum) {
    $params = $_GET;
    $params['page'] = $pageNum;
    return 'index.php?' . http_build_query($params);
}
?>

<?php
// ambil daftar customer unik + hitungan
$customers = [];
$resCust = $conn->query("SELECT customer, COUNT(*) AS cnt FROM data WHERE customer IS NOT NULL AND customer <> '' GROUP BY customer ORDER BY customer ASC");
if ($resCust) {
    while ($r = $resCust->fetch_assoc()) $customers[] = $r;
}

// --- new: ambil jumlah per lokasi untuk tabel lokasi kecil ---
$locationCounts = [];
$resLoc = $conn->query("SELECT lokasi, COUNT(*) AS cnt FROM data WHERE lokasi IS NOT NULL AND lokasi <> '' GROUP BY lokasi ORDER BY lokasi ASC");
if ($resLoc) {
    while ($lr = $resLoc->fetch_assoc()) {
        $locKey = trim($lr['lokasi']);
        if ($locKey === '') continue;
        $locationCounts[$locKey] = intval($lr['cnt']);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Data & QR Code</title>

    <!-- tambahkan favicon -->
    <link rel="icon" type="image/png" href="assets/img/logo.png">
    <link rel="shortcut icon" href="assets/img/favicon.ico">
    <meta name="theme-color" content="rgba(255, 255, 255, 0)">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">

    <!-- bootstrap icons harus ada di head supaya ikon tampil -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

    <style>
        /* logo sekarang diposisikan relatif ke .card (kiri) */
        .card.position-relative { position: relative; }
        .card .logo {
            position: absolute;
            top: 14px;
            left: 14px;    /* pindah ke kiri */
            max-height: 60px;
            z-index: 5;
        }
        /* beri ruang pada header agar logo tidak menutupi judul */
        .card .title {
            padding-left: 90px; /* sesuaikan jika logo lebih besar */
        }
        /* tambahkan style untuk sort icon */
        .sort-icon {
            cursor: pointer;
            margin-left: 5px;
        }
        .sort-icon:hover {
            opacity: 0.7;
        }

        /* QR cell: gambar + tombol dalam 1 baris horizontal */
        .qr-cell {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
        }
        .qr-cell .left {
            display: none;
        }
        .qr-cell .controls {
            display: flex;
            gap: 8px;
            align-items: center;
        }
        .qr-cell .controls .btn {
            width: 36px;
            height: 36px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1rem;
        }

        /* print-only modal: hanya area modal yang tercetak (gunakan display:none agar layout lain tidak memengaruhi) */
        @media print {
            @page { size: auto; margin: 8mm; } /* kecilkan margin bila perlu */

            /* sembunyikan semua elemen terlebih dahulu */
            body * { display: none !important; }

            /* tampilkan container modal dan area print */
            .modal, .modal * { display: none !important; } /* default sembunyikan modal agar kita tunjukkan yang benar di bawah */
            #qrPrintModal, #qrPrintModal * { display: block !important; }
            .print-area, .print-area * { display: block !important; }

            /* pastikan modal berada di atas dan memenuhi halaman tunggal */
            #qrPrintModal {
                position: fixed !important;
                top: 0 !important;
                left: 0 !important;
                width: 100% !important;
                height: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                overflow: visible !important;
                background: white !important;
                box-shadow: none !important;
            }
            #qrPrintModal .modal-dialog {
                max-width: none !important;
                margin: 0 auto !important;
            }
            #qrPrintModal .modal-body {
                display: flex;
                align-items: center;
                justify-content: center;
                height: 100vh;
                box-sizing: border-box;
                padding: 0 !important;
            }

            /* batasi ukuran gambar agar tidak memecah halaman */
            #qrPrintImg {
                max-width: 90% !important;
                max-height: 90vh !important;
                width: auto !important;
                height: auto !important;
                margin: 0 auto !important;
                display: block !important;
            }

            /* hindari page breaks */
            .print-area { page-break-inside: avoid !important; page-break-after: avoid !important; page-break-before: avoid !important; }
            .modal, .modal * {
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }
        }

        /* live search dropdown */
        #searchSuggestions {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        .search-suggestion-item {
            padding: 8px 12px;
            cursor: pointer;
            border-bottom: 1px solid #f0f0f0;
            transition: background-color 0.2s;
        }
        .search-suggestion-item:hover {
            background-color: #f8f9fa;
        }
        .search-suggestion-item.active {
            background-color: #e7f3ff;
        }
        .search-suggestion-type {
            font-size: 0.85rem;
            color: #666;
        }
        .search-suggestion-noroll {
            font-weight: bold;
            color: #333;
        }

        /* wrap text untuk kolom baru */
        table tbody td {
            overflow-wrap: break-word;
            word-break: break-word;
            white-space: normal;
        }
        /* perkecil font di tabel agar semua konten rapi tanpa wrap */
        .table {
            font-size: 0.80rem;
        }
        .table thead th {
            font-size: 0.75rem;
            padding: 0.4rem 0.5rem;
        }
        .table tbody td {
            padding: 0.35rem 0.4rem;
            line-height: 1.3;
        }
        .table .btn {
            padding: 0.2rem 0.4rem;
            font-size: 0.70rem;
        }
    </style>
</head>
<body>

<div class="container position-relative">
  <div class="card p-4 position-relative"> <!-- tambahkan position-relative di sini -->
     <img class="logo" src="assets/img/logo.png" alt="logo"> <!-- logo di kanan -->
    <h2 class="text-center mb-4">STOCK B</h2>
    <p class="text-center mb-2" style="font-size: 0.9rem; font-style: italic; color: #666; margin-top: -12px;">by Packing Dept</p>
     <div class="row">
       <div class="col-12">
         <!-- area utama: tombol, search, dan tabel -->
         <div class="d-flex justify-content-between align-items-center mb-3">
           <div class="d-flex align-items-center gap-2">
             <a href="add.php" class="btn btn-success">+ Tambah Data</a>
             <a href="scan.php" class="btn btn-primary"><i class="bi bi-qr-code-scan"></i> Scan QR Code</a>
             <a href="rekap.php" class="btn btn-secondary"><i class="bi bi-list-check"></i> Rekap Data</a>
           </div>
 
           <form class="d-flex position-relative" method="GET" id="searchForm">
               <div class="position-relative flex-grow-1">
                 <input class="form-control me-2" id="searchInput" type="search" name="search" 
                        placeholder="Cari No Roll atau Type....." 
                        value="<?= isset($_GET['search']) ? htmlspecialchars($_GET['search']) : '' ?>"
                        autocomplete="off">
                 <!-- dropdown saran live search -->
                 <div id="searchSuggestions" class="position-absolute bg-white border rounded shadow-sm" 
                      style="top:100%; left:0; right:0; max-height:300px; overflow-y:auto; display:none; z-index:1000;">
                 </div>
               </div>
               <!-- jika ada filter customer tetap dipertahankan saat search -->
               <?php if (!empty($_GET['customer'])): ?>
                   <input type="hidden" name="customer" value="<?= htmlspecialchars($_GET['customer']) ?>">
               <?php endif; ?>
               <button class="btn btn-primary" type="submit">Cari</button>
           </form>
         </div>

         <!-- Lokasi table removed -->
         <table class="table table-striped table-bordered text-center align-middle table-sm">
             <thead class="table-dark">
                 <tr>
                     <th>No</th>
                     <th>
                       <div class="d-flex align-items-center">
                         <span class="me-2">Customer</span>
                         <div class="dropdown">
                           <button class="btn btn-sm btn-outline-light" type="button" id="customerDropdown" data-bs-toggle="dropdown" aria-expanded="false" title="Filter customer">
                             <i class="bi bi-caret-down-fill"></i>
                           </button>
                           <ul class="dropdown-menu dropdown-menu-end" aria-labelledby="customerDropdown" style="min-width:240px;">
                             <li>
                             <a class="dropdown-item <?= empty($_GET['customer']) ? 'active' : '' ?>" href="#" data-cust="">
                               Semua
                               <span class="badge bg-secondary float-end"><?= array_sum(array_column($customers, 'cnt')) ?: 0 ?></span>
                             </a>
                             </li>
                             <?php foreach ($customers as $c):
                                 $custName = $c['customer'];
                                 $isActive = (isset($_GET['customer']) && trim($_GET['customer']) === trim($custName)) ? 'active' : '';
                             ?>
                             <li>
                               <a class="dropdown-item <?= $isActive ?>" href="#" data-cust="<?= htmlspecialchars($custName, ENT_QUOTES) ?>">
                                 <?= htmlspecialchars($custName) ?>
                                 <span class="badge bg-secondary float-end"><?= intval($c['cnt']) ?></span>
                               </a>
                             </li>
                             <?php endforeach; ?>
                           </ul>
                         </div>
                       </div>
                     </th>
                     <th>Type Kain</th>
                     <th>
                         Roll
                         <i class="bi bi-arrow-down-up sort-icon" onclick="sortBy('no_roll')"></i>
                     </th>
                    <th style="word-wrap: break-word;">Mc</th>
                    <th style="word-wrap: break-word;">WB</th>
                    <th style="word-wrap: break-word;">Date Woven</th>
                    <th style="word-wrap: break-word;">Cut Mark</th>
                    <th style="word-wrap: break-word;">Status</th>
                    <th style="word-wrap: break-word;">Remark</th>
                    <th style="word-wrap: break-word;">Settlement of Account</th>
                    <th style="word-wrap: break-word;">Lokasi</th>
                     <th>QR Code</th>
                 </tr>
             </thead>
             <tbody>
                 <?php
                 // sanitize & allow limits for sort field
                 $allowedSort = ['id', 'no_roll', 'tahun'];
                 $sort = isset($_GET['sort']) && in_array($_GET['sort'], $allowedSort) ? $_GET['sort'] : 'id';
                 $order = isset($_GET['order']) && strtoupper($_GET['order']) === 'DESC' ? 'DESC' : 'ASC';
                 $orderBy = "ORDER BY $sort $order";

                 // build dynamic WHERE with optional search + customer filter
                 $whereClauses = [];
                 if (!empty($_GET['search'])) {
                     $search = $conn->real_escape_string($_GET['search']);
                     $whereClauses[] = "(no_roll LIKE '%$search%' OR type_kain LIKE '%$search%')";
                 }
                 if (!empty($_GET['customer'])) {
                     // trim to avoid trailing spaces mismatch
                     $cust = trim($conn->real_escape_string($_GET['customer']));
                     $whereClauses[] = "TRIM(customer) = '$cust'";
                 }
                 $where = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

                 // pagination
                 $limit = isset($_GET['limit']) ? intval($_GET['limit']) : 20;
                 if ($limit <= 0) $limit = 0; // 0 = tampilkan semua
                 elseif (!in_array($limit, [20, 50, 100])) $limit = 20; // default 20

                 $page = isset($_GET['page']) ? max(1, intval($_GET['page'])) : 1;

                 // count total rows
                 $countResult = $conn->query("SELECT COUNT(*) as total FROM data $where");
                 $countRow = $countResult->fetch_assoc();
                 $totalRows = intval($countRow['total']);

                 // hitung total pages
                 if ($limit === 0) {
                     $totalPages = 1;
                     $offset = 0;
                 } else {
                     $totalPages = ceil($totalRows / $limit);
                     $offset = ($page - 1) * $limit;
                 }

                 // fetch data dengan limit & offset
                 if ($limit > 0) {
                     $result = $conn->query("SELECT * FROM data $where $orderBy LIMIT $limit OFFSET $offset");
                 } else {
                     $result = $conn->query("SELECT * FROM data $where $orderBy");
                 }

                 $no = 1;
                 if ($result->num_rows > 0) {
                     while ($row = $result->fetch_assoc()) {
                         $id = (int)$row['id'];
                         $type_kain = htmlspecialchars($row['type_kain'] ?? '');
                         $no_roll = htmlspecialchars($row['no_roll'] ?? '');
                         $file = $row['file'] ?? null;
                         $qrcode = $row['qrcode'] ?? null;

                         // data kolom baru (ambil dari DB atau set kosong jika tidak ada)
                         $mc = htmlspecialchars($row['mc'] ?? '');
                         $wb = htmlspecialchars($row['wb'] ?? '');
                         // tampilkan hanya tanggal (dd-mm-yyyy) jika ada
                         $rawDateWoven = $row['date_woven'] ?? '';
                         $date_woven = '';
                         if (!empty($rawDateWoven) && strtotime($rawDateWoven) !== false) {
                             $date_woven = date('d-m-Y', strtotime($rawDateWoven));
                         }

                         $cut_mark = htmlspecialchars($row['cut_mark'] ?? '');
                         $status = htmlspecialchars($row['status'] ?? '');
                         $sebab_kerusakan = htmlspecialchars($row['sebab_kerusakan'] ?? '');
                         // settlement: tampilkan hanya tanggal
                         $rawSettlement = $row['settlement_of_account'] ?? '';
                         $settlement = '';
                         if (!empty($rawSettlement) && strtotime($rawSettlement) !== false) {
                             $settlement = date('d-m-Y', strtotime($rawSettlement));
                         }
                         $lokasi = htmlspecialchars($row['lokasi'] ?? '');
                         // ambil remark dari baris
                         $remark = htmlspecialchars($row['remark'] ?? '');

                         // QR controls
                         $qEscHtml = htmlspecialchars($qrcode ?? '', ENT_QUOTES, 'UTF-8');
                         $qEscRaw = $qrcode ?? '';
                         $noRollRaw = $row['no_roll'] ?? '';
                         $urlJson = $qEscRaw ? json_encode($qEscRaw) : 'null';
                         $noRollJson = json_encode($noRollRaw);

                         $leftHtml = "<div class='left' aria-hidden='true'></div>";
                         if ($qEscRaw) {
                             $viewBtn = "<button type='button' onclick='viewImage(" . $urlJson . ", " . $noRollJson . ")' class='btn btn-sm btn-outline-primary' title='View QR'><i class='bi bi-eye'></i></button>";
                         } else {
                             $viewBtn = "<button class='btn btn-sm btn-outline-primary' disabled title='View QR'><i class='bi bi-eye'></i></button>";
                         }

                         $lihatBtn = $file ? "<a href='".htmlspecialchars($file)."' target='_blank' class='btn btn-sm btn-outline-info' title='Lihat Data'><i class='bi bi-file-earmark-text'></i></a>"
                                           : "<button class='btn btn-sm btn-outline-secondary' disabled title='Lihat Data'><i class='bi bi-file-earmark-text'></i></button>";
                         $editBtn  = "<a href='edit.php?id={$id}' class='btn btn-sm btn-outline-warning' title='Edit'><i class='bi bi-pencil'></i></a>";
                         $deleteBtn= "<a href='delete.php?id={$id}' class='btn btn-sm btn-outline-danger' onclick='return confirm(\"Yakin hapus data?\")' title='Hapus'><i class='bi bi-trash'></i></a>";

                         $controls = "<div class='controls'>{$viewBtn}{$lihatBtn}{$editBtn}{$deleteBtn}</div>";
                         $qrHtml = "<div class='qr-cell'>{$leftHtml}{$controls}</div>";

                         echo "<tr>
                                 <td>{$no}</td>
                                 <td>" . htmlspecialchars($row['customer'] ?? '') . "</td>
                                 <td>{$type_kain}</td>
                                 <td>{$no_roll}</td>
                                 <td style='word-wrap: break-word; max-width:80px;'>{$mc}</td>
                                 <td style='word-wrap: break-word; max-width:80px;'>{$wb}</td>
                                 <td style='word-wrap: break-word; max-width:100px;'>{$date_woven}</td>
                                 <td style='word-wrap: break-word; max-width:100px;'>{$cut_mark}</td>
                                 <td style='word-wrap: break-word; max-width:80px;'>{$status}</td>
                                 <td style='word-wrap: break-word; max-width:220px;'>{$remark}</td>
                                 <td style='word-wrap: break-word; max-width:120px;'>{$settlement}</td>
                                 <td style='word-wrap: break-word; max-width:120px;'>{$lokasi}</td>
                                 <td>{$qrHtml}</td>
                               </tr>";
                         $no++;
                     }
                 } else {
                     echo "<tr><td colspan='12'>Tidak ada data</td></tr>";
                 }
                 ?>
               </tbody>
             </table>
           </div>
         </div>
       </div>

      <!-- Pagination Controls -->
      <div class="d-flex justify-content-between align-items-center mt-3">
        <!-- Limit Selector -->
        <div>
          <label class="me-2">Tampilkan:</label>
          <form method="GET" class="d-inline" id="limitForm">
            <select name="limit" class="form-select form-select-sm d-inline" style="width:auto;" onchange="applyLimitPage(this.value, 1)">
              <option value="20" <?= ($limit === 20) ? 'selected' : '' ?>>20</option>
              <option value="50" <?= ($limit === 50) ? 'selected' : '' ?>>50</option>
              <option value="100" <?= ($limit === 100) ? 'selected' : '' ?>>100</option>
              <option value="0" <?= ($limit === 0) ? 'selected' : '' ?>>Semua</option>
            </select>
            <!-- preserve existing filter params -->
            <?php if (!empty($_GET['search'])): ?>
              <input type="hidden" name="search" value="<?= htmlspecialchars($_GET['search']) ?>">
            <?php endif; ?>
            <?php if (!empty($_GET['customer'])): ?>
              <input type="hidden" name="customer" value="<?= htmlspecialchars($_GET['customer']) ?>">
            <?php endif; ?>
            <?php if (!empty($_GET['sort'])): ?>
              <input type="hidden" name="sort" value="<?= htmlspecialchars($_GET['sort']) ?>">
            <?php endif; ?>
            <?php if (!empty($_GET['order'])): ?>
              <input type="hidden" name="order" value="<?= htmlspecialchars($_GET['order']) ?>">
            <?php endif; ?>
          </form>
          <small class="text-muted ms-2">Total: <?= $totalRows ?> data</small>
        </div>

        <!-- Page Navigation (only if multiple pages) -->
        <?php if (!empty($totalPages) && $totalPages > 1): ?>
        <nav>
          <ul class="pagination pagination-sm mb-0">
            <!-- First / Prev -->
            <?php if ($page > 1): ?>
              <li class="page-item"><a class="page-link" href="<?= buildPaginationUrl(1) ?>">«</a></li>
              <li class="page-item"><a class="page-link" href="<?= buildPaginationUrl($page - 1) ?>">‹</a></li>
            <?php else: ?>
              <li class="page-item disabled"><span class="page-link">«</span></li>
              <li class="page-item disabled"><span class="page-link">‹</span></li>
            <?php endif; ?>

            <!-- Page Numbers -->
            <?php
              $startPage = max(1, $page - 2);
              $endPage = min($totalPages, $page + 2);
              if ($startPage > 1) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
              for ($i = $startPage; $i <= $endPage; $i++):
                $active = ($i === $page) ? 'active' : '';
            ?>
              <li class="page-item <?= $active ?>"><a class="page-link" href="<?= buildPaginationUrl($i) ?>"><?= $i ?></a></li>
            <?php endfor;
              if ($endPage < $totalPages) echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
            ?>

            <!-- Next / Last -->
            <?php if ($page < $totalPages): ?>
              <li class="page-item"><a class="page-link" href="<?= buildPaginationUrl($page + 1) ?>">›</a></li>
              <li class="page-item"><a class="page-link" href="<?= buildPaginationUrl($totalPages) ?>">»</a></li>
            <?php else: ?>
              <li class="page-item disabled"><span class="page-link">›</span></li>
              <li class="page-item disabled"><span class="page-link">»</span></li>
            <?php endif; ?>
          </ul>
        </nav>
        <?php endif; ?>
      </div>
     </div>
   </div>
 </div>

<!-- tambahkan modal cetak QR di akhir body (sebelum script) -->
<div class="modal fade" id="qrPrintModal" tabindex="-1" aria-labelledby="qrPrintModalLabel" aria-hidden="true">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <div class="modal-body text-center print-area">
        <img id="qrPrintImg" src="" alt="QR Code" class="img-fluid" style="max-width: 320px;">
        <div id="qrNoRoll" class="mt-3 fw-bold" style="font-size:1.1rem;"></div>
      </div>
      <div class="modal-footer">
        <div class="d-flex justify-content-center gap-3 w-100">
          <button type="button" class="btn btn-sm btn-success" id="modalDownloadBtn" title="Download QR"><i class="bi bi-download"></i></button>
          <button type="button" class="btn btn-sm btn-primary" id="modalPrintBtn" title="Print QR"><i class="bi bi-printer"></i></button>
          <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal" title="Tutup"><i class="bi bi-x-circle"></i></button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Bootstrap JS (dropdown) -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function applyCustomerFilter(customer) {
    const params = new URLSearchParams(window.location.search);
    if (customer) params.set('customer', customer);
    else params.delete('customer');
    params.delete('page');
    window.location.search = params.toString();
}

function sortBy(field) {
    const params = new URLSearchParams(window.location.search);
    const curSort = params.get('sort');
    const curOrder = (params.get('order') || 'ASC').toUpperCase();
    let newOrder = 'ASC';
    if (curSort === field) {
        newOrder = (curOrder === 'ASC') ? 'DESC' : 'ASC';
    }
    params.set('sort', field);
    params.set('order', newOrder);
    params.delete('page');
    window.location.search = params.toString();
}

// replace previous printImage() with a general modal opener
let currentQRUrl = ''; // store current QR URL for download
function openQRModal(url, noRoll = '', autoPrint = false) {
     if (!url) return;
     currentQRUrl = url; // save untuk download
     const img = document.getElementById('qrPrintImg');
     img.src = url;
     const noRollEl = document.getElementById('qrNoRoll');
     noRollEl.textContent = noRoll || '';
 
     const modalEl = document.getElementById('qrPrintModal');
     const modal = new bootstrap.Modal(modalEl, {});
     const printBtn = document.getElementById('modalPrintBtn');
     const downloadBtn = document.getElementById('modalDownloadBtn');

     // callback to print only modal area (uses print-only CSS)
     function onModalPrint() {
         window.print();
     }

     // callback untuk download QR
     function onModalDownload() {
         if (!currentQRUrl) return;
         const link = document.createElement('a');
         link.href = currentQRUrl;
         link.download = currentQRUrl.split('/').pop() || 'qrcode.png'; // ambil nama file atau default
         document.body.appendChild(link);
         link.click();
         document.body.removeChild(link);
     }

     // ensure not attaching duplicate listeners
     printBtn.removeEventListener('click', onModalPrint);
     printBtn.addEventListener('click', onModalPrint);
     downloadBtn.removeEventListener('click', onModalDownload);
     downloadBtn.addEventListener('click', onModalDownload);

     // show modal
     modal.show();

     if (autoPrint) {
         const triggerPrint = () => {
            // delay untuk memastikan modal tampil dan gambar terload sempurna
            setTimeout(() => {
                window.print();
                modal.hide();
            }, 500);
        };
        if (img.complete) {
            triggerPrint();
        } else {
            img.onload = triggerPrint;
            img.onerror = function () {
                console.warn('Gagal memuat gambar QR: ' + url);
            };
        }
    }

     // cleanup on modal hide
     modalEl.addEventListener('hidden.bs.modal', function () {
         img.src = '';
         noRollEl.textContent = '';
         currentQRUrl = '';
         printBtn.removeEventListener('click', onModalPrint);
         downloadBtn.removeEventListener('click', onModalDownload);
     }, { once: true });
 }
 
 // helper: buka modal untuk melihat (tanpa auto print)
 function viewImage(url, noRoll) {
     openQRModal(url, noRoll, false);
 }
 
 // helper: buka modal dan langsung print
 function printImage(url, noRoll) {
     openQRModal(url, noRoll, true);
 }
 
 // attach click listeners on dropdown items (existing)
 document.addEventListener('DOMContentLoaded', function() {
     document.querySelectorAll('.dropdown-item[data-cust]').forEach(function(el) {
         el.addEventListener('click', function(e) {
             e.preventDefault();
             applyCustomerFilter(this.dataset.cust || '');
         });
     });
 });
</script>

<script>
document.addEventListener('DOMContentLoaded', function() {
  // live search functionality (fixed / closed properly)
  const searchInput = document.getElementById('searchInput');
  const searchSuggestions = document.getElementById('searchSuggestions');
  let highlightedIndex = -1;

  function hideSuggestions() {
    searchSuggestions.style.display = 'none';
    highlightedIndex = -1;
  }

  function updateHighlight(items) {
    items.forEach((item, idx) => item.classList.toggle('active', idx === highlightedIndex));
  }

  if (searchInput) {
    searchInput.addEventListener('input', function () {
      const query = this.value.trim();
      if (query.length < 2) {
        hideSuggestions();
        return;
      }
      fetch('search_api.php?q=' + encodeURIComponent(query))
        .then(response => response.json())
        .then(data => {
          if (!Array.isArray(data) || data.length === 0) {
            hideSuggestions();
            return;
          }
          searchSuggestions.innerHTML = data.map((item, idx) => `
                <div class="search-suggestion-item" data-idx="${idx}" data-value="${item.no_roll}">
                    <div class="search-suggestion-type">${item.type_kain}</div>
                    <div class="search-suggestion-noroll">${item.no_roll}</div>
                </div>
            `).join('');
          searchSuggestions.style.display = 'block';
          highlightedIndex = -1;
          searchSuggestions.querySelectorAll('.search-suggestion-item').forEach(item => {
            item.addEventListener('click', function () {
              searchInput.value = this.dataset.value;
              hideSuggestions();
              document.getElementById('searchForm').submit();
            });
          });
        })
        .catch(err => {
          console.error('Search API error:', err);
          hideSuggestions();
        });
    });

    searchInput.addEventListener('keydown', function (e) {
      const items = searchSuggestions.querySelectorAll('.search-suggestion-item');
      if (e.key === 'ArrowDown') {
        e.preventDefault();
        highlightedIndex = Math.min(highlightedIndex + 1, items.length - 1);
        updateHighlight(items);
      } else if (e.key === 'ArrowUp') {
        e.preventDefault();
        highlightedIndex = Math.max(highlightedIndex - 1, -1);
        updateHighlight(items);
      } else if (e.key === 'Enter' && highlightedIndex >= 0) {
        e.preventDefault();
        const selected = items[highlightedIndex];
        searchInput.value = selected.dataset.value;
        hideSuggestions();
        document.getElementById('searchForm').submit();
      } else if (e.key === 'Escape') {
        hideSuggestions();
      }
    });
  }

  // hide suggestions when clicking outside
  document.addEventListener('click', function (e) {
    if (!e.target.closest('#searchInput') && !e.target.closest('#searchSuggestions')) {
      hideSuggestions();
    }
  });
});
</script>

<script>
// fungsi untuk mengubah limit dan reset page (dipanggil onchange pada select)
function applyLimitPage(limit, page = 1) {
    const params = new URLSearchParams(window.location.search);
    // jika memilih "Semua" (value 0) kita set limit=0
    params.set('limit', String(parseInt(limit, 10)));
    params.set('page', String(page || 1));
    // pindah ke query baru
    window.location.search = params.toString();
}
</script>
</body>
</html>