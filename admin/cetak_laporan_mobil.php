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
<title>Laporan Data Mobil Showroom Mobil</title>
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
<div class="kop-laporan"><h2>Laporan Data Mobil Showroom Mobil</h2><p>Rekapitulasi Inventaris Kendaraan, Harga & Status Ketersediaan</p></div>
<div class="info-cetak"><div><strong>Total Data:</strong> <?= (int) ($summary['total_model'] ?? 0); ?> &nbsp;|&nbsp;
<strong>Total Stok:</strong> <?= (int) ($summary['total_stok'] ?? 0); ?> Unit &nbsp;|&nbsp;
<strong>Stok Tersedia:</strong> <?= (int) ($summary['stok_tersedia'] ?? 0); ?> Unit &nbsp;|&nbsp;
<strong>Filter Status:</strong> <?= htmlspecialchars($labelStatus); ?></div><div class="waktu"><strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?></div></div>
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
<div class="ttd-wrapper"><div class="ttd-box"><div>Mengetahui, <?= htmlspecialchars($tanggalTtd); ?></div><div><strong>Admin Showroom</strong></div><div class="ttd-space"></div><div>( _______________________ )</div></div></div>
</body>
</html>
