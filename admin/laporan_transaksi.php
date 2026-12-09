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

function isValidDateYmd(string $date): bool
{
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    return $dt !== false && $dt->format('Y-m-d') === $date;
}

$defaultAwal  = date('Y-m-01');
$defaultAkhir = date('Y-m-d');

$tanggalAwal  = (string) ($_GET['tanggal_awal'] ?? $defaultAwal);
$tanggalAkhir = (string) ($_GET['tanggal_akhir'] ?? $defaultAkhir);
$status       = (string) ($_GET['status'] ?? 'semua');
$keyword      = trim((string) ($_GET['keyword'] ?? ''));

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
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
    $types  .= 'ssss';
}

$sql .= " ORDER BY p.tanggal_pesan DESC";

$stmt = mysqli_prepare($koneksi, $sql);
if (!$stmt) {
    die("Query transaksi gagal disiapkan: " . htmlspecialchars(mysqli_error($koneksi)));
}

if ($types !== '' && !empty($params)) {
    $bindArgs = [$stmt, $types];
    foreach ($params as $key => $val) {
        $bindArgs[] = &$params[$key];
    }
    call_user_func_array('mysqli_stmt_bind_param', $bindArgs);
}

if (!mysqli_stmt_execute($stmt)) {
    die("Eksekusi query transaksi gagal: " . htmlspecialchars(mysqli_stmt_error($stmt)));
}

$resultTransaksi = mysqli_stmt_get_result($stmt);
$dataTransaksi = [];
$totalTransaksi = 0;
$jumlahLunas = 0;
$totalPendapatan = 0.0;

if ($resultTransaksi) {
    while ($row = mysqli_fetch_assoc($resultTransaksi)) {
        $dataTransaksi[] = $row;
        $totalTransaksi++;

        if (strtolower(trim((string) ($row['status_pemesanan'] ?? ''))) === 'lunas') {
            $jumlahLunas++;
            $totalPendapatan += (float) ($row['total_harga'] ?? 0);
        }
    }
    mysqli_free_result($resultTransaksi);
}
mysqli_stmt_close($stmt);

$badgeMap = [
    'lunas'   => 'badge-success',
    'booking' => 'badge-warning',
    'dp'      => 'badge-info',
    'batal'   => 'badge-danger',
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
                        <h2>Laporan Transaksi Showroom Mobil</h2>
                        <p>Rekapitulasi Pemesanan, Metode Pembayaran & Pendapatan</p>
                    </div>
                    <div class="info-cetak">
                        <div>
                            <strong>Periode:</strong> <?= htmlspecialchars($periodeLabel); ?>
                             | 
                            <strong>Status:</strong> <?= htmlspecialchars($filterStatusLbl); ?>
                             | 
                            <strong>Total Transaksi:</strong> <?= $totalTransaksi; ?>
                             | 
                            <strong>Pendapatan Lunas:</strong> Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?>
                        </div>
                        <div>
                            <strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?>
                        </div>
                    </div>
                </div>

                <!-- Header Layar -->
                <div class="d-sm-flex align-items-center justify-content-between mb-4 d-print-none">
                    <div>
                        <h1 class="h3 mb-0 text-gray-800 font-weight-bold">Laporan Transaksi</h1>
                        <small class="text-muted">Daftar transaksi pemesanan dan pembayaran berdasarkan periode.</small>
                    </div>
                    <a href="cetak_laporan_transaksi.php<?= !empty($_SERVER['QUERY_STRING']) ? '?' . htmlspecialchars($_SERVER['QUERY_STRING'], ENT_QUOTES, 'UTF-8') : ''; ?>" target="_blank" class="btn btn-primary btn-sm mt-2 mt-sm-0 d-print-none">
    <i class="fas fa-print mr-1"></i> Cetak Laporan
</a>
                </div>

                <!-- Ringkasan -->
                <div class="row mb-4 d-print-none">
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card border-left-primary shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Transaksi (Filter)</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $totalTransaksi; ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4 mb-3 mb-md-0">
                        <div class="card border-left-success shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Transaksi Lunas</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800"><?= $jumlahLunas; ?></div>
                            </div>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="card border-left-info shadow-sm h-100 py-2">
                            <div class="card-body py-2">
                                <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Total Pendapatan Lunas</div>
                                <div class="h5 mb-0 font-weight-bold text-gray-800">Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?></div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Filter -->
                <div class="card shadow-sm mb-4 d-print-none">
                    <div class="card-body">
                        <form method="GET" action="">
                            <div class="form-row align-items-end">
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="tanggal_awal" class="small font-weight-bold">Tanggal Awal</label>
                                    <input type="date" id="tanggal_awal" name="tanggal_awal" class="form-control"
                                           value="<?= htmlspecialchars($tanggalAwal); ?>">
                                </div>
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="tanggal_akhir" class="small font-weight-bold">Tanggal Akhir</label>
                                    <input type="date" id="tanggal_akhir" name="tanggal_akhir" class="form-control"
                                           value="<?= htmlspecialchars($tanggalAkhir); ?>">
                                </div>
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="status" class="small font-weight-bold">Status Transaksi</label>
                                    <select id="status" name="status" class="form-control">
                                        <option value="semua" <?= $status === 'semua' ? 'selected' : ''; ?>>Semua</option>
                                        <option value="booking" <?= $status === 'booking' ? 'selected' : ''; ?>>Booking</option>
                                        <option value="dp" <?= $status === 'dp' ? 'selected' : ''; ?>>DP</option>
                                        <option value="lunas" <?= $status === 'lunas' ? 'selected' : ''; ?>>Lunas</option>
                                        <option value="batal" <?= $status === 'batal' ? 'selected' : ''; ?>>Batal</option>
                                    </select>
                                </div>
                                <div class="col-md-3 mb-2 mb-md-0">
                                    <label for="keyword" class="small font-weight-bold">Cari Transaksi</label>
                                    <input type="text" id="keyword" name="keyword" class="form-control"
                                           placeholder="Nama pembeli / mobil..."
                                           value="<?= htmlspecialchars($keyword); ?>">
                                </div>
                            </div>
                            <div class="mt-3">
                                <button type="submit" class="btn btn-success"><i class="fas fa-search mr-1"></i> Cari</button>
                                <a href="laporan_transaksi.php" class="btn btn-secondary">Reset</a>
                            </div>
                        </form>
                    </div>
                </div>

                <!-- Tabel Data Transaksi -->
                <div class="card shadow-sm mb-4">
                    <div class="card-header py-3 d-flex justify-content-between align-items-center bg-white d-print-none">
                        <h6 class="m-0 font-weight-bold text-primary">Detail Data Transaksi</h6>
                        <small class="text-muted"><?= htmlspecialchars($tanggalCetak); ?></small>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-bordered table-hover mb-0">
                                <thead class="thead-light">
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
                                            $badge = $badgeMap[$rawStatus] ?? 'badge-secondary';
                                            $tglFormatted = !empty($row['tanggal_pesan'])
                                                ? date('d/m/Y H:i', strtotime((string) $row['tanggal_pesan']))
                                                : '-';
                                            $metodeBayar = !empty($row['metode_bayar'])
                                                ? ucfirst((string) $row['metode_bayar'])
                                                : 'Cash';
                                            ?>
                                            <tr>
                                                <td class="text-center"><?= $index + 1; ?></td>
                                                <td><?= htmlspecialchars($tglFormatted); ?></td>
                                                <td class="font-weight-bold"><?= htmlspecialchars((string) ($row['nama_pembeli'] ?? '-')); ?></td>
                                                <td><?= htmlspecialchars((string) ($row['nama_mobil'] ?? '-')); ?></td>
                                                <td class="text-right">Rp <?= number_format((float) ($row['total_harga'] ?? 0), 0, ',', '.'); ?></td>
                                                <td class="text-center"><?= htmlspecialchars($metodeBayar); ?></td>
                                                <td class="text-center">
                                                    <span class="badge <?= $badge; ?> px-2 py-1">
                                                        <?= htmlspecialchars($rawStatus !== '' ? ucfirst($rawStatus) : '-'); ?>
                                                    </span>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
                                    <?php else: ?>
                                        <tr>
                                            <td colspan="7" class="text-center text-muted py-4">Data transaksi tidak ditemukan.</td>
                                        </tr>
                                    <?php endif; ?>
                                </tbody>
                                <tfoot class="bg-light font-weight-bold">
                                    <tr>
                                        <th colspan="4" class="text-right">Total Transaksi</th>
                                        <th colspan="3"><?= $totalTransaksi; ?> Data</th>
                                    </tr>
                                    <tr>
                                        <th colspan="4" class="text-right">Total Pendapatan Lunas</th>
                                        <th colspan="3">Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?></th>
                                    </tr>
                                </tfoot>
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