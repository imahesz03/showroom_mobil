<?php
session_start();
require_once "../config/koneksi.php";

date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

$keyword = trim($_GET['keyword'] ?? '');

// Query utama data pembeli + rekap status pemesanan
$sql = "
    SELECT 
        pb.id_pembeli,
        pb.nama,
        pb.alamat,
        pb.no_hp,
        u.username,
        COUNT(p.id_pemesanan) AS total_pemesanan,
        COALESCE(SUM(CASE WHEN p.status = 'booking' THEN 1 ELSE 0 END), 0) AS total_booking,
        COALESCE(SUM(CASE WHEN p.status = 'dp' THEN 1 ELSE 0 END), 0) AS total_dp,
        COALESCE(SUM(CASE WHEN p.status = 'lunas' THEN 1 ELSE 0 END), 0) AS total_lunas,
        COALESCE(SUM(CASE WHEN p.status = 'batal' THEN 1 ELSE 0 END), 0) AS total_batal
    FROM pembeli pb
    LEFT JOIN users u ON pb.id_user = u.id_user
    LEFT JOIN pemesanan p ON pb.id_pembeli = p.id_pembeli
";

$params = [];
$types  = '';

if ($keyword !== '') {
    $like = "%{$keyword}%";
    $sql .= "
        WHERE pb.nama LIKE ?
           OR pb.no_hp LIKE ?
           OR pb.alamat LIKE ?
           OR u.username LIKE ?
    ";
    $params = [$like, $like, $like, $like];
    $types  = 'ssss';
}

$sql .= "
    GROUP BY pb.id_pembeli, pb.nama, pb.alamat, pb.no_hp, u.username
    ORDER BY pb.id_pembeli DESC
";

$stmt = mysqli_prepare($koneksi, $sql);
if ($types !== '') {
    mysqli_stmt_bind_param($stmt, $types, ...$params);
}
mysqli_stmt_execute($stmt);
$resultPembeli = mysqli_stmt_get_result($stmt);

$rows = [];
while ($row = mysqli_fetch_assoc($resultPembeli)) {
    $rows[] = $row;
}

// Ringkasan statistik global
$summarySql = "
    SELECT
        (SELECT COUNT(*) FROM pembeli) AS total_pembeli,
        (SELECT COUNT(DISTINCT id_pembeli) FROM pemesanan WHERE id_pembeli IS NOT NULL) AS pembeli_transaksi,
        (SELECT COUNT(DISTINCT id_pembeli) FROM pemesanan WHERE status = 'lunas' AND id_pembeli IS NOT NULL) AS pembeli_lunas
";
$summary = mysqli_fetch_assoc(mysqli_query($koneksi, $summarySql)) ?? [
    'total_pembeli'     => 0,
    'pembeli_transaksi' => 0,
    'pembeli_lunas'     => 0,
];

$totalPembeli          = (int) $summary['total_pembeli'];
$totalPembeliTransaksi = (int) $summary['pembeli_transaksi'];
$totalPembeliLunas     = (int) $summary['pembeli_lunas'];
$tanggalCetak          = date('d/m/Y H:i') . ' WIB';
$tanggalTtd            = date('d F Y');
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Data Pembeli</title>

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

        .badge-count {
            display: inline-block;
            min-width: 32px;
            padding: 4px 8px;
            border-radius: 6px;
            background-color: #f1f3f9;
            color: #2e3648;
            font-weight: 600;
            font-size: 0.82rem;
            text-align: center;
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

            .badge-count {
                background: transparent !important;
                padding: 0 !important;
                min-width: 0;
                font-weight: 400;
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
                        <h2>Laporan Data Pembeli Showroom Mobil</h2>
                        <p>Rekapitulasi Data Pelanggan &amp; Riwayat Status Transaksi</p>
                    </div>
                    <div class="info-cetak">
                        <div>
                            <strong>Total Pembeli:</strong> <?= $totalPembeli; ?>
                            &nbsp;|&nbsp;
                            <strong>Pernah Transaksi:</strong> <?= $totalPembeliTransaksi; ?>
                            &nbsp;|&nbsp;
                            <strong>Transaksi Lunas:</strong> <?= $totalPembeliLunas; ?>
                        </div>
                        <div>
                            <strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?>
                        </div>
                    </div>
                </div>

                <!-- Header Halaman Web -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4 no-print">
                    <div>
                        <h1 class="h3 mb-1 page-title">Laporan Data Pembeli</h1>
                        <p class="mb-0 page-subtitle">
                            Ringkasan data pembeli dan jumlah transaksi berdasarkan status pemesanan.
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
                                    <div class="summary-label">Total Pembeli</div>
                                    <div class="summary-value"><?= $totalPembeli; ?></div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-users"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card summary-card">
                            <div class="card-body">
                                <div>
                                    <div class="summary-label">Pernah Transaksi</div>
                                    <div class="summary-value"><?= $totalPembeliTransaksi; ?></div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-shopping-bag"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card summary-card">
                            <div class="card-body">
                                <div>
                                    <div class="summary-label">Transaksi Lunas</div>
                                    <div class="summary-value"><?= $totalPembeliLunas; ?></div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter Pencarian -->
                <div class="card shadow-sm mb-4 no-print">
                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="row align-items-end">
                                <div class="col-md-8 mb-3 mb-md-0">
                                    <label for="keyword" class="font-weight-bold text-gray-700">Cari Pembeli</label>
                                    <input
                                        type="text"
                                        id="keyword"
                                        name="keyword"
                                        class="form-control"
                                        placeholder="Cari berdasarkan nama, username, nomor HP, atau alamat..."
                                        value="<?= htmlspecialchars($keyword); ?>"
                                    >
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-search mr-1"></i> Cari
                                    </button>
                                    <a href="laporan_pembeli.php" class="btn btn-secondary">
                                        Reset
                                    </a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel Data Pembeli -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center bg-white no-print">
                        <h6 class="m-0 font-weight-bold text-primary">
                            Detail Data Pembeli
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
                                        <th>Nama Pembeli</th>
                                        <th>Username</th>
                                        <th>No HP</th>
                                        <th>Alamat</th>
                                        <th class="text-center">Total Pesanan</th>
                                        <th class="text-center">Booking</th>
                                        <th class="text-center">DP</th>
                                        <th class="text-center">Lunas</th>
                                        <th class="text-center">Batal</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($rows)): ?>
                                        <?php foreach ($rows as $index => $row): ?>
                                            <tr>
                                                <td class="text-center"><?= $index + 1; ?></td>
                                                <td class="font-weight-bold"><?= htmlspecialchars($row['nama'] ?? '-'); ?></td>
                                                <td><?= htmlspecialchars($row['username'] ?? '-'); ?></td>
                                                <td><?= htmlspecialchars($row['no_hp'] ?? '-'); ?></td>
                                                <td><?= htmlspecialchars($row['alamat'] ?? '-'); ?></td>
                                                <td class="text-center">
                                                    <span class="badge-count"><?= (int) ($row['total_pemesanan'] ?? 0); ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge-count"><?= (int) ($row['total_booking'] ?? 0); ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge-count"><?= (int) ($row['total_dp'] ?? 0); ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge-count"><?= (int) ($row['total_lunas'] ?? 0); ?></span>
                                                </td>
                                                <td class="text-center">
                                                    <span class="badge-count"><?= (int) ($row['total_batal'] ?? 0); ?></span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="10" class="text-center text-muted py-4">
                                                Data pembeli tidak ditemukan.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Tanda Tangan Khusus Cetak -->
                <div class="print-only">
                    <div class="ttd-laporan">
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

<script src="../assets/vendor/jquery/jquery.min.js"></script>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/js/sb-admin-2.min.js"></script>
</body>
</html>