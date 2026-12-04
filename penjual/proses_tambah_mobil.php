<?php
session_start();
include "../config/koneksi.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] != "penjual") {
    header("Location: ../auth/login.php");
    exit;
}

if (!isset($_POST['simpan_mobil'])) {
    header("Location: tambah_mobil.php");
    exit;
}

$id_user = $_SESSION['id_user'];
$q_penjual = mysqli_query($koneksi, "SELECT id_penjual FROM penjual WHERE id_user = '$id_user' LIMIT 1");
$penjual = mysqli_fetch_assoc($q_penjual);

if (!$penjual) {
    $_SESSION['error'] = "Data penjual tidak ditemukan.";
    header("Location: tambah_mobil.php");
    exit;
}

$id_penjual = (int)$penjual['id_penjual'];
$nama_mobil = mysqli_real_escape_string($koneksi, trim($_POST['nama_mobil'] ?? ''));
$tahun      = mysqli_real_escape_string($koneksi, trim($_POST['tahun'] ?? ''));
$harga      = mysqli_real_escape_string($koneksi, trim($_POST['harga'] ?? ''));
$stok       = (int)($_POST['stok'] ?? 1);
$deskripsi  = mysqli_real_escape_string($koneksi, trim($_POST['deskripsi'] ?? ''));
$status     = 'tersedia';

if ($nama_mobil === '' || $tahun === '' || $harga === '' || $deskripsi === '') {
    $_SESSION['error'] = "Semua field wajib diisi.";
    header("Location: tambah_mobil.php");
    exit;
}

if (!preg_match('/^\d{4}$/', $tahun) || (int)$tahun < 1980 || (int)$tahun > (int)date('Y')) {
    $_SESSION['error'] = "Tahun produksi tidak valid.";
    header("Location: tambah_mobil.php");
    exit;
}

if (!is_numeric($harga) || (float)$harga <= 0 || $stok <= 0) {
    $_SESSION['error'] = "Harga dan stok harus lebih dari 0.";
    header("Location: tambah_mobil.php");
    exit;
}

if (!isset($_FILES['foto']) || $_FILES['foto']['error'] !== UPLOAD_ERR_OK) {
    $_SESSION['error'] = "Foto mobil wajib diunggah.";
    header("Location: tambah_mobil.php");
    exit;
}

$allowed_ext = ['jpg', 'jpeg', 'png', 'webp'];
$file_name   = $_FILES['foto']['name'];
$file_size   = $_FILES['foto']['size'];
$file_tmp    = $_FILES['foto']['tmp_name'];
$ext         = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

if (!in_array($ext, $allowed_ext)) {
    $_SESSION['error'] = "Format foto harus JPG, JPEG, PNG, atau WEBP.";
    header("Location: tambah_mobil.php");
    exit;
}

if ($file_size > 3 * 1024 * 1024) {
    $_SESSION['error'] = "Ukuran foto maksimal 3 MB.";
    header("Location: tambah_mobil.php");
    exit;
}

$upload_dir = "../uploads/";
if (!is_dir($upload_dir)) {
    mkdir($upload_dir, 0777, true);
}

$nama_foto_baru = time() . "_" . bin2hex(random_bytes(5)) . "." . $ext;
$tujuan_upload  = $upload_dir . $nama_foto_baru;

if (!move_uploaded_file($file_tmp, $tujuan_upload)) {
    $_SESSION['error'] = "Gagal mengunggah foto mobil.";
    header("Location: tambah_mobil.php");
    exit;
}

$foto_safe = mysqli_real_escape_string($koneksi, $nama_foto_baru);

$insert = mysqli_query($koneksi, "
    INSERT INTO mobil (
        id_penjual,
        nama_mobil,
        harga,
        stok,
        status,
        deskripsi,
        tahun,
        foto
    ) VALUES (
        '$id_penjual',
        '$nama_mobil',
        '$harga',
        '$stok',
        '$status',
        '$deskripsi',
        '$tahun',
        '$foto_safe'
    )
");

if (!$insert) {
    if (file_exists($tujuan_upload)) {
        unlink($tujuan_upload);
    }
    $_SESSION['error'] = "Gagal menyimpan data mobil: " . mysqli_error($koneksi);
    header("Location: tambah_mobil.php");
    exit;
}

$_SESSION['success'] = "Mobil berhasil ditambahkan! Silakan klik 'Tawar Mobil' untuk mengajukan penawaran ke admin.";
header("Location: penawaran_mobil.php");
exit;
?>