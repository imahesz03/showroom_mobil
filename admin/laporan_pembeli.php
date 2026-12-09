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
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types .= 'ssss';
}

$sql .= "
    GROUP BY pb.id_pembeli, pb.nama, pb.alamat, pb.no_hp, u.username
    ORDER BY pb.id_pembeli DESC
";

$stmt = mysqli_prepare($koneksi, $sql);
if (!$stmt) {
    die("Query pembeli gagal disiapkan: " . htmlspecialchars(mysqli_error($koneksi)));
}

if ($types !== '' && !empty($params)) {
    $bindArgs = [$stmt, $types];
    foreach ($params as $key => $val) {
        $bindArgs[] = &$params[$key];
    }
    call_user_func_array('mysqli_stmt_bind_param', $bindArgs);
}

if (!mysqli_stmt_execute($stmt)) {
    die("Eksekusi query pembeli gagal: " . htmlspecialchars(mysqli_stmt_error($stmt)));
}

$resultPembeli = mysqli_stmt_get_result($stmt);
$rows = [];
if ($resultPembeli) {
    while ($row = mysqli_fetch_assoc($resultPembeli)) {
        $rows[] = $row;
    }
    mysqli_free_result($resultPembeli);
}
mysqli_stmt_close($stmt);

$summarySql = "
    SELECT
        (SELECT COUNT(*) FROM pembeli) AS total_pembeli,
        (SELECT COUNT(DISTINCT id_pembeli) FROM pemesanan WHERE id_pembeli IS NOT NULL) AS pembeli_transaksi,
        (SELECT COUNT(DISTINCT id_pembeli) FROM pemesanan WHERE status = 'lunas' AND id_pembeli IS NOT NULL) AS pembeli_lunas
";
$summaryResult = mysqli_query($koneksi, $summarySql);
$summary = ($summaryResult instanceof mysqli_result)
    ? (mysqli_fetch_assoc($summaryResult) ?? ['total_pembeli' => 0, 'pembeli_transaksi' => 0, 'pembeli_lunas' => 0])
    : ['total_pembeli' => 0, 'pembeli_transaksi' => 0, 'pembeli_lunas' => 0];

if ($summaryResult instanceof mysqli_result) {
    mysqli_free_result($summaryResult);
}

$totalPembeli          = (int) ($summary['total_pembeli'] ?? 0);
$totalPembeliTransaksi = (int) ($summary['pembeli_transaksi'] ?? 0);
$totalPembeliLunas     = (int) ($summary['pembeli_lunas'] ?? 0);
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
                        <h2>Laporan Data Pembeli Showroom Mobil</h2>
                        <p>Rekapitulasi Data Pelanggan & Riwayat Status Transaksi</p>
                    </div>
                    <div class="info-cetak">
                        <div>
                            <strong>Total Pembeli:</strong> <?= $totalPembeli; ?>
                             | 
                            <strong>Pernah Transaksi:</strong> <?= $totalPembeliTransaksi; ?>
                             | 
                            <strong>Transaksi Lunas:</strong> <?= $totalPembeliLunas; ?>
                        </div>
                        <div>
                            <strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?>
                        </div>
                    </div>
                </div>

                <!-- Header Layar -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4 d-print-none">
                    <div>
                        <h1 class="h3 mb-0 text-gray-800 font-weight-bold">Laporan Data Pembeli</h1>
                        <small class="text-muted">Ringkasan data pembeli dan jumlah transaksi berdasarkan status pemesanan.</small>
                    </div>
                    <a href="cetak_laporan_pembeli.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''; ?>" target="_blank" class="btn btn-primary btn-sm mt-2 mt-sm-0 d-print-none">
    <i class="fas fa-print mr-1"></i> Cetak Laporan
</a>
                </div>

                <!-- Ringkasan -->
                <div class="row mb-4 d-print-none">
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card border-left-primary shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Pembeli</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $totalPembeli; ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card border-left-success shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Pernah Transaksi</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $totalPembeliTransaksi; ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-left-info shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Transaksi Lunas</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $totalPembeliLunas; ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter Pencarian -->
                <div class="card shadow-sm mb-4 d-print-none">
                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="form-row align-items-end">
                                <div class="col-md-8 mb-2 mb-md-0">
                                    <label for="keyword" class="small font-weight-bold">Cari Pembeli</label>
                                    <input type="text" id="keyword" name="keyword" class="form-control"
                                           placeholder="Cari berdasarkan nama, username, nomor HP, atau alamat..."
                                           value="<?= htmlspecialchars($keyword); ?>">
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-success"><i class="fas fa-search mr-1"></i> Cari</button>
                                    <a href="laporan_pembeli.php" class="btn btn-secondary">Reset</a>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel Data Pembeli -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center bg-white d-print-none">
                        <h6 class="m-0 font-weight-bold text-primary">Detail Data Pembeli</h6>
                        <small class="text-muted"><?= htmlspecialchars($tanggalCetak); ?></small>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover mb-0">
                                <thead class="thead-light">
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
                                                <td class="font-weight-bold"><?= htmlspecialchars((string) ($row['nama'] ?? '-')); ?></td>
                                                <td><?= htmlspecialchars((string) ($row['username'] ?? '-')); ?></td>
                                                <td><?= htmlspecialchars((string) ($row['no_hp'] ?? '-')); ?></td>
                                                <td><?= htmlspecialchars((string) ($row['alamat'] ?? '-')); ?></td>
                                                <td class="text-center"><?= (int) ($row['total_pemesanan'] ?? 0); ?></td>
                                                <td class="text-center"><?= (int) ($row['total_booking'] ?? 0); ?></td>
                                                <td class="text-center"><?= (int) ($row['total_dp'] ?? 0); ?></td>
                                                <td class="text-center"><?= (int) ($row['total_lunas'] ?? 0); ?></td>
                                                <td class="text-center"><?= (int) ($row['total_batal'] ?? 0); ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="10" class="text-center text-muted py-4">Data pembeli tidak ditemukan.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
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