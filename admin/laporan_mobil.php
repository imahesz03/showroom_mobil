<?php
session_start();
require_once "../config/koneksi.php";

date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

if (!isset($koneksi) || !($koneksi instanceof mysqli)) {
    die("Koneksi database tidak tersedia.");
}

$keyword = trim((string) ($_GET['keyword'] ?? ''));
$status  = (string) ($_GET['status'] ?? 'semua');

$allowedStatuses = ['semua', 'tersedia', 'dipesan', 'terjual'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'semua';
}

$sql = "SELECT id_mobil, nama_mobil, tahun, harga, stok, status FROM mobil WHERE 1=1";
$params = [];
$types  = '';

if ($keyword !== '') {
    $like = "%{$keyword}%";
    $sql .= " AND (nama_mobil LIKE ? OR CAST(tahun AS CHAR) LIKE ? OR CAST(harga AS CHAR) LIKE ? OR status LIKE ?)";
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}

if ($status !== 'semua') {
    $sql .= " AND status = ?";
    $params[] = $status;
    $types .= 's';
}

$sql .= " ORDER BY id_mobil DESC";

$stmt = mysqli_prepare($koneksi, $sql);
if (!$stmt) {
    die("Query mobil gagal disiapkan: " . htmlspecialchars(mysqli_error($koneksi)));
}

if ($types !== '' && !empty($params)) {
    $bindArgs = [$stmt, $types];
    foreach ($params as $key => $val) {
        $bindArgs[] = &$params[$key];
    }
    call_user_func_array('mysqli_stmt_bind_param', $bindArgs);
}

if (!mysqli_stmt_execute($stmt)) {
    die("Eksekusi query mobil gagal: " . htmlspecialchars(mysqli_stmt_error($stmt)));
}

$resultMobil = mysqli_stmt_get_result($stmt);
$rows = [];
$totalStokFiltered = 0;
$totalNilaiFiltered = 0.0;

if ($resultMobil) {
    while ($row = mysqli_fetch_assoc($resultMobil)) {
        $rows[] = $row;
        $stokItem = (int) ($row['stok'] ?? 0);
        $hargaItem = (float) ($row['harga'] ?? 0);
        $totalStokFiltered += $stokItem;
        $totalNilaiFiltered += ($stokItem * $hargaItem);
    }
    mysqli_free_result($resultMobil);
}
mysqli_stmt_close($stmt);

$summarySql = "
    SELECT
        COUNT(*) AS total_model,
        COALESCE(SUM(stok), 0) AS total_stok,
        COALESCE(SUM(CASE WHEN status = 'tersedia' THEN stok ELSE 0 END), 0) AS stok_tersedia
    FROM mobil
";
$summaryRes = mysqli_query($koneksi, $summarySql);
$summary = ($summaryRes instanceof mysqli_result)
    ? (mysqli_fetch_assoc($summaryRes) ?? ['total_model' => 0, 'total_stok' => 0, 'stok_tersedia' => 0])
    : ['total_model' => 0, 'total_stok' => 0, 'stok_tersedia' => 0];

if ($summaryRes instanceof mysqli_result) {
    mysqli_free_result($summaryRes);
}

$badgeMap = [
    'tersedia' => 'badge-success',
    'dipesan'  => 'badge-warning',
    'terjual'  => 'badge-info',
];

$tanggalCetak = date('d/m/Y H:i') . ' WIB';
$tanggalTtd   = date('d F Y');
$labelStatus  = ucfirst($status);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Data Mobil</title>
    <link href="../assets/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/sb-admin-2.min.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">
    <style>
        @media print {
            @page {
                size: A4 landscape;
                margin: 14mm 15mm;
            }

            html, body {
                width: 100%;
                background: #fff !important;
                color: #000 !important;
                font-family: "Times New Roman", Times, serif;
                font-size: 11pt;
                -webkit-print-color-adjust: exact;
                print-color-adjust: exact;
            }

            #accordionSidebar,
            .sidebar,
            .topbar,
            .navbar,
            .d-print-none {
                display: none !important;
            }

            #wrapper,
            #content-wrapper,
            #content,
            .container-fluid,
            .card,
            .card-body {
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                background: transparent !important;
            }

            .kop-laporan {
                text-align: center;
                border-bottom: 3px double #000;
                padding-bottom: 10px;
                margin-bottom: 12px;
            }

            .kop-laporan h2 {
                font-size: 15pt;
                font-weight: 700;
                margin: 0 0 4px;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                color: #000;
            }

            .kop-laporan p {
                font-size: 10pt;
                margin: 0;
                color: #000;
            }

            .info-cetak {
                display: flex;
                justify-content: space-between;
                align-items: center;
                font-size: 10pt;
                margin-bottom: 12px;
                color: #000;
            }

            .table-responsive {
                overflow: visible !important;
            }

            table.table {
                width: 100% !important;
                border-collapse: collapse !important;
                border: 1px solid #000 !important;
                margin-bottom: 16px !important;
            }

            table.table thead {
                display: table-header-group;
            }

            table.table tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            table.table th,
            table.table td {
                border: 1px solid #000 !important;
                border-radius: 0 !important;
                padding: 6px 8px !important;
                font-size: 10pt !important;
                color: #000 !important;
                white-space: normal !important;
            }

            table.table th {
                background-color: #e9ecef !important;
                font-weight: 700 !important;
                text-align: center !important;
            }

            .badge {
                background: transparent !important;
                color: #000 !important;
                padding: 0 !important;
                font-weight: 600;
                font-size: 10pt;
            }

            .ttd-box {
                width: 230px;
                text-align: center;
                font-size: 10.5pt;
                color: #000;
            }

            .ttd-space {
                height: 64px;
            }
        }
    </style>
</head>
<body id="page-top">
<div id="wrapper">
    <?php include '../includes/sidebar_admin.php'; ?>

    <div id="content-wrapper" class="d-flex flex-column">
        <div id="content">
            <?php include '../includes/topbar.php'; ?>

            <div class="container-fluid">
                <!-- Kop Cetak (hanya muncul saat print) -->
                <div class="d-none d-print-block">
                    <div class="kop-laporan">
                        <h2>Laporan Data Mobil Showroom Mobil</h2>
                        <p>Rekapitulasi Inventaris Kendaraan, Harga & Status Ketersediaan</p>
                    </div>
                    <div class="info-cetak">
                        <div>
                            <strong>Total Data:</strong> <?= (int) ($summary['total_model'] ?? 0); ?>
                             | 
                            <strong>Total Stok:</strong> <?= (int) ($summary['total_stok'] ?? 0); ?> Unit
                             | 
                            <strong>Stok Tersedia:</strong> <?= (int) ($summary['stok_tersedia'] ?? 0); ?> Unit
                             | 
                            <strong>Filter Status:</strong> <?= htmlspecialchars($labelStatus); ?>
                        </div>
                        <div>
                            <strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?>
                        </div>
                    </div>
                </div>

                <!-- Header Layar -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4 d-print-none">
                    <div>
                        <h1 class="h3 mb-0 text-gray-800 font-weight-bold">Laporan Data Mobil</h1>
                        <small class="text-muted">Rekap data mobil berdasarkan kata kunci dan status.</small>
                    </div>
                    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm mt-2 mt-sm-0">
                        <i class="fas fa-print mr-1"></i> Cetak Laporan
                    </button>
                </div>

                <!-- Ringkasan -->
                <div class="row mb-4 d-print-none">
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card border-left-primary shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Data Mobil</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= (int) ($summary['total_model'] ?? 0); ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card border-left-success shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Stok Tersedia</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= (int) ($summary['stok_tersedia'] ?? 0); ?> Unit</div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-left-info shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Stok Keseluruhan</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= (int) ($summary['total_stok'] ?? 0); ?> Unit</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter -->
                <div class="card shadow-sm mb-4 d-print-none">
                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="form-row align-items-end">
                                <div class="col-md-5 mb-2 mb-md-0">
                                    <label for="keyword" class="small font-weight-bold">Cari Mobil</label>
                                    <input type="text" id="keyword" name="keyword" class="form-control"
                                           placeholder="Nama mobil, tahun, harga..."
                                           value="<?= htmlspecialchars($keyword); ?>">
                                </div>
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="status" class="small font-weight-bold">Status</label>
                                    <select id="status" name="status" class="form-control">
                                        <option value="semua" <?= $status === 'semua' ? 'selected' : ''; ?>>Semua</option>
                                        <option value="tersedia" <?= $status === 'tersedia' ? 'selected' : ''; ?>>Tersedia</option>
                                        <option value="dipesan" <?= $status === 'dipesan' ? 'selected' : ''; ?>>Dipesan</option>
                                        <option value="terjual" <?= $status === 'terjual' ? 'selected' : ''; ?>>Terjual</option>
                                    </select>
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-success"><i class="fas fa-search mr-1"></i> Cari</button>
                                    <a href="laporan_mobil.php" class="btn btn-secondary">Reset</a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center bg-white d-print-none">
                        <h6 class="m-0 font-weight-bold text-primary">Detail Data Mobil</h6>
                        <small class="text-muted"><?= htmlspecialchars($tanggalCetak); ?></small>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover mb-0">
                                <thead class="thead-light">
                                    <tr>
                                        <th class="text-center" style="width: 50px;">No</th>
                                        <th>Nama Mobil</th>
                                        <th class="text-center" style="width: 90px;">Tahun</th>
                                        <th class="text-right" style="width: 170px;">Harga</th>
                                        <th class="text-center" style="width: 85px;">Stok</th>
                                        <th class="text-center" style="width: 120px;">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($rows)): ?>
                                        <?php foreach ($rows as $i => $row): ?>
                                            <?php
                                            $st = strtolower(trim((string) ($row['status'] ?? '')));
                                            $badge = $badgeMap[$st] ?? 'badge-secondary';
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $i + 1; ?></td>
                                                <td class="font-weight-bold"><?= htmlspecialchars((string) ($row['nama_mobil'] ?? '-')); ?></td>
                                                <td class="text-center"><?= htmlspecialchars((string) ($row['tahun'] ?? '-')); ?></td>
                                                <td class="text-right">Rp <?= number_format((float) ($row['harga'] ?? 0), 0, ',', '.'); ?></td>
                                                <td class="text-center"><?= (int) ($row['stok'] ?? 0); ?></td>
                                                <td class="text-center">
                                                    <span class="badge <?= $badge; ?> px-2 py-1">
                                                        <?= htmlspecialchars($st !== '' ? ucfirst($st) : '-'); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">Data mobil tidak ditemukan.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <?php if (!empty($rows)): ?>
                                    <tfoot class="bg-light font-weight-bold">
                                        <tr>
                                            <td colspan="3" class="text-right">Total (Hasil Filter)</td>
                                            <td class="text-right">Rp <?= number_format($totalNilaiFiltered, 0, ',', '.'); ?></td>
                                            <td class="text-center"><?= $totalStokFiltered; ?></td>
                                            <td class="text-center">Unit</td>
                                        </tr>
                                    </tfoot>
                                <?php endif; ?>
                            </table>
                        </div>

                        <!-- TTD Cetak -->
                        <div class="d-none d-print-flex justify-content-end mt-4">
                            <div class="ttd-box">
                                <div>Mengetahui, <?= htmlspecialchars($tanggalTtd); ?></div>
                                <div><strong>Admin Showroom</strong></div>
                                <div class="ttd-space"></div>
                                <div>( _______________________ )</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="../assets/vendor/jquery/jquery.min.js"></script>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sb-admin-2.min.js"></script>
</body>
</html>