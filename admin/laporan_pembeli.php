<?php
session_start();
include "../config/koneksi.php";

date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['role']) || $_SESSION['role'] != "admin") {
    header("Location: ../auth/login.php");
    exit;
}

$keyword = $_GET['keyword'] ?? '';
$keyword_safe = mysqli_real_escape_string($koneksi, $keyword);

$whereKeyword = "";
if ($keyword_safe != "") {
    $whereKeyword = "
        WHERE 
        pb.nama LIKE '%$keyword_safe%' OR
        pb.no_hp LIKE '%$keyword_safe%' OR
        pb.alamat LIKE '%$keyword_safe%' OR
        u.username LIKE '%$keyword_safe%'
    ";
}

$queryPembeli = mysqli_query($koneksi, "
    SELECT 
        pb.id_pembeli,
        pb.nama,
        pb.alamat,
        pb.no_hp,
        u.username,
        COUNT(p.id_pemesanan) AS total_pemesanan,
        SUM(CASE WHEN p.status = 'booking' THEN 1 ELSE 0 END) AS total_booking,
        SUM(CASE WHEN p.status = 'dp' THEN 1 ELSE 0 END) AS total_dp,
        SUM(CASE WHEN p.status = 'lunas' THEN 1 ELSE 0 END) AS total_lunas,
        SUM(CASE WHEN p.status = 'batal' THEN 1 ELSE 0 END) AS total_batal
    FROM pembeli pb
    LEFT JOIN users u ON pb.id_user = u.id_user
    LEFT JOIN pemesanan p ON pb.id_pembeli = p.id_pembeli
    $whereKeyword
    GROUP BY pb.id_pembeli, pb.nama, pb.alamat, pb.no_hp, u.username
    ORDER BY pb.id_pembeli DESC
");

$totalPembeli = mysqli_num_rows(mysqli_query($koneksi, "SELECT * FROM pembeli"));

$totalPembeliTransaksi = mysqli_num_rows(mysqli_query($koneksi, "
    SELECT DISTINCT id_pembeli 
    FROM pemesanan 
    WHERE id_pembeli IS NOT NULL
"));

$totalPembeliLunas = mysqli_num_rows(mysqli_query($koneksi, "
    SELECT DISTINCT id_pembeli 
    FROM pemesanan 
    WHERE status = 'lunas' AND id_pembeli IS NOT NULL
"));
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <title>Laporan Data Pembeli</title>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    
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
            font-size: 14px;
        }

        .summary-card {
            border: 1px solid #e3e6f0;
            border-radius: 10px;
            box-shadow: 0 3px 10px rgba(0,0,0,0.04);
            height: 100%;
        }

        .summary-card .card-body {
            padding: 18px 20px;
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .summary-label {
            font-size: 13px;
            color: #6c757d;
            margin-bottom: 4px;
            font-weight: 600;
        }

        .summary-value {
            font-size: 26px;
            font-weight: 700;
            color: #2e3648;
            line-height: 1;
        }

        .summary-icon {
            width: 42px;
            height: 42px;
            border-radius: 10px;
            background: #f1f3f7;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #4e73df;
            font-size: 18px;
        }

        .filter-card {
            border-radius: 10px;
        }

        .table th {
            font-size: 13px;
            color: #4e5d78;
            background: #f8f9fc;
            white-space: nowrap;
        }

        .table td {
            font-size: 14px;
            vertical-align: middle;
            color: #333;
        }

        .number-box {
            display: inline-block;
            min-width: 32px;
            padding: 4px 8px;
            border-radius: 6px;
            background: #f1f3f7;
            color: #333;
            font-weight: 600;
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
                width: 100% !important;
                background: #fff !important;
                color: #000 !important;
                font-family: "Times New Roman", Times, serif !important;
                font-size: 11pt !important;
                -webkit-print-color-adjust: exact !important;
                print-color-adjust: exact !important;
            }

            body #accordionSidebar,
            body .sidebar,
            body .topbar,
            body .navbar,
            body .no-print,
            body .btn,
            body .filter-laporan,
            body .filter-card,
            body .card.filter-card,
            body .card.filter-laporan,
            body .card-header,
            body form,
            body input,
            body select,
            body label {
                display: none !important;
                visibility: hidden !important;
                height: 0 !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
            }

            body #wrapper,
            body #content-wrapper,
            body #content,
            body .container-fluid,
            body .card,
            body .card-body {
                display: block !important;
                width: 100% !important;
                margin: 0 !important;
                padding: 0 !important;
                border: none !important;
                border-radius: 0 !important;
                box-shadow: none !important;
                background: transparent !important;
            }

            body .print-only {
                display: block !important;
            }

            .kop-laporan {
                text-align: center;
                border-bottom: 3px double #000;
                padding-bottom: 10px;
                margin-bottom: 14px;
            }

            .kop-laporan h2 {
                font-size: 16pt;
                font-weight: bold;
                margin: 0 0 4px 0;
                text-transform: uppercase;
                letter-spacing: 0.5px;
                color: #000;
            }

            .kop-laporan p {
                font-size: 10pt;
                margin: 0;
                color: #222;
            }

            .info-cetak {
                display: flex !important;
                justify-content: space-between;
                font-size: 10pt;
                margin-bottom: 12px;
                color: #000;
            }

            body .table-responsive {
                overflow: visible !important;
                border-radius: 0 !important;
            }

            body table.table,
            body table.table thead,
            body table.table tbody,
            body table.table tr,
            body table.table th,
            body table.table td {
                border-radius: 0 !important;
            }

            body table.table {
                width: 100% !important;
                border-collapse: collapse !important;
                margin-bottom: 16px !important;
                border: 1px solid #000 !important;
            }

            body table.table thead {
                display: table-header-group;
            }

            body table.table tr {
                break-inside: avoid;
                page-break-inside: avoid;
            }

            body table.table th,
            body table.table td {
                border: 1px solid #000 !important;
                padding: 6px 8px !important;
                font-size: 10pt !important;
                color: #000 !important;
                white-space: normal !important;
            }

            body table.table th {
                background-color: #e9ecef !important;
                font-weight: bold !important;
                text-align: center !important;
            }

            body .number-box {
                background: transparent !important;
                padding: 0 !important;
                min-width: auto !important;
                font-weight: normal !important;
                color: #000 !important;
            }

            body .ttd-laporan {
                width: 100%;
                margin-top: 24px;
                display: flex !important;
                justify-content: flex-end;
                break-inside: avoid;
            }

            .ttd-box {
                width: 230px;
                text-align: center;
                font-size: 10.5pt;
                color: #000;
            }

            .ttd-space {
                height: 65px;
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

                <!-- Header khusus Print A4 -->
                <div class="print-only">
                    <div class="kop-laporan">
                        <h2>LAPORAN DATA PEMBELI SHOWROOM MOBIL</h2>
                        <p>Rekapitulasi Data Pelanggan & Riwayat Status Transaksi</p>
                    </div>
                    <div class="info-cetak">
                        <div>
                            <strong>Total Pembeli:</strong> <?= $totalPembeli; ?>
                             |  <strong>Pernah Transaksi:</strong> <?= $totalPembeliTransaksi; ?>
                             |  <strong>Transaksi Lunas:</strong> <?= $totalPembeliLunas; ?>
                        </div>
                        <div>
                            <strong>Dicetak:</strong> <?= date('d/m/Y H:i'); ?> WIB
                        </div>
                    </div>
                </div>

                <!-- Header Tampilan Web -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4 no-print">
                    <div>
                        <h1 class="h3 mb-1 page-title">Laporan Data Pembeli</h1>
                        <p class="mb-0 page-subtitle">
                            Ringkasan data pembeli dan jumlah transaksi yang pernah dilakukan.
                        </p>
                    </div>

                    <button type="button" onclick="window.print()" class="btn btn-primary btn-sm shadow-sm">
                        <i class="fas fa-print mr-1"></i>
                        Cetak Laporan
                    </button>
                </div>

                <!-- Form Pencarian (Hanya tampil di web, hilang saat cetak) -->
                <div class="card shadow-sm mb-4 filter-laporan filter-card no-print">
                    <div class="card-body">
                        <form method="GET">
                            <div class="row align-items-end">

                                <div class="col-md-8 mb-3 mb-md-0">
                                    <label class="font-weight-bold text-gray-700">Cari Pembeli</label>
                                    <input type="text" name="keyword" class="form-control"
                                           placeholder="Cari berdasarkan nama, username, nomor HP, atau alamat..."
                                           value="<?= htmlspecialchars($keyword); ?>">
                                </div>

                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-search mr-1"></i>
                                        Cari
                                    </button>

                                    <a href="laporan_pembeli.php" class="btn btn-secondary">
                                        Reset
                                    </a>
                                </div>

                            </div>
                        </form>
                    </div>
                </div>

                <div class="card shadow-sm mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center bg-white no-print">
                        <h6 class="m-0 font-weight-bold text-primary">
                            Detail Data Pembeli
                        </h6>

                        <span class="text-muted small">
                            <?= date('d/m/Y H:i'); ?> WIB
                        </span>
                    </div>

                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover mb-0">
                                <thead>
                                    <tr>
                                        <th class="text-center" style="width: 45px;">No</th>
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
                                    <?php if ($queryPembeli && mysqli_num_rows($queryPembeli) > 0): ?>
                                        <?php $no = 1; ?>
                                        <?php while ($row = mysqli_fetch_assoc($queryPembeli)): ?>
                                            <tr>
                                                <td class="text-center"><?= $no++; ?></td>

                                                <td class="font-weight-bold">
                                                    <?= htmlspecialchars($row['nama'] ?? '-'); ?>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars($row['username'] ?? '-'); ?>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars($row['no_hp'] ?? '-'); ?>
                                                </td>

                                                <td>
                                                    <?= htmlspecialchars($row['alamat'] ?? '-'); ?>
                                                </td>

                                                <td class="text-center">
                                                    <span class="number-box">
                                                        <?= (int)($row['total_pemesanan'] ?? 0); ?>
                                                    </span>
                                                </td>

                                                <td class="text-center">
                                                    <span class="number-box">
                                                        <?= (int)($row['total_booking'] ?? 0); ?>
                                                    </span>
                                                </td>

                                                <td class="text-center">
                                                    <span class="number-box">
                                                        <?= (int)($row['total_dp'] ?? 0); ?>
                                                    </span>
                                                </td>

                                                <td class="text-center">
                                                    <span class="number-box">
                                                        <?= (int)($row['total_lunas'] ?? 0); ?>
                                                    </span>
                                                </td>

                                                <td class="text-center">
                                                    <span class="number-box">
                                                        <?= (int)($row['total_batal'] ?? 0); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endwhile; ?>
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

                <!-- Tanda tangan khusus Print A4 -->
                <div class="print-only">
                    <div class="ttd-laporan">
                        <div class="ttd-box">
                            <div>Mengetahui, <?= date('d F Y'); ?></div>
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