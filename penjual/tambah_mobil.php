<?php
session_start();
include "../config/koneksi.php";

if (!isset($_SESSION['role']) || $_SESSION['role'] != "penjual") {
    header("Location: ../auth/login.php");
    exit;
}

$id_user = $_SESSION['id_user'];
$q_penjual = mysqli_query($koneksi, "SELECT id_penjual FROM penjual WHERE id_user = '$id_user' LIMIT 1");
$penjual = mysqli_fetch_assoc($q_penjual);

if (!$penjual) {
    die("Data penjual tidak ditemukan.");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Tambah Mobil Dijual</title>

    <link href="../assets/vendor/fontawesome-free/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/sb-admin-2.min.css" rel="stylesheet">
    <link href="../assets/css/admin.css" rel="stylesheet">
</head>

<body id="page-top">

<div id="wrapper">

    <?php include "../includes/sidebar_penjual.php"; ?>

    <div id="content-wrapper" class="d-flex flex-column">

        <div id="content">

            <?php
            $pageTitle = "Tambah Mobil Dijual";
            include "../includes/topbar.php";
            ?>

            <div class="container-fluid">

                <div class="d-sm-flex align-items-center justify-content-between mb-4">
                    <h1 class="h3 mb-0 text-gray-800">Tambah Mobil yang Ingin Dijual</h1>

                    <a href="penawaran_mobil.php" class="btn btn-secondary btn-sm">
                        <i class="fas fa-arrow-left"></i> Kembali
                    </a>
                </div>

                <?php if (isset($_SESSION['error'])) { ?>
                    <div class="alert alert-danger">
                        <?= $_SESSION['error']; unset($_SESSION['error']); ?>
                    </div>
                <?php } ?>

                <div class="card shadow mb-4">

                    <div class="card-header py-3">
                        <h6 class="m-0 font-weight-bold text-primary">
                            Form Data Mobil
                        </h6>
                    </div>

                    <div class="card-body">

                        <form action="proses_tambah_mobil.php" method="POST" enctype="multipart/form-data">

                            <div class="form-group">
                                <label>Nama Mobil <span class="text-danger">*</span></label>
                                <input type="text"
                                       name="nama_mobil"
                                       class="form-control"
                                       placeholder="Contoh: Toyota Avanza 1.5 G"
                                       required>
                            </div>

                            <div class="form-row">
                                <div class="form-group col-md-4">
                                    <label>Tahun Produksi <span class="text-danger">*</span></label>
                                    <input type="number"
                                           name="tahun"
                                           class="form-control"
                                           min="1980"
                                           max="<?= date('Y'); ?>"
                                           placeholder="Contoh: 2021"
                                           required>
                                </div>

                                <div class="form-group col-md-5">
                                    <label>Harga (Rp) <span class="text-danger">*</span></label>
                                    <input type="number"
                                           name="harga"
                                           class="form-control"
                                           min="1"
                                           placeholder="Contoh: 185000000"
                                           required>
                                </div>

                                <div class="form-group col-md-3">
                                    <label>Stok <span class="text-danger">*</span></label>
                                    <input type="number"
                                           name="stok"
                                           class="form-control"
                                           min="1"
                                           value="1"
                                           required>
                                </div>
                            </div>

                            <div class="form-group">
                                <label>Foto Mobil <span class="text-danger">*</span></label>
                                <input type="file"
                                       name="foto"
                                       class="form-control-file"
                                       accept=".jpg,.jpeg,.png,.webp"
                                       required>
                                <small class="text-muted">Format: JPG, JPEG, PNG, WEBP. Maksimal 3 MB.</small>
                            </div>

                            <div class="form-group">
                                <label>Deskripsi / Kondisi Mobil <span class="text-danger">*</span></label>
                                <textarea name="deskripsi"
                                          class="form-control"
                                          rows="4"
                                          placeholder="Jelaskan kondisi mesin, kilometer, surat-surat (STNK/BPKB), pajak, dll."
                                          required></textarea>
                            </div>

                            <button type="submit" name="simpan_mobil" class="btn btn-primary">
                                <i class="fas fa-save"></i> Simpan Mobil
                            </button>

                            <a href="penawaran_mobil.php" class="btn btn-secondary">
                                Batal
                            </a>

                        </form>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<script src="../assets/vendor/jquery/jquery.min.js"></script>
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="../assets/vendor/jquery-easing/jquery.easing.min.js"></script>
<script src="../assets/js/sb-admin-2.min.js"></script>

</body>
</html>