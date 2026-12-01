<?php
session_start();
require_once __DIR__.'/../config/database.php';
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');}
$_SESSION['csrf_broker'] ??= bin2hex(random_bytes(32));
$error='';
if ($_SERVER['REQUEST_METHOD']==='POST') {
 try {
  if (!hash_equals($_SESSION['csrf_broker'],(string)($_POST['csrf']??''))) throw new Exception('Token tidak valid.');
  $id=trim($_POST['id']??''); $nama=trim($_POST['nama']??''); $tel=trim($_POST['telepon']??'');
  if ($nama==='' || $tel==='') throw new Exception('Nama dan nomor telepon wajib diisi.');
  $pdo->beginTransaction();
  if ($id==='') {
   $pdo->exec('LOCK TABLE pengguna IN SHARE ROW EXCLUSIVE MODE');
   $n=$pdo->query("SELECT COALESCE(MAX(CAST(SUBSTRING(id_pengguna FROM 2) AS INTEGER)),0)+1 FROM pengguna WHERE id_pengguna ~ '^P[0-9]+$'")->fetchColumn();
   $id='P'.str_pad($n,3,'0',STR_PAD_LEFT);
   $username='broker_'.strtolower($id).'_'.bin2hex(random_bytes(4));
   $password=password_hash(bin2hex(random_bytes(32)),PASSWORD_DEFAULT);
   $pdo->prepare("INSERT INTO pengguna(id_pengguna,nama_pengguna,username,password,peran) VALUES (:id,:nama,:u,:p,'broker')")->execute(['id'=>$id,'nama'=>$nama,'u'=>$username,'p'=>$password]);
   $pdo->prepare('INSERT INTO broker(id_pengguna,no_telepon,persentase_komisi) VALUES (:id,:tel,10)')->execute(['id'=>$id,'tel'=>$tel]);
  } else {
   $q=$pdo->prepare('UPDATE broker SET no_telepon=:tel WHERE id_pengguna=:id');$q->execute(['tel'=>$tel,'id'=>$id]);
   if (!$q->rowCount()) throw new Exception('Broker tidak ditemukan.');
   $pdo->prepare('UPDATE pengguna SET nama_pengguna=:nama WHERE id_pengguna=:id')->execute(['nama'=>$nama,'id'=>$id]);
  }
  $pdo->commit(); header('Location: kelola_broker.php?ok=1');exit;
 } catch(Throwable $ex){if($pdo->inTransaction())$pdo->rollBack();$error=$ex instanceof PDOException?'Gagal menyimpan broker. Periksa constraint database.':$ex->getMessage();}
}
$rows=$pdo->query('SELECT b.*,p.nama_pengguna FROM broker b JOIN pengguna p USING(id_pengguna) ORDER BY p.nama_pengguna')->fetchAll(PDO::FETCH_ASSOC);
$edit=[];foreach($rows as $r){if($r['id_pengguna']===($_GET['edit']??''))$edit=$r;}
?>
<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Kelola Broker</title><link rel="stylesheet" href="../assets/css/style.css"></head><body><div class="container">
<aside class="sidebar"><div class="brand"><div class="brand-icon">V</div><div><h2>VILLA SHAN</h2><p>Property Management</p></div></div><p class="menu-title">MENU UTAMA</p><nav><a href="../index.php" class="menu">▦ Dashboard</a><a href="reservasi.php" class="menu">▣ Reservasi</a><a href="kalender.php" class="menu">▦ Kalender</a><a href="tamu.php" class="menu active">♙ Data Tamu</a><a href="pembayaran.php" class="menu">▤ Pembayaran</a><p class="menu-title">MANAJEMEN</p><a href="tarif_layanan.php" class="menu">◇ Tarif & Layanan</a><a href="pengeluaran.php" class="menu">▧ Pengeluaran</a><a href="laporan.php" class="menu">▥ Laporan</a></nav></aside>
<main class="main-content"><header class="topbar"><div><h2>Kelola Broker</h2><p>Tambah dan perbarui data master broker.</p></div><a class="back-link" href="tamu.php">Kembali ke Data Tamu</a></header>
<?php if($error): ?><div class="message error"><?=e($error)?></div><?php elseif(isset($_GET['ok'])): ?><div class="message">Broker berhasil disimpan.</div><?php endif; ?>
<div class="form-card"><h3><?= $edit?'Edit Broker':'Tambah Broker' ?></h3><form method="post"><input type="hidden" name="csrf" value="<?=e($_SESSION['csrf_broker'])?>"><input type="hidden" name="id" value="<?=e($edit['id_pengguna']??'')?>"><div class="form-group"><label>Nama Broker</label><input name="nama" required value="<?=e($edit['nama_pengguna']??'')?>"></div><div class="form-group"><label>No. Telepon</label><input name="telepon" type="tel" required value="<?=e($edit['no_telepon']??'')?>"></div><div class="form-group"><label>Komisi (%)</label><input readonly value="<?=e($edit['persentase_komisi']??10)?>"></div><div class="form-actions"><a class="cancel-button" href="kelola_broker.php">Batal / Tambah Baru</a><button class="save-button">Simpan</button></div></form></div>
<div class="table-card" style="margin-top:24px"><div class="table-top"><strong>Daftar Broker</strong></div><div class="table-responsive"><table><thead><tr><th>ID</th><th>Nama Broker</th><th>No. Telepon</th><th>Komisi</th><th>Aksi</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?=e($r['id_pengguna'])?></td><td><?=e($r['nama_pengguna'])?></td><td><?=e($r['no_telepon'])?></td><td><?=e($r['persentase_komisi'])?>%</td><td><a class="edit-button" href="?edit=<?=urlencode($r['id_pengguna'])?>">Edit</a></td></tr><?php endforeach; ?></tbody></table></div></div></main></div></body></html>
