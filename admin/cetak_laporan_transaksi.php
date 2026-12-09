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
<title>Laporan Transaksi Showroom Mobil</title>
<style>
@page { size: A4 landscape; margin: 12mm 12mm; }
* { box-sizing: border-box; }
html, body { margin: 0; padding: 0; width: 100%; }
body { color:#000; background:#fff; font-family:"Times New Roman",Times,serif; font-size:10pt; }
.kop-laporan { text-align:center; border-bottom:3px double #000; padding:0 0 8px; margin:0 0 10px; }
.kop-laporan h2 { margin:0 0 4px; font-size:15pt; line-height:1.2; font-weight:bold; text-transform:uppercase; }
.kop-laporan p { margin:0; font-size:9.5pt; }
.info-cetak { display:flex; justify-content:space-between; align-items:flex-start; gap:12px; margin:0 0 12px; font-size:9pt; line-height:1.45; }
.info-cetak .waktu { text-align:right; white-space:nowrap; }
table { width:100%; border-collapse:collapse; border-spacing:0; table-layout:auto; margin:0; color:#000; background:#fff; }
thead { display:table-header-group; }
tfoot { display:table-row-group; }
tr { break-inside:avoid; page-break-inside:avoid; }
th, td { border:1px solid #000; padding:5px 6px; color:#000; background:#fff; font-size:8.5pt; line-height:1.25; vertical-align:middle; white-space:normal; overflow-wrap:anywhere; }
th { text-align:center; font-weight:bold; }
.text-center { text-align:center; } .text-right { text-align:right; } .font-weight-bold { font-weight:bold; }
.badge { display:inline; padding:0; border:0; background:transparent; color:#000; font-size:inherit; }
.ttd-wrapper { display:flex; justify-content:flex-end; width:100%; margin-top:22px; break-inside:avoid; page-break-inside:avoid; }
.ttd-box { width:220px; text-align:center; font-size:9.5pt; } .ttd-space { height:58px; }
@media screen { body { max-width:1200px; margin:24px auto; padding:24px; box-shadow:0 0 8px #bbb; } .aksi { margin-bottom:16px; text-align:right; } .aksi button { padding:8px 16px; cursor:pointer; } }
@media print { .aksi { display:none; } body { margin:0; padding:0; box-shadow:none; } }
</style>
</head>
<body>
<div class="aksi"><button type="button" onclick="window.print()">Cetak / Simpan PDF</button></div>
<div class="kop-laporan"><h2>Laporan Transaksi Showroom Mobil</h2><p>Rekapitulasi Pemesanan, Metode Pembayaran & Pendapatan</p></div>
<div class="info-cetak"><div><strong>Periode:</strong> <?= htmlspecialchars($periodeLabel); ?> &nbsp;|&nbsp;
<strong>Status:</strong> <?= htmlspecialchars($filterStatusLbl); ?> &nbsp;|&nbsp;
<strong>Total Transaksi:</strong> <?= $totalTransaksi; ?> &nbsp;|&nbsp;
<strong>Pendapatan Lunas:</strong> Rp <?= number_format($totalPendapatan, 0, ',', '.'); ?></div><div class="waktu"><strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?></div></div>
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
<div class="ttd-wrapper"><div class="ttd-box"><div>Mengetahui, <?= htmlspecialchars($tanggalTtd); ?></div><div><strong>Admin Showroom</strong></div><div class="ttd-space"></div><div>( _______________________ )</div></div></div>
</body>
</html>
