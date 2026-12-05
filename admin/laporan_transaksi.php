<?php
session_start();
require_once "../config/koneksi.php";

date_default_timezone_set('Asia/Jakarta');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../auth/login.php");
    exit;
}

function isValidDateYmd(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

$defaultAwal  = date('Y-m-01');
$defaultAkhir = date('Y-m-d');

$tanggalAwal  = $_GET['tanggal_awal'] ?? $defaultAwal;
$tanggalAkhir = $_GET['tanggal_akhir'] ?? $defaultAkhir;
$status       = $_GET['status'] ?? 'semua';
$keyword      = trim($_GET['keyword'] ?? '');

if (!isValidDateYmd($tanggalAwal)) {
    $tanggalAwal = $defaultAwal;
}
if (!isValidDateYmd($tanggalAkhir)) {
    $tanggalAkhir = $defaultAkhir;
}
if ($tanggalAwal > $tanggalAkhir) {
    [$tanggalAwal, $tanggalAkhir] = [$tanggalAkhir, $tanggalAwal];
}

$allowedStatuses = ['semua', 'booking', 'dp', 'lunas', 'batal'];
if (!in_array($status, $allowedStatuses, true)) {
    $status = 'semua';
}

$sql = "
    SELECT
        p.id_pemesanan,
        p.tanggal_pesan,
        p.total_harga,
        p.status AS status_pemesanan,
        pb.nama AS nama_pembeli,
        m.nama_mobil,
        py.metode_bayar,
        py.status AS status_pembayaran
    FROM pemesanan p
    LEFT JOIN pembeli pb ON p.id_pembeli = pb.id_pembeli
    LEFT JOIN mobil m ON p.id_mobil = m.id_mobil
    LEFT JOIN pembayaran py ON p.id_pemesanan = py.id_pemesanan
    WHERE DATE(p.tanggal_pesan) BETWEEN ? AND ?
";

$params = [$tanggalAwal, $tanggalAkhir];
$types  = 'ss';

if ($status !== 'semua') {
    $sql .= " AND p.status = ?";
    $params[] = $status;
    $types    .= 's';
}

if ($keyword !== '') {
    $like = "%{$keyword}%";
    $sql .= "
        AND (
            pb.nama LIKE ?
            OR m.nama_mobil LIKE ?
            OR py.metode_bayar LIKE ?
            OR p.status LIKE ?
        )
    ";
    $params = array_merge($params, [$like, $like, $like, $like]);
    $types  .= 'ssss';
}

$sql .= " ORDER BY p.tanggal_pesan DESC";

$stmt = mysqli_prepare($koneksi, $sql);
mysqli_stmt_bind_param($stmt, $types, ...$params);
mysqli_stmt_execute($stmt);
$resultTransaksi = mysqli_stmt_get_result($stmt);

$dataTransaksi = [];
$totalTransaksi = 0;
$jumlahLunas = 0;
$totalPendapatan = 0.0;

while ($row = mysqli_fetch_assoc($resultTransaksi)) {
    $dataTransaksi[] = $row;
    $totalTransaksi++;

    if (($row['status_pemesanan'] ?? '') === 'lunas') {
        $jumlahLunas++;
        $totalPendapatan += (float) ($row['total_harga'] ?? 0);
    }
}

$statusMap = [
    'lunas'   => ['label' => 'Lunas',   'class' => 'status-success'],
    'booking' => ['label' => 'Booking', 'class' => 'status-warning'],
    'dp'      => ['label' => 'DP',      'class' => 'status-info'],
    'batal'   => ['label' => 'Batal',   'class' => 'status-danger'],
];

$tanggalCetak    = date('d/m/Y H:i') . ' WIB';
$tanggalTtd      = date('d F Y');
$periodeLabel    = date('d/m/Y', strtotime($tanggalAwal)) . ' - ' . date('d/m/Y', strtotime($tanggalAkhir));
$filterStatusLbl = ucfirst($status);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Transaksi</title>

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
            font-size: 1.45rem;
            font-weight: 700;
            color: #2e3648;
            line-height: 1.15;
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
            min-width: 88px;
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

        .status-danger {
            background-color: #fdecec;
            color: #b02a37;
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
                        <h2>Laporan Transaksi Showroom Mobil</h2>
                        <p>Rekapitulasi Pemesanan, Metode Pembayaran &amp; Pendapatan</p>
                    </div>
                    <div class="info-cetak">
                        <div>
                            <strong>Periode:</strong> <?= htmlspecialchars($periodeLabel); ?>
                            &nbsp;|&nbsp;
                            <strong>Status:</strong> <?= htmlspecialchars($filterStatusLbl); ?>
                            &nbsp;|&nbsp;
                            <strong>Total Transaksi:</strong> <?= $totalTransaksi; ?>
                            &nbsp;|&nbsp;
                            <strong>Pendapatan Lunas:</strong> Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?>
                        </div>
                        <div>
                            <strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?>
                        </div>
                    </div>
                </div>

                <!-- Header Halaman Web -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4 no-print">
                    <div>
                        <h1 class="h3 mb-1 page-title">Laporan Transaksi</h1>
                        <p class="mb-0 page-subtitle">
                            Daftar transaksi pemesanan dan pembayaran showroom mobil berdasarkan periode.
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
                                    <div class="summary-label">Total Transaksi (Filter)</div>
                                    <div class="summary-value"><?= $totalTransaksi; ?></div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-file-invoice"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card summary-card">
                            <div class="card-body">
                                <div>
                                    <div class="summary-label">Transaksi Lunas</div>
                                    <div class="summary-value"><?= $jumlahLunas; ?></div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-check-circle"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card summary-card">
                            <div class="card-body">
                                <div>
                                    <div class="summary-label">Total Pendapatan Lunas</div>
                                    <div class="summary-value">Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?></div>
                                </div>
                                <div class="summary-icon">
                                    <i class="fas fa-money-bill-wave"></i>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter Laporan -->
                <div class="card shadow-sm mb-4 no-print">
                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="row align-items-end">
                                <div class="col-md-3 mb-3 mb-md-0">
                                    <label for="tanggal_awal" class="font-weight-bold text-gray-700">Tanggal Awal</label>
                                    <input
                                        type="date"
                                        id="tanggal_awal"
                                        name="tanggal_awal"
                                        class="form-control"
                                        value="<?= htmlspecialchars($tanggalAwal); ?>"
                                    >
                                </div>

                                <div class="col-md-3 mb-3 mb-md-0">
                                    <label for="tanggal_akhir" class="font-weight-bold text-gray-700">Tanggal Akhir</label>
                                    <input
                                        type="date"
                                        id="tanggal_akhir"
                                        name="tanggal_akhir"
                                        class="form-control"
                                        value="<?= htmlspecialchars($tanggalAkhir); ?>"
                                    >
                                </div>

                                <div class="col-md-3 mb-3 mb-md-0">
                                    <label for="status" class="font-weight-bold text-gray-700">Status Transaksi</label>
                                    <select id="status" name="status" class="form-control">
                                        <option value="semua" <?= $status === 'semua' ? 'selected' : ''; ?>>Semua</option>
                                        <option value="booking" <?= $status === 'booking' ? 'selected' : ''; ?>>Booking</option>
                                        <option value="dp" <?= $status === 'dp' ? 'selected' : ''; ?>>DP</option>
                                        <option value="lunas" <?= $status === 'lunas' ? 'selected' : ''; ?>>Lunas</option>
                                        <option value="batal" <?= $status === 'batal' ? 'selected' : ''; ?>>Batal</option>
                                    </select>
                                </div>

                                <div class="col-md-3 mb-3 mb-md-0">
                                    <label for="keyword" class="font-weight-bold text-gray-700">Cari Transaksi</label>
                                    <input
                                        type="text"
                                        id="keyword"
                                        name="keyword"
                                        class="form-control"
                                        placeholder="Nama pembeli / mobil..."
                                        value="<?= htmlspecialchars($keyword); ?>"
                                    >
                                </div>
                            </div>

                            <div class="mt-3">
                                <button type="submit" class="btn btn-success">
                                    <i class="fas fa-search mr-1"></i> Cari
                                </button>
                                <a href="laporan_transaksi.php" class="btn btn-secondary">
                                    Reset
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel Data Transaksi -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center bg-white no-print">
                        <h6 class="m-0 font-weight-bold text-primary">
                            Detail Data Transaksi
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
                                        <th style="width: 145px;">Tanggal</th>
                                        <th>Pembeli</th>
                                        <th>Mobil</th>
                                        <th class="text-right" style="width: 165px;">Total Harga</th>
                                        <th class="text-center" style="width: 135px;">Metode Bayar</th>
                                        <th class="text-center" style="width: 130px;">Status Transaksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php if (!empty($dataTransaksi)): ?>
                                        <?php foreach ($dataTransaksi as $index => $row): ?>
                                            <?php
                                            $rawStatus = strtolower(trim((string) ($row['status_pemesanan'] ?? '')));
                                            $badgeInfo = $statusMap[$rawStatus] ?? [
                                                'label' => $rawStatus !== '' ? ucfirst($rawStatus) : '-',
                                                'class' => '',
                                            ];
                                            $tglFormatted = !empty($row['tanggal_pesan'])
                                                ? date('d/m/Y H:i', strtotime($row['tanggal_pesan']))
                                                : '-';
                                            $metodeBayar  = !empty($row['metode_bayar'])
                                                ? ucfirst(htmlspecialchars($row['metode_bayar']))
                                                : 'Cash';
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $index + 1; ?></td>
                                                <td><?= htmlspecialchars($tglFormatted); ?></td>
                                                <td class="font-weight-bold"><?= htmlspecialchars($row['nama_pembeli'] ?? '-'); ?></td>
                                                <td><?= htmlspecialchars($row['nama_mobil'] ?? '-'); ?></td>
                                                <td class="text-right">Rp <?= number_format((float) ($row['total_harga'] ?? 0), 0, ',', '.'); ?></td>
                                                <td class="text-center"><?= $metodeBayar; ?></td>
                                                <td class="text-center">
                                                    <span class="status-badge <?= htmlspecialchars($badgeInfo['class']); ?>">
                                                        <?= htmlspecialchars($badgeInfo['label']); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">
                                                Data transaksi tidak ditemukan.
                                            </td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot>
                                    <tr class="bg-light">
                                        <th colspan="4" class="text-right">Total Transaksi</th>
                                        <th colspan="3"><?= $totalTransaksi; ?> Data</th>
                                    </tr>
                                    <tr class="bg-light">
                                        <th colspan="4" class="text-right">Total Pendapatan Lunas</th>
                                        <th colspan="3">Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?></th>
                                    </tr>
                                </tfoot>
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