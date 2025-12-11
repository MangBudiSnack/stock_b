<?php
// rekap.php (versi perbaikan untuk error setCellValueByColumnAndRow)
include 'db.php';
require 'vendor/autoload.php';

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;

// --- Ambil data utama ---
$res = $conn->query("SELECT * FROM data ORDER BY id ASC");
$rows = [];
while ($r = $res->fetch_assoc()) $rows[] = $r;

// --- pastikan $columns didefinisikan untuk render HTML (kecualikan kolom 'file' dan 'qrcode') ---
$columns = [];
if (!empty($rows) && is_array($rows[0])) {
    $cols = array_keys($rows[0]);
    // filter kolom yang tidak ingin ditampilkan
    $cols = array_filter($cols, function($c){ return $c !== 'file' && $c !== 'qrcode'; });
    // gunakan array_values agar index numerik
    $columns = array_values($cols);
}

// --- Bangun daftar customer dan years dari data yang ada (tahun diambil dari settlement_of_account terlebih dahulu) ---
$customers_list = [];
$years_set = [];
$summary_data = []; // key: customer_year => count
foreach ($rows as $r) {
    $cust = trim($r['customer'] ?? '');
    if ($cust !== '' && !in_array($cust, $customers_list, true)) $customers_list[] = $cust;

    // ambil tahun dari settlement_of_account dulu, jika kosong pakai date_woven, lalu tanggal_input
    $year = null;
    if (!empty($r['settlement_of_account']) && strtotime($r['settlement_of_account']) !== false) {
        $year = date('Y', strtotime($r['settlement_of_account']));
    } elseif (!empty($r['date_woven']) && strtotime($r['date_woven']) !== false) {
        $year = date('Y', strtotime($r['date_woven']));
    } elseif (!empty($r['tanggal_input']) && strtotime($r['tanggal_input']) !== false) {
        $year = date('Y', strtotime($r['tanggal_input']));
    }

    if ($year !== null) {
        $years_set[$year] = true;
        $key = $cust . '_' . $year;
        if (!isset($summary_data[$key])) $summary_data[$key] = 0;
        $summary_data[$key]++;
    } else {
        // jika tidak ada year, tetap hitung di bucket "unknown" (opsional)
        $key = $cust . '_';
        if (!isset($summary_data[$key])) $summary_data[$key] = 0;
        $summary_data[$key]++;
    }
}

// urutkan customer dan years
sort($customers_list, SORT_NATURAL | SORT_FLAG_CASE);
$years_list = array_keys($years_set);
sort($years_list, SORT_NUMERIC);

// --- Hitung jumlah per lokasi (gunakan kolom lokasi, bukan keterangan) ---
$locationCounts = [];
foreach ($rows as $r) {
    $loc = trim($r['lokasi'] ?? '');
    if ($loc === '') continue;
    if (!isset($locationCounts[$loc])) $locationCounts[$loc] = 0;
    $locationCounts[$loc]++;
}
if (!empty($locationCounts)) ksort($locationCounts, SORT_NATURAL);

// --- Warna untuk Excel (ARGB) ---
$excelColors = [
    2019 => 'FFFF4D4D', // Merah
    2020 => 'FFFF4D4D', // Merah
    2021 => 'FFFF4D4D', // Merah
    2022 => 'FFFFFF00', // Kuning
    2023 => 'FF28A745', // Hijau
    2024 => 'FF000000', // Hitam
    2025 => 'FFFFFFFF', // Putih
];

// --- Generate XLSX ketika diminta ---
if (isset($_GET['action']) && $_GET['action'] === 'download') {
    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    // --- Tuliskan header tabel utama (dari kolom hasil query) ---
    if (!empty($rows)) {
        // ambil daftar kolom dari baris pertama, tetapi kecualikan kolom upload/file
        $columns = array_keys($rows[0]);
        $columns = array_filter($columns, function($c){ return $c !== 'file'; });

        // Header baris 1
        foreach (array_values($columns) as $i => $col) {
            $colLabel = $col;
            if ($col === 'id') $colLabel = 'No';
            elseif ($col === 'tanggal_input') $colLabel = 'Tanggal Input';
            elseif ($col === 'lokasi') $colLabel = 'Lokasi';
            elseif ($col === 'qrcode') $colLabel = 'QR Code';
            else $colLabel = ucfirst($col);

            $cell = Coordinate::stringFromColumnIndex($i + 1) . '1';
            $sheet->setCellValue($cell, $colLabel);
            // Bold header
            $sheet->getStyle($cell)->getFont()->setBold(true);
        }

        // Data mulai baris 2
        foreach ($rows as $rowIndex => $row) {
            foreach (array_values($columns) as $colIndex => $colName) {
                $value = $row[$colName] ?? '';
                $cellRow = $rowIndex + 2;
                $cellColIndex = $colIndex + 1;
                $cell = Coordinate::stringFromColumnIndex($cellColIndex) . $cellRow;

                if ($colName === 'tanggal_input' || $colName === 'date_woven' || $colName === 'settlement_of_account') {
                    $formattedDate = (!empty($value) && strtotime($value) !== false) ? date('d-m-Y', strtotime($value)) : $value;
                    $sheet->setCellValue($cell, $formattedDate);
                } elseif ($colName === 'id') {
                    $sheet->setCellValue($cell, $rowIndex + 1);
                } else {
                    $sheet->setCellValue($cell, $value);
                }
            }
        }
    } else {
        // jika tidak ada data, tulis pesan
        $sheet->setCellValue('A1', 'Tidak ada data');
    }

    // --- Buat pivot summary di sheet terpisah agar tidak membuat sheet utama sangat lebar ---
    $summarySheet = $spreadsheet->createSheet();
    $summarySheet->setTitle('Summary');

    // header
    $summaryRow = 1;
    $summaryCol = 1;
    $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($summaryCol) . $summaryRow, "Customer");
    $summarySheet->getStyle(Coordinate::stringFromColumnIndex($summaryCol) . $summaryRow)->getFont()->setBold(true);

    // tahun header
    $summaryCol++;
    foreach ($years_list as $year) {
        $cell = Coordinate::stringFromColumnIndex($summaryCol) . $summaryRow;
        $summarySheet->setCellValue($cell, $year);
        $summarySheet->getStyle($cell)->getFont()->setBold(true);
        // warna header sesuai $excelColors
        if (isset($excelColors[$year])) {
            $fillColor = $excelColors[$year];
            $fontColor = ($year == 2024) ? 'FFFFFFFF' : 'FF000000';
            $summarySheet->getStyle($cell)->applyFromArray([
                'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'color' => ['argb' => $fillColor]],
                'font' => ['color' => ['argb' => $fontColor]]
            ]);
        }
        $summaryCol++;
    }
    // header jumlah
    $cellJumlahHeader = Coordinate::stringFromColumnIndex($summaryCol) . $summaryRow;
    $summarySheet->setCellValue($cellJumlahHeader, "Jumlah");
    $summarySheet->getStyle($cellJumlahHeader)->getFont()->setBold(true);

    // isi customer per baris
    $summaryRow++;
    foreach ($customers_list as $cust) {
        $col = 1;
        $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($col) . $summaryRow, $cust);
        $col++;
        $custTotal = 0;
        foreach ($years_list as $year) {
            $cell = Coordinate::stringFromColumnIndex($col) . $summaryRow;
            $key = $cust . '_' . $year;
            $val = isset($summary_data[$key]) ? intval($summary_data[$key]) : 0;
            $summarySheet->setCellValue($cell, $val);
            // warna sel sesuai tahun
            if (isset($excelColors[$year])) {
                $fillColor = $excelColors[$year];
                $fontColor = ($year == 2024) ? 'FFFFFFFF' : 'FF000000';
                $summarySheet->getStyle($cell)->applyFromArray([
                    'fill' => ['fillType' => \PhpOffice\PhpSpreadsheet\Style\Fill::FILL_SOLID,'color' => ['argb' => $fillColor]],
                    'font' => ['color' => ['argb' => $fontColor]]
                ]);
            }
            $custTotal += $val;
            $col++;
        }
        // total customer
        $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($col) . $summaryRow, $custTotal);
        $summaryRow++;
    }

    // baris totals per tahun + grand total
    $summarySheet->setCellValue(Coordinate::stringFromColumnIndex(1) . $summaryRow, "Total");
    $summarySheet->getStyle(Coordinate::stringFromColumnIndex(1) . $summaryRow)->getFont()->setBold(true);
    $col = 2;
    $grandTotal = 0;
    foreach ($years_list as $year) {
        $yearTotal = 0;
        foreach ($customers_list as $cust) {
            $key = $cust . '_' . $year;
            if (isset($summary_data[$key])) $yearTotal += $summary_data[$key];
        }
        $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($col) . $summaryRow, $yearTotal);
        $grandTotal += $yearTotal;
        $col++;
    }
    $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($col) . $summaryRow, $grandTotal);
    $summarySheet->getStyle(Coordinate::stringFromColumnIndex($col) . $summaryRow)->getFont()->setBold(true);

    // --- Buat juga sheet kecil Lokasi (opsional) di sheet Summary di bagian kanan bawah ---
    // tulis lokasi mulai di kolom setelah pivot + 2 kolom kosong
    $locStartCol = $col + 2;
    $locRow = 1;
    $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($locStartCol) . $locRow, "Lokasi");
    $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($locStartCol + 1) . $locRow, "Jumlah");
    $summarySheet->getStyle(Coordinate::stringFromColumnIndex($locStartCol) . $locRow . ":" . Coordinate::stringFromColumnIndex($locStartCol + 1) . $locRow)
        ->getFont()->setBold(true);

    $locRow = 2;
    if (!empty($locationCounts)) {
        foreach ($locationCounts as $loc => $cnt) {
            $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($locStartCol) . $locRow, $loc);
            $summarySheet->setCellValue(Coordinate::stringFromColumnIndex($locStartCol + 1) . $locRow, $cnt);
            $locRow++;
        }
    } else {
        echo '<tr><td colspan="2" class="text-center text-muted">-</td></tr>';
    }

    // --- Auto-fit hanya pada sheet Summary dan pada sheet utama set batas lebar untuk kolom panjang ---
    // helper fungsi auto-fit sederhana
    $fitSheet = function($sheet) {
        $highestColumn = $sheet->getHighestColumn();
        $highestIndex = Coordinate::columnIndexFromString($highestColumn);
        $highestRow = $sheet->getHighestRow();
        for ($ci = 1; $ci <= $highestIndex; $ci++) {
            $colLetter = Coordinate::stringFromColumnIndex($ci);
            $maxLen = 0;
            for ($ri = 1; $ri <= $highestRow; $ri++) {
                $val = $sheet->getCell($colLetter . $ri)->getValue();
                if ($val === null) continue;
                $len = mb_strlen((string)$val);
                if ($len > $maxLen) $maxLen = $len;
            }
            $width = max(8, min(40, round($maxLen * 1.2) + 2)); // batasi max 40 untuk rapi
            $sheet->getColumnDimension($colLetter)->setWidth($width);
            if ($maxLen > 40) {
                $sheet->getStyle($colLetter . '1:' . $colLetter . $highestRow)->getAlignment()->setWrapText(true);
            }
        }
    };

    // terapkan auto-fit ringkasan (sheet Summary)
    $fitSheet($summarySheet);

    // untuk sheet utama: batasi lebar kolom (hindari file/path terlalu lebar)
    $mainHighest = $sheet->getHighestColumn();
    $mainIndex = Coordinate::columnIndexFromString($mainHighest);
    for ($ci = 1; $ci <= $mainIndex; $ci++) {
        $colLetter = Coordinate::stringFromColumnIndex($ci);
        // jika kolom berisi path atau qrcode (nama file) buat width sedang dan wrap
        $colHeader = strtolower($sheet->getCell($colLetter . '1')->getValue() ?? '');
        if (strpos($colHeader, 'file') !== false || strpos($colHeader, 'qrcode') !== false || strpos($colHeader, 'type') !== false) {
            $sheet->getColumnDimension($colLetter)->setWidth(30);
            $sheet->getStyle($colLetter . '1:' . $colLetter . $sheet->getHighestRow())->getAlignment()->setWrapText(true);
        } else {
            // small default
            $sheet->getColumnDimension($colLetter)->setWidth(12);
        }
    }

    // set active sheet kembali ke Summary agar user langsung lihat ringkasan (opsional)
    // $spreadsheet->setActiveSheetIndexByName('Summary');

    // Output file
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment;filename="rekap_data_' . date('Ymd_His') . '.xlsx"');
    header('Cache-Control: max-age=0');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}
?>
<!doctype html>
<html lang="id">
<head>
<meta charset="utf-8">
<title>Rekap Data</title>

<!-- favicon -->
<link rel="icon" type="image/png" href="assets/img/logo.png">
<link rel="shortcut icon" href="assets/img/logo.png">
<meta name="theme-color" content="#ffffff">

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">

<style>
.print-area { max-height: 70vh; overflow: auto; }

/* Warna kolom tahun di web */
.year-2019, .year-2020, .year-2021 {
    background-color: #ff4d4d !important; /* Merah */
    color: white !important;
}
.year-2022 {
    background-color: yellow !important;
    color: black !important;
}
.year-2023 {
    background-color: #28a745 !important; /* Hijau */
    color: white !important;
}
.year-2024 {
    background-color: black !important;
    color: white !important;
}
.year-2025 {
    background-color: white !important;
    color: black !important;
    border: 1px solid #000 !important;
}

/* Baris total */
.total-row td {
    font-weight: bold !important;
}

/* Styling kecil */
.table-sm th, .table-sm td { vertical-align: middle; }

/* cetak */
@media print {
  .no-print { display:none; }
  body { margin: 10mm; }
}
</style>
</head>
<body class="bg-light">
<div class="container mt-4">
  <div class="card p-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
      <div class="d-flex align-items-center">
        <a href="index.php" class="me-3">
          <img src="assets/img/logo.png" alt="Logo" style="height:46px;max-height:60px;" onerror="this.style.display='none'">
        </a>
        <div>
          <h2 class="mb-0">STOCK B</h2>
          <small class="text-muted">Rekap Data</small>
        </div>
      </div>
      <div class="no-print">
        <a href="rekap.php?action=download" class="btn btn-sm btn-success"><i class="bi bi-download"></i> Download Data</a>
        <button class="btn btn-sm btn-primary" onclick="window.print()"><i class="bi bi-printer"></i> Print</button>
        <a href="index.php" class="btn btn-sm btn-light"><i class="bi bi-arrow-left"></i> Kembali</a>
      </div>
    </div>

    <div class="print-area border rounded p-2">
      <table class="table table-bordered table-sm mb-0">
        <thead class="table-light small">
          <tr>
            <?php
            if (!empty($rows)) {
                foreach (array_keys($rows[0]) as $col) {
                    // skip kolom file dan qrcode
                    if ($col === 'file' || $col === 'qrcode') continue;

                    // ganti label kolom dengan format yang lebih rapi
                    if ($col === 'id') {
                        echo "<th>No</th>";
                    } elseif ($col === 'type_kain') {
                        echo "<th>Type Kain</th>";
                    } elseif ($col === 'no_roll') {
                        echo "<th>No Roll</th>";
                    } elseif ($col === 'date_woven') {
                        echo "<th>Date Woven</th>";
                    } elseif ($col === 'cut_mark') {
                        echo "<th>Cut Mark</th>";
                    } elseif ($col === 'settlement_of_account') {
                        echo "<th>Settlement of Account</th>";
                    } elseif ($col === 'tanggal_input') {
                        // skip tanggal_input (tidak ditampilkan lagi)
                        continue;
                    } elseif ($col === 'lokasi') {
                        echo "<th>Lokasi</th>";
                    } else {
                       // capitalize: type_kain -> Type_kain, replace _ dengan spasi
                       $label = str_replace('_', ' ', $col);
                       $label = ucwords($label);
                       echo "<th>" . htmlspecialchars($label) . "</th>";
                    }
                }
            } else {
                echo "<th>No data</th>";
            }
            ?>
          </tr>
        </thead>
        <tbody class="small">
          <?php
          if (!empty($rows)) {
              $no = 1; // nomor urut tampil
              foreach ($rows as $r) {
                  echo "<tr>";
                  foreach (array_values($columns) as $colName) {
                   // skip tanggal_input jika ada
                   if ($colName === 'tanggal_input') continue;

                      if ($colName === 'id') {
                          // tampilkan nomor urut bukan nilai id DB
                          echo "<td>" . $no . "</td>";
                      } elseif (in_array($colName, ['date_woven','settlement_of_account'])) {
                          $v = $r[$colName] ?? '';
                          $formattedDate = (!empty($v) && strtotime($v) !== false) ? date('d-m-Y', strtotime($v)) : $v;
                          echo "<td>" . htmlspecialchars($formattedDate) . "</td>";
                      } else {
                          echo "<td>" . htmlspecialchars($r[$colName] ?? '') . "</td>";
                      }
                  }
                  echo "</tr>";
                  $no++;
              }
          }
          ?>
        </tbody>
      </table>
    </div>

    <!-- Ringkasan + Lokasi side-by-side -->
    <div class="mt-4">
      <h5 class="mb-3">Ringkasan Jumlah Kain Dari Tahun ke Tahun</h5>

      <!-- container fleksibel: kolom pada mobile, baris mulai md -->
      <div class="d-flex flex-column flex-md-row gap-3">

        <!-- pivot table utama (memenuhi sisa lebar) -->
        <div class="flex-grow-1" style="min-width:200px;">
          <div style="overflow-x:auto;">
            <table class="table table-bordered table-sm mb-0" style="width:auto;">
              <thead class="table-light small">
                <tr>
                  <th style="min-width:120px;"><strong>Customer</strong></th>
                  <?php foreach ($years_list as $year): ?>
                    <th class="text-center year-<?= intval($year) ?>" style="min-width:70px;"><strong><?= intval($year) ?></strong></th>
                  <?php endforeach; ?>
                  <th class="text-center" style="min-width:70px;"><strong>Jumlah</strong></th>
                </tr>
              </thead>
              <tbody class="small">
                <?php
                if (!empty($customers_list)) {
                   $yearTotals = [];
                   foreach ($years_list as $y) $yearTotals[$y] = 0;
                   $grandTotal = 0;
                   foreach ($customers_list as $cust) {
                       $custTotal = 0;
                       echo "<tr>";
                       echo "<td>" . htmlspecialchars($cust) . "</td>";
                       foreach ($years_list as $year) {
                           $key = $cust . '_' . $year;
                           $cnt = isset($summary_data[$key]) ? intval($summary_data[$key]) : 0;
                           $display = ($cnt > 0) ? "<strong>" . $cnt . "</strong>" : "-";
                           echo "<td class='text-center year-$year'>" . $display . "</td>";

                           $yearTotals[$year] += $cnt;
                           $custTotal += $cnt;
                           $grandTotal += $cnt;
                       }
                       echo "<td class='text-center'><strong>" . $custTotal . "</strong></td>";
                       echo "</tr>";
                   }

                   // totals row
                   echo "<tr class='table-active total-row'>";
                   echo "<td>Total</td>";
                   foreach ($years_list as $year) {
                       $total = isset($yearTotals[$year]) ? $yearTotals[$year] : 0;
                       echo "<td class='text-center year-$year'>" . $total . "</td>";
                   }
                   echo "<td class='text-center'>" . $grandTotal . "</td>";
                   echo "</tr>";
                } else {
                   echo "<tr><td colspan='" . (count($years_list) + 2) . "' class='text-center text-muted'>Tidak ada data</td></tr>";
                }
                ?>
              </tbody>
            </table>
          </div>
        </div>

        <!-- tabel kecil lokasi: lebar tetap, tidak melebar -->
        <div style="flex:0 0 240px; max-width:240px;">
          <h6 class="mb-2"><strong>Lokasi & Jumlah</strong></h6>
          <table class="table table-bordered table-sm mb-0">
              <thead class="table-light small">
                  <tr>
                      <th>Lokasi</th>
                      <th>Jumlah</th>
                  </tr>
              </thead>
              <tbody class="small">
                  <?php
                  // gunakan $locationCounts yang sudah dihitung di awal file (dari kolom lokasi)
                  // $locationCounts sudah tersedia dan sudah di-sort natural
                  
                  if (!empty($locationCounts)) {
                      foreach ($locationCounts as $loc => $cnt) {
                          echo '<tr><td>' . htmlspecialchars($loc) . '</td><td class="text-center">' . intval($cnt) . '</td></tr>';
                      }
                  } else {
                     echo '<tr><td colspan="2" class="text-center text-muted">-</td></tr>';
                  }
                  ?>
              </tbody>
          </table>
        </div>

      </div> <!-- end d-flex -->
    </div>
   </div>
 </div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>