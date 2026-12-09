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
<title>Laporan Data Pembeli Showroom Mobil</title>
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
<div class="kop-laporan"><h2>Laporan Data Pembeli Showroom Mobil</h2><p>Rekapitulasi Data Pelanggan & Riwayat Status Transaksi</p></div>
<div class="info-cetak"><div><strong>Total Pembeli:</strong> <?= $totalPembeli; ?> &nbsp;|&nbsp;
<strong>Pernah Transaksi:</strong> <?= $totalPembeliTransaksi; ?> &nbsp;|&nbsp;
<strong>Transaksi Lunas:</strong> <?= $totalPembeliLunas; ?></div><div class="waktu"><strong>Dicetak:</strong> <?= htmlspecialchars($tanggalCetak); ?></div></div>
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
<div class="ttd-wrapper"><div class="ttd-box"><div>Mengetahui, <?= htmlspecialchars($tanggalTtd); ?></div><div><strong>Admin Showroom</strong></div><div class="ttd-space"></div><div>( _______________________ )</div></div></div>
</body>
</html>
