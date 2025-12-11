<?php
include 'db.php';
$id = $_GET['id'];

$conn->query("DELETE FROM data WHERE id=$id");

$qrcodePath = "qrcodes/$id.png";
if (file_exists($qrcodePath)) unlink($qrcodePath);

echo "<script>alert('Data berhasil dihapus!'); window.location='index.php';</script>";
?>