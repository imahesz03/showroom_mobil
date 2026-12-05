<?php
session_start();
require_once "../config/koneksi.php";

date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

$keyword = trim($_GET['keyword'] ?? '');
$status  = $_GET['status'] ?? 'semua';

$allowedStatuses = ['semua', 'tersedia', 'dipesan', 'terjual'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'semua';
}

$sql = "
    SELECT
        id_mobil,
        nama_mobil,
        tahun,
        harga,
        stok,
        status
    FROM mobil
    WHERE 1=1
";

$params = [];
$types  = '';

if ($keyword !== '') {
    $like = "%{$keyword}%";
    $sql .= "
        AND (
            nama_mobil LIKE ?
            OR CAST(tahun AS CHAR) LIKE ?
            OR CAST(harga AS CHAR) LIKE ?
            OR status LIKE ?
        )
    ";
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types  .= 'ssss';
}

if ($status !== 'semua') {
    $sql .= " AND status = ?";
    $params[] = $status;
    $types    .= 's';
}

$sql .= " ORDER BY id_mobil DESC";

$stmt = mysqli_prepare($koneksi, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$resultMobil = mysqli_stmt_get_result($stmt);

$rows               = [];
$totalStokFiltered  = 0;
$totalNilaiFiltered = 0.0;

while ($row = mysqli_fetch_assoc($resultMobil)) {
    $rows[] = $row;
    $stokItem           = (int) ($row['stok'] ?? 0);
    $hargaItem          = (float) ($row['harga'] ?? 0);
    $totalStokFiltered  += $stokItem;
    $totalNilaiFiltered += ($stokItem * $hargaItem);
}

// Ringkasan statistik global mobil
$summarySql = "
    SELECT
        COUNT(*) AS total_model,
        COALESCE(SUM(stok), 0) AS total_stok,
        COALESCE(SUM(CASE WHEN status = 'tersedia' THEN stok ELSE 0 END), 0) AS stok_tersedia,
        COALESCE(SUM(CASE WHEN status = 'terjual' THEN 1 ELSE 0 END), 0) AS unit_terjual
    FROM mobil
";
$summaryResult = mysqli_query($koneksi, $summarySql);
$summary = ($summaryResult ? mysqli_fetch_assoc($summaryResult) : null) ?? [
    'total_model'   => 0,
    'total_stok'    => 0,
    'stok_tersedia' => 0,
    'unit_terjual'  => 0,
];

$statusMap = [
    'tersedia' => ['label' => 'Tersedia', 'class' => 'status-success'],
    'dipesan'  => ['label' => 'Dipesan',  'class' => 'status-warning'],
    'terjual'  => ['label' => 'Terjual',  'class' => 'status-info'],
];

$totalModel   = (int) $summary['total_model'];
$totalStok    = (int) $summary['total_stok'];
$stokTersedia = (int) $summary['stok_tersedia'];
$unitTerjual  = (int) $summary['unit_terjual'];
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
        .page-title {
            font-weight: 700;
            color: #2e3648;
        }

        .page-subtitle {
            color: #6c757d;
            font-size: 0.875rem;
        }

        .summary-card {
            border: 1px solid #e3e6f0;
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0, 0, 0, 0.04);
            height: 100%;
        }

        .summary-card .card-body {
            padding: 16px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .summary-label {
            font-size: 0.8rem;
            font-weight: 600;
            color: #6c757d;
            margin-bottom: 4px;
        }

        .summary-value {
            font-size: 1.5rem;
            font-weight: 700;
            color: #2e3648;
            line-height: 1.1;
        }

        .summary-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #eef2ff;
            color: #4e73df;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }

        .card {
            border-radius: 10px;
        }

        .table th {
            font-size: 0.8rem;
            font-weight: 700;
            color: #4e5d78;
            background-color: #f8f9fc;
            white-space: nowrap;
            vertical-align: middle;
        }

        .table td {
            font-size: 0.875rem;
            color: #2e3648;
            vertical-align: middle;
        }

        .status-badge {
            display: inline-block;
            min-width: 84px;
            padding: 4px 10px;
            border-radius: 6px;
            background-color: #f1f3f9;
            color: #2e3648;
            font-weight: 600;
            font-size: 0.8rem;
            text-align: center;
        }

        .status-success {
            background-color: #eafaf1;
            color: #1e7e34;
        }

        .status-warning {
            background-color: #fff8e1;
            color: #9a6a00;
        }

        .status-info {
            background-color: #eaf6fb;
            color: #117a8b;
        }

        .print-only {
            display: none;
        }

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
            .no-print {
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

            .print-only {
                display: block !important;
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
                display: flex !important;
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

            .status-badge {
                background: transparent !important;
                padding: 0 !important;
                min-width: 0;
                font-weight: 600;
                font-size: 10pt;
                color: #000 !important;
            }

            .ttd-laporan {
                display: flex !important;
                justify-content: flex-end;
                width: 100%;
                margin-top: 20px;
                break-inside: avoid;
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

                <!-- Header Khusus Cetak -->
                <div class="print-only">
                    <div class="kop-laporan">
                        <h2>Laporan Data Mobil Showroom Mobil</h2>
                        <p>Rekapitulasi Inventaris Kendaraan, Harga & Status Ketersediaan</p>
                    </div>
                    <div class="info-cetak">
                        <div>
                            <strong>Total Data:</strong> <?= $totalModel; ?>
                             | 
                            <strong>Total Stok:</strong> <?= $totalStok; ?> Unit
                             | 
                            <strong>Stok Tersedia:</strong> <?= $stokTersedia; ?> Unit
                             | 
                            <strong>Filter Status:</strong> <?= htmlspecialchars($labelStatus); ?>
                        </div>
                        <div>
                            <strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?>
                        </div>
                    </div>
                </div>

                <!-- Header Halaman Web -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4 no-print">
                    <div>
                        <h1 class="h3 mb-1 page-title">Laporan Data Mobil</h1>
                        <p class="mb-0 page-subtitle">
                            Daftar data mobil showroom berdasarkan kata kunci dan status kendaraan.
                        </p>
                    </div>
                    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm shadow-sm mt-2 mt-sm-0">
                        <i class="fas fa-print mr-1"></i> Cetak Laporan
                    </button>
                </div>

                <!-- Kartu Ringkasan -->
                <div class="row mb-4 no-print">
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card summary-card">
                            <div class="card-body">
                                <div>
                                    <div class="summary-label">Total Data Mobil</div>
                                    <div class="summary-value"><?= $totalModel; ?></div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-car"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card summary-card">
                            <div class="card-body">
                                <div>
                                    <div class="summary-label">Stok Tersedia</div>
                                    <div class="summary-value">
                                        <?= $stokTersedia; ?>
                                        <span class="h6 font-weight-normal text-muted">Unit</span>
                                    </div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-warehouse"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card summary-card">
                            <div class="card-body">
                                <div>
                                    <div class="summary-label">Total Stok Keseluruhan</div>
                                    <div class="summary-value">
                                        <?= $totalStok; ?>
                                        <span class="h6 font-weight-normal text-muted">Unit</span>
                                    </div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-boxes"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter Pencarian & Status -->
                <div class="card shadow-sm mb-4 no-print">
                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="row align-items-end">
                                <div class="col-md-5 mb-3 mb-md-0">
                                    <label for="keyword" class="font-weight-bold text-gray-700">Cari Mobil</label>
                                    <input
                                        type="text"
                                        id="keyword"
                                        name="keyword"
                                        class="form-control"
                                        placeholder="Cari nama mobil, tahun, harga..."
                                        value="<?= htmlspecialchars($keyword); ?>"
                                    >
                                </div>

                                <div class="col-md-3 mb-3 mb-md-0">
                                    <label for="status" class="font-weight-bold text-gray-700">Status Mobil</label>
                                    <select id="status" name="status" class="form-control">
                                        <option value="semua" <?= $status === 'semua' ? 'selected' : ''; ?>>Semua</option>
                                        <option value="tersedia" <?= $status === 'tersedia' ? 'selected' : ''; ?>>Tersedia</option>
                                        <option value="dipesan" <?= $status === 'dipesan' ? 'selected' : ''; ?>>Dipesan</option>
                                        <option value="terjual" <?= $status === 'terjual' ? 'selected' : ''; ?>>Terjual</option>
                                    </select>
                                </div>

                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-search mr-1"></i> Cari
                                    </button>
                                    <a href="laporan_mobil.php" class="btn btn-secondary">
                                        Reset
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel Data Mobil -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center bg-white no-print">
                        <h6 class="m-0 font-weight-bold text-primary">
                            Detail Data Mobil
                        </h6>
                        <span class="text-muted small">
                            <?= htmlspecialchars($tanggalCetak); ?>
                        </span>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover mb-0">
                                <thead>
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
                                        <?php foreach ($rows as $index => $row): ?>
                                            <?php
                                            $rawStatus = strtolower(trim((string) ($row['status'] ?? '')));
                                            $badgeInfo = $statusMap[$rawStatus] ?? [
                                                'label' => $rawStatus !== '' ? ucfirst($rawStatus) : '-',
                                                'class' => '',
                                            ];
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $index + 1; ?></td>
                                                <td class="font-weight-bold"><?= htmlspecialchars($row['nama_mobil'] ?? '-'); ?></td>
                                                <td class="text-center"><?= htmlspecialchars((string) ($row['tahun'] ?? '-')); ?></td>
                                                <td class="text-right">Rp <?= number_format((float) ($row['harga'] ?? 0), 0, ',', '.'); ?></td>
                                                <td class="text-center"><?= (int) ($row['stok'] ?? 0); ?></td>
                                                <td class="text-center">
                                                    <span class="status-badge <?= htmlspecialchars($badgeInfo['class']); ?>">
                                                        <?= htmlspecialchars($badgeInfo['label']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="6" class="text-center text-muted py-4">
                                                Data mobil tidak ditemukan.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <?php if (!empty($rows)): ?>
                                    <tfoot>
                                        <tr class="font-weight-bold bg-light">
                                            <td colspan="3" class="text-right">Estimasi Nilai Stok (Hasil Filter)</td>
                                            <td class="text-right">Rp <?= number_format($totalNilaiFiltered, 0, ',', '.'); ?></td>
                                            <td class="text-center"><?= $totalStokFiltered; ?></td>
                                            <td class="text-center text-muted small">Total Unit</td>
                                        </tr>
                                    </tfoot>
                                <?php endif; ?>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Tanda Tangan Khusus Cetak -->
                <div class="print-only">
                    <div class="ttd-laporan">
                        <div class="ttd-box">
                            <div>Mengetahuiii, <?= htmlspecialchars($tanggalTtd); ?></div>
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

<script src="../assets/vendor/jquery/jquery.min.js"></script>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sb-admin-2.min.js"></script>
</body>
</html>