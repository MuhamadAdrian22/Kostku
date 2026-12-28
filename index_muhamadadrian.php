<?php
define('KOSTKU', 1);
require __DIR__ . '/config_muhamadadrian.php';
require __DIR__ . '/helpers_muhamadadrian.php';
require __DIR__ . '/owner_actions_muhamadadrian.php';
require __DIR__ . '/owner_views_muhamadadrian.php';
require __DIR__ . '/fitur_muhamadadrian.php';

$page = $_GET['page'] ?? 'home';
$me = user();

// ───────────────────────── Aksi (POST) ─────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Jika file yang dikirim melebihi batas PHP, seluruh isi POST kosong. Beri tahu dengan jelas.
    if (empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        flash('Ukuran seluruh foto terlalu besar untuk dikirim sekaligus. Unggah lebih sedikit foto per kali, maksimal 5 MB per foto.', 'err');
        $pg = preg_replace('/[^a-z_]/', '', (string)$page) ?: 'home';
        go('?page=' . $pg . (isset($_GET['id']) ? '&id=' . (int)$_GET['id'] : ''));
    }
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if (in_array($action, OWNER_ACTIONS, true)) handle_owner_post($pdo, $me, $action);

    handle_fitur_post($pdo, $me, $action);

    if ($action === 'register') {
        $name = trim($_POST['name'] ?? ''); $email = strtolower(trim($_POST['email'] ?? ''));
        $phone = trim($_POST['phone'] ?? ''); $pw = $_POST['password'] ?? ''; $role = $_POST['role'] ?? 'tenant';
        if (strlen($name) < 2 || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($phone) < 8 || strlen($pw) < 10 || !in_array($role, ['tenant', 'owner'], true)) {
            flash('Data belum valid. Periksa nama, email, nomor WhatsApp, dan pastikan password minimal 10 karakter.', 'err'); go('?page=register');
        }
        try {
            $pdo->prepare('INSERT INTO users(name,email,phone,password_hash,role) VALUES(?,?,?,?,?)')
                ->execute([$name, $email, $phone, password_hash($pw, PASSWORD_DEFAULT), $role]);
            flash('Pendaftaran berhasil. Silakan masuk.'); go('?page=login');
        } catch (PDOException $e) { flash('Email ini sudah terdaftar atau pendaftaran gagal. Coba masuk, atau gunakan email lain.', 'err'); go('?page=register'); }
    }
    if ($action === 'login') {
        $s = $pdo->prepare('SELECT id,name,email,phone,password_hash,role FROM users WHERE email=?');
        $s->execute([strtolower(trim($_POST['email'] ?? ''))]); $u = $s->fetch();
        if ($u && password_verify($_POST['password'] ?? '', $u['password_hash'])) {
            session_regenerate_id(true); unset($u['password_hash']); $_SESSION['user'] = $u;
            flash('Selamat datang, ' . $u['name'] . '.');
            if (!empty($_SESSION['back'])) { $b = (int)$_SESSION['back']; unset($_SESSION['back']); go('?page=room&id=' . $b . '#komentar'); }
            go($u['role'] === 'owner' ? '?page=owner' : ($u['role'] === 'admin' ? '?page=admin' : 'index_muhamadadrian.php'));
        }
        flash('Email atau password salah. Periksa lagi lalu coba masuk.', 'err'); go('?page=login');
    }
    if ($action === 'logout') { session_unset(); session_regenerate_id(true); flash('Anda telah keluar.'); go(); }

    if ($action === 'update_profile') {
        require_role('tenant'); $name = trim($_POST['name'] ?? ''); $phone = trim($_POST['phone'] ?? '');
        if (strlen($name) < 2 || strlen($phone) < 8) { flash('Nama atau nomor WhatsApp belum valid.', 'err'); go('?page=tenant'); }
        $pdo->prepare("UPDATE users SET name=?,phone=? WHERE id=? AND role='tenant'")->execute([$name, $phone, $me['id']]);
        $_SESSION['user']['name'] = $name; $_SESSION['user']['phone'] = $phone;
        flash('Profil berhasil diperbarui.'); go('?page=tenant');
    }
    if ($action === 'change_password') {
        require_role('tenant'); $old = $_POST['old_password'] ?? ''; $new = $_POST['new_password'] ?? '';
        $s = $pdo->prepare("SELECT password_hash FROM users WHERE id=? AND role='tenant'"); $s->execute([$me['id']]); $hash = $s->fetchColumn();
        if (!$hash || !password_verify($old, $hash) || strlen($new) < 10) { flash('Password lama salah atau password baru kurang dari 10 karakter.', 'err'); go('?page=tenant'); }
        $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($new, PASSWORD_DEFAULT), $me['id']]);
        flash('Password berhasil diganti.'); go('?page=tenant');
    }
    if ($action === 'update_survey') {
        require_role('tenant'); $id = (int)($_POST['survey_id'] ?? 0); $date = $_POST['survey_date'] ?? '';
        if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')) { flash('Tanggal survei tidak valid. Pilih hari ini atau setelahnya.', 'err'); go('?page=tenant'); }
        $s = $pdo->prepare("UPDATE survey_requests SET survey_date=? WHERE id=? AND tenant_user_id=? AND status='new'"); $s->execute([$date, $id, $me['id']]);
        flash($s->rowCount() ? 'Jadwal survei diperbarui.' : 'Survei tidak ditemukan atau sudah diproses.', $s->rowCount() ? 'ok' : 'err'); go('?page=tenant');
    }
    if ($action === 'cancel_survey') {
        require_role('tenant'); $id = (int)($_POST['survey_id'] ?? 0);
        $s = $pdo->prepare("UPDATE survey_requests SET status='cancelled' WHERE id=? AND tenant_user_id=? AND status='new'"); $s->execute([$id, $me['id']]);
        flash($s->rowCount() ? 'Pengajuan survei dibatalkan.' : 'Survei tidak ditemukan atau sudah diproses.', $s->rowCount() ? 'ok' : 'err'); go('?page=tenant');
    }
    if ($action === 'survey') {
        $room = (int)($_POST['room_id'] ?? 0); $date = $_POST['survey_date'] ?? ''; $name = trim($_POST['name'] ?? ''); $phone = trim($_POST['phone'] ?? '');
        $s = $pdo->prepare("SELECT id FROM rooms WHERE id=? AND status='active'"); $s->execute([$room]);
        if (!$s->fetch() || !$name || strlen($phone) < 8 || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) || $date < date('Y-m-d')) {
            flash('Data survei belum valid. Periksa nama, nomor WhatsApp, dan tanggal.', 'err'); go('?page=room&id=' . $room);
        }
        $ref = bin2hex(random_bytes(16));
        $pdo->prepare('INSERT INTO survey_requests(room_id,tenant_user_id,name,phone,survey_date,referral_code) VALUES(?,?,?,?,?,?)')
            ->execute([$room, ($me && $me['role'] === 'tenant') ? (int)$me['id'] : null, $name, $phone, $date, $ref]);
        flash('Permintaan survei terkirim. Simpan kode referensi: ' . $ref); go('?page=room&id=' . $room);
    }
    if ($action === 'admin_status') {
        require_role('admin'); $id = (int)($_POST['survey_id'] ?? 0); $status = $_POST['status'] ?? '';
        if (isset(SURVEY_STATUS[$status])) {
            $pdo->beginTransaction();
            try {
                $pdo->prepare('UPDATE survey_requests SET status=? WHERE id=?')->execute([$status, $id]);
                if ($status === 'rented') {
                    $q = $pdo->prepare('SELECT sr.*,r.owner_id FROM survey_requests sr JOIN rooms r ON r.id=sr.room_id WHERE sr.id=?'); $q->execute([$id]); $v = $q->fetch();
                    if ($v) $pdo->prepare('INSERT IGNORE INTO rentals(survey_id,room_id,owner_id,tenant_name,success_fee,rented_at) VALUES(?,?,?,?,100000,CURDATE())')->execute([$id, $v['room_id'], $v['owner_id'], $v['name']]);
                }
                $pdo->commit(); flash('Status survei diperbarui.');
            } catch (Throwable $e) { $pdo->rollBack(); flash('Gagal memperbarui status.', 'err'); }
        }
        go('?page=admin');
    }
    if ($action === 'room_status') {
        require_role('admin'); $st = $_POST['status'] ?? '';
        if (isset(ROOM_STATUS[$st])) { $pdo->prepare('UPDATE rooms SET status=? WHERE id=?')->execute([$st, (int)($_POST['room_id'] ?? 0)]); flash('Status properti diperbarui.'); }
        go('?page=admin');
    }
    if ($action === 'review_status') {
        require_role('admin'); $st = $_POST['status'] ?? '';
        if (isset(REVIEW_STATUS[$st])) { $pdo->prepare('UPDATE reviews SET status=? WHERE id=?')->execute([$st, (int)($_POST['review_id'] ?? 0)]); flash('Moderasi ulasan diperbarui.'); }
        go('?page=admin');
    }
    if ($action === 'fee_paid') {
        require_role('admin'); $pdo->prepare("UPDATE rentals SET payment_status='paid' WHERE id=?")->execute([(int)($_POST['rental_id'] ?? 0)]);
        flash('Pembayaran dicatat.'); go('?page=admin');
    }
}

// ───────────────────────── Pemeriksaan akses & data awal (sebelum ada output) ─────────────────────────
$roleByPage = ['tenant' => 'tenant', 'owner' => 'owner', 'owner_add' => 'owner', 'owner_edit' => 'owner', 'owner_survey' => 'owner', 'admin' => 'admin'];
if (isset($roleByPage[$page])) require_role($roleByPage[$page]);
$editRoom = null;
if ($page === 'owner_edit') {
    $editRoom = get_owner_room($pdo, (int)($_GET['id'] ?? 0), (int)$me['id']);
    if (!$editRoom) { flash('Kost tidak ditemukan atau bukan milik Anda.', 'err'); go('?page=owner'); }
}

// ───────────────────────── Kerangka halaman ─────────────────────────
function head(string $title): void {
    global $me, $page;
    $role = $me['role'] ?? '';
    $menu = ['home' => 'Jelajahi', 'reviews' => 'Ulasan', 'help' => 'Bantuan'];
    if ($role === 'owner')  $menu['owner']  = 'Dashboard';
    if ($role === 'tenant') $menu['tenant'] = 'Akun saya';
    if ($role === 'admin')  $menu['admin']  = 'Admin';
    ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?=e($title)?> · KostKu</title>
<link rel="stylesheet" href="assets/style_muhamadadrian.css">
<link rel="stylesheet" href="assets/tema_muhamadadrian.css">
<script>try{if(localStorage.getItem('tema')==='dark')document.documentElement.dataset.theme='dark'}catch(e){}</script>
</head><body><header class="topbar"><a class="brand" href="index_muhamadadrian.php"><span class="brandmark">K</span>KostKu</a>
<div class="tools"><button type="button" class="iconbtn" id="btnTema" aria-label="Ganti tema">◐</button><button type="button" class="iconbtn" id="btnMenu" aria-label="Buka menu" aria-expanded="false">☰</button></div>
<nav id="menu">
<?php foreach ($menu as $k => $label): ?><a class="navlink <?=$page === $k ? 'on' : ''?>" href="<?=$k === 'home' ? 'index_muhamadadrian.php' : '?page=' . $k?>"><?=$label?></a><?php endforeach; ?>
<?php if ($me): ?><span class="hello">Hai, <?=e($me['name'])?></span><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="logout"><button class="btn ghost">Keluar</button></form><?php else: ?><a class="btn small" href="?page=login">Masuk</a><?php endif; ?>
</nav></header><main class="wrap"><?php
    if (!empty($_SESSION['flash'])) {
        $f = $_SESSION['flash']; unset($_SESSION['flash']);
        if (is_string($f)) $f = ['msg' => $f, 'type' => 'ok', 'items' => []];
        $err = ($f['type'] ?? 'ok') === 'err';
        ?><div class="notice <?=$err ? 'err' : ''?>" role="<?=$err ? 'alert' : 'status'?>"><?=e($f['msg'])?><?php if (!empty($f['items'])): ?><ul><?php foreach ($f['items'] as $it): ?><li><?=e($it)?></li><?php endforeach; ?></ul><?php endif; ?></div><?php
    }
}
function foot(): void { ?></main><footer><b>KostKu</b><p>Temukan tempat tinggal yang terasa seperti rumah.</p><p><a href="?page=help">Pusat bantuan</a></p><small>Platform penghubung pemilik kost dan calon penyewa · Kebon Jeruk, Jakarta Barat</small></footer><script src="assets/app_muhamadadrian.js"></script>
<script>
document.getElementById('btnTema').onclick = () => {
  const root = document.documentElement, gelap = root.dataset.theme !== 'dark';
  root.dataset.theme = gelap ? 'dark' : '';
  try { localStorage.setItem('tema', gelap ? 'dark' : 'light'); } catch (e) {}
};
document.getElementById('btnMenu').onclick = function () {
  this.setAttribute('aria-expanded', document.getElementById('menu').classList.toggle('open'));
};
</script></body></html><?php }

$titles = ['login' => 'Masuk', 'register' => 'Daftar', 'tenant' => 'Akun saya', 'owner' => 'Kost saya', 'owner_add' => 'Tambah kost',
    'owner_edit' => 'Edit kost', 'owner_survey' => 'Jadwal survei', 'room' => 'Detail kost', 'admin' => 'Admin', 'reviews' => 'Ulasan', 'help' => 'Bantuan', 'forgot' => 'Lupa password', 'reset' => 'Password baru'];
head($titles[$page] ?? 'Temukan kost');

// ───────────────────────── Halaman ─────────────────────────
if (in_array($page, ['help', 'forgot', 'reset'], true)) { view_fitur($page);
} elseif ($page === 'login' || $page === 'register') { ?>
<section class="panel auth"><span class="eyebrow">SELAMAT DATANG DI KOSTKU</span><h1><?=$page === 'login' ? 'Masuk kembali' : 'Buat akun baru'?></h1><p class="muted">Temukan kost atau kelola properti dengan mudah.</p>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="<?=$page === 'login' ? 'login' : 'register'?>">
<?php if ($page === 'register'): ?><label>Nama lengkap<input name="name" required maxlength="120"></label><label>Nomor WhatsApp<input name="phone" required minlength="8"></label><label>Daftar sebagai<select name="role"><option value="tenant">Pencari kost</option><option value="owner">Pemilik kost</option></select></label><?php endif; ?>
<label>Email<input type="email" name="email" required></label><label>Password<input type="password" name="password" minlength="10" required></label><button class="btn full"><?=$page === 'login' ? 'Masuk ke akun' : 'Daftar sekarang'?></button></form>
<?php if ($page === 'login'): ?><p><a href="?page=forgot">Lupa password?</a></p><?php endif; ?>
<p><?=$page === 'login' ? 'Belum punya akun?' : 'Sudah punya akun?'?> <a href="?page=<?=$page === 'login' ? 'register' : 'login'?>"><?=$page === 'login' ? 'Daftar' : 'Masuk'?></a></p></section>

<?php } elseif ($page === 'tenant') {
    $s = $pdo->prepare('SELECT sr.*,r.name room_name,r.address room_address FROM survey_requests sr JOIN rooms r ON r.id=sr.room_id WHERE sr.tenant_user_id=? ORDER BY sr.created_at DESC');
    $s->execute([$me['id']]); $surveys = $s->fetchAll(); ?>
<section class="pageintro"><span class="eyebrow">AREA PENYEWA</span><h1>Dashboard penyewa</h1><p>Kelola profil dan pantau pengajuan survei kost Anda.</p></section>
<section class="panel"><h2>Informasi akun</h2><form method="post" class="formgrid"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="update_profile"><label>Nama lengkap<input name="name" value="<?=e($me['name'])?>" required maxlength="120"></label><label>Email<input value="<?=e($me['email'])?>" disabled></label><label>Nomor WhatsApp<input name="phone" value="<?=e($me['phone'])?>" required minlength="8"></label><button class="btn">Simpan perubahan profil</button></form></section>
<section class="panel"><h2>Ubah password</h2><form method="post" class="formgrid"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="change_password"><label>Password saat ini<input type="password" name="old_password" required></label><label>Password baru<input type="password" name="new_password" minlength="10" required></label><button class="btn">Perbarui password</button></form></section>
<section class="panel"><h2>Riwayat survei</h2>
<?php if (!$surveys): ?><div class="empty"><p>Belum ada pengajuan survei yang terhubung dengan akun ini. Pastikan Anda masuk sebelum mengirim pengajuan agar riwayat tersimpan di dashboard.</p><a class="btn" href="index_muhamadadrian.php">Cari kost</a></div><?php endif; ?>
<?php foreach ($surveys as $v): ?><div class="manageitem"><div><b><?=e($v['room_name'])?></b><p><?=e($v['room_address'])?></p><small>Tanggal: <?=e(date_id($v['survey_date']))?> · Status: <?=survey_badge($v['status'])?></small><p><small>Kode referensi: <?=e($v['referral_code'])?></small></p></div>
<?php if ($v['status'] === 'new'): ?><div class="survey-actions"><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="update_survey"><input type="hidden" name="survey_id" value="<?=$v['id']?>"><label>Ubah tanggal<input type="date" name="survey_date" min="<?=date('Y-m-d')?>" value="<?=e($v['survey_date'])?>" required></label><button class="btn small">Perbarui</button></form><form method="post" data-confirm="Batalkan pengajuan survei ini?" data-confirm-ok="Ya, batalkan"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="cancel_survey"><input type="hidden" name="survey_id" value="<?=$v['id']?>"><button class="btn small danger">Batalkan</button></form></div><?php endif; ?></div><?php endforeach; ?></section>

<?php } elseif ($page === 'owner') { view_owner_home($pdo, $me);
} elseif ($page === 'owner_add') { view_owner_add($pdo, $me);
} elseif ($page === 'owner_edit') { view_owner_edit($pdo, $me, $editRoom);
} elseif ($page === 'owner_survey') { view_owner_survey($pdo, $me);

} elseif ($page === 'room') {
    $id = (int)($_GET['id'] ?? 0);
    $s = $pdo->prepare('SELECT r.*,u.name owner_name FROM rooms r LEFT JOIN users u ON u.id=r.owner_id WHERE r.id=?'); $s->execute([$id]); $r = $s->fetch();
    // Kost yang belum tayang hanya bisa dipratinjau pemiliknya dan admin.
    $canPreview = $r && $me && ($me['role'] === 'admin' || ($me['role'] === 'owner' && (int)$r['owner_id'] === (int)$me['id']));
    if (!$r || ($r['status'] !== 'active' && !$canPreview)) { echo '<section class="panel"><h1>Properti tidak ditemukan</h1><p class="muted">Kost ini tidak tersedia atau belum tayang.</p><a class="btn" href="index_muhamadadrian.php">Kembali ke pencarian</a></section>'; }
    else {
        $p = $pdo->prepare('SELECT * FROM room_photos WHERE room_id=? ORDER BY id'); $p->execute([$id]); $photos = $p->fetchAll();
        $q = $pdo->prepare('SELECT AVG(rating) avg_rating,COUNT(*) total FROM v_rating WHERE room_id=?'); $q->execute([$id]); $rating = $q->fetch();
        $reviewStmt = $pdo->prepare("SELECT rv.reviewer_name,rv.rating,rv.review_text,rv.created_at FROM reviews rv JOIN rentals rt ON rt.id=rv.rental_id WHERE rt.room_id=? AND rv.status='published' ORDER BY rv.created_at DESC LIMIT 3");
        $reviewStmt->execute([$id]); $roomReviews = $reviewStmt->fetchAll();
        [$facs, $facOther] = split_facilities($r['facilities']); $allFacs = array_filter(array_merge($facs, $facOther !== '' ? array_map('trim', explode(',', $facOther)) : [])); ?>
<?php if ($r['status'] !== 'active'): ?><div class="notice"><b>Pratinjau.</b> Kost ini belum tayang (<?=e(ROOM_STATUS[$r['status']][0] ?? $r['status'])?>). Hanya Anda yang bisa melihat halaman ini.<?php if ($me['role'] === 'owner'): ?> <a href="?page=owner_edit&id=<?=$id?>">Edit kost</a><?php endif; ?></div><?php endif; ?>
<a class="backlink" href="index_muhamadadrian.php">← Kembali ke pencarian</a>
<section class="detailhero"><div class="cover"><img src="<?=photo_url($photos[0]['photo_path'] ?? $r['photo'])?>" alt="Foto utama <?=e($r['name'])?>"></div><div class="detailheading"><span class="tag"><?=e($r['gender'])?></span><h1><?=e($r['headline'] ?: $r['name'])?></h1><p><?=e($r['name'])?> · <?=e($r['address'])?></p><div class="price"><?=rupiah((int)$r['price'])?><small>/bulan</small></div><p class="muted">⭐ <?=$rating['total'] ? number_format((float)$rating['avg_rating'], 1) . ' · ' . $rating['total'] . ' ulasan' : 'Belum ada ulasan'?></p></div></section>
<section class="panel"><?php if ($photos): ?><h2>Galeri properti</h2><div class="gallery"><?php foreach ($photos as $ph): ?><figure><img src="<?=photo_url($ph['photo_path'])?>" alt="<?=e(PHOTO_CATEGORIES[$ph['category']] ?? 'Foto properti')?>"><figcaption><?=e(PHOTO_CATEGORIES[$ph['category']] ?? 'Lainnya')?><?=!empty($ph['description']) ? ' · ' . e($ph['description']) : ''?></figcaption></figure><?php endforeach; ?></div><?php endif; ?>
<h2>Tentang kost ini</h2><p><?=nl2br(e($r['description']))?></p><?php if ($allFacs): ?><h3>Fasilitas</h3><p class="tags"><?php foreach ($allFacs as $f): ?><span class="tag"><?=e($f)?></span> <?php endforeach; ?></p><?php endif; ?>
<p><?=(int)$r['available_rooms'] > 0 ? (int)$r['available_rooms'] . ' kamar tersedia' : 'Kamar sedang penuh'?></p></section>
<section class="panel" id="ulasan"><div class="sectionhead"><div><span class="eyebrow">PENGALAMAN PENGHUNI</span><h2>Review &amp; Ulasan</h2></div><a class="btn small" href="?page=reviews">Lihat semua ulasan</a></div>
<?php if (!$roomReviews): ?><p class="muted">Belum ada ulasan untuk kost ini.</p><?php else: foreach ($roomReviews as $rv): ?><article class="review"><b><?=e($rv['reviewer_name'])?></b><p>⭐ <?= (int)$rv['rating'] ?>/5</p><p><?=nl2br(e($rv['review_text']))?></p></article><?php endforeach; endif; ?></section>
<?php view_komentar($pdo, $me, $id); ?>
<?php if ($r['status'] === 'active'): ?>
<section class="panel"><h2>Jadwalkan survei</h2><p class="muted"><?=($me && $me['role'] === 'tenant') ? 'Pengajuan akan tersimpan di Dashboard Penyewa.' : 'Gratis dan tidak perlu membuat akun. Masuk sebagai penyewa agar pengajuan tersimpan di riwayat akun.'?></p>
<form method="post" class="formgrid"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="survey"><input type="hidden" name="room_id" value="<?=$id?>"><label>Nama<input name="name" value="<?=e(($me && $me['role'] === 'tenant') ? $me['name'] : '')?>" required></label><label>Nomor WhatsApp<input name="phone" value="<?=e(($me && $me['role'] === 'tenant') ? $me['phone'] : '')?>" required minlength="8"></label><label>Tanggal survei<input type="date" name="survey_date" min="<?=date('Y-m-d')?>" required></label><button class="btn">Kirim permintaan survei</button></form></section>
<?php endif; ?>
<?php }

} elseif ($page === 'admin') {
    $rooms = $pdo->query('SELECT r.*,u.name owner_name FROM rooms r LEFT JOIN users u ON u.id=r.owner_id ORDER BY r.created_at DESC')->fetchAll();
    $sur = $pdo->query('SELECT sr.*,r.name room_name FROM survey_requests sr JOIN rooms r ON r.id=sr.room_id ORDER BY sr.created_at DESC')->fetchAll();
    $rent = $pdo->query('SELECT * FROM rentals ORDER BY created_at DESC')->fetchAll();
    $rev = $pdo->query('SELECT * FROM reviews ORDER BY created_at DESC')->fetchAll();
    $roomOpts = ['pending' => 'Menunggu', 'active' => 'Aktifkan', 'rejected' => 'Tolak'];
    $surOpts = ['new' => 'Baru', 'contacted' => 'Dihubungi', 'visited' => 'Sudah survei', 'rented' => 'Berhasil menyewa', 'cancelled' => 'Batal'];
    $revOpts = ['pending' => 'Menunggu', 'published' => 'Terbitkan', 'hidden' => 'Sembunyikan']; ?>
<section class="pageintro"><h1>Dashboard Admin</h1><p>Periksa properti, pantau permintaan survei, dan catat transaksi.</p></section>
<?php view_admin_reset($pdo); ?>
<section class="stats"><div><small>Properti</small><b><?=count($rooms)?></b></div><div><small>Permintaan survei</small><b><?=count($sur)?></b></div><div><small>Transaksi berhasil</small><b><?=count($rent)?></b></div></section>
<section class="panel"><h2>Verifikasi properti</h2>
<?php foreach ($rooms as $v): $pp = $pdo->prepare('SELECT photo_path FROM room_photos WHERE room_id=? ORDER BY id LIMIT 1'); $pp->execute([$v['id']]); $cover = $pp->fetchColumn(); ?>
<div class="adminroom"><img src="<?=photo_url($cover ?: $v['photo'])?>" alt=""><div class="grow"><b><?=e($v['headline'] ?: $v['name'])?></b><p><?=e($v['name'])?> · <?=e($v['owner_name'] ?? 'Pemilik')?></p><small><?=e($v['address'])?> · <?=room_badge($v['status'])?></small><p><a href="?page=room&id=<?=$v['id']?>">Lihat detail</a></p></div>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="room_status"><input type="hidden" name="room_id" value="<?=$v['id']?>"><select name="status" aria-label="Status properti"><?=options_html($roomOpts, $v['status'])?></select><button class="btn small">Simpan</button></form></div><?php endforeach; ?></section>
<section class="panel"><h2>Permintaan survei</h2>
<?php foreach ($sur as $v): ?><div class="manageitem"><div><b><?=e($v['name'])?> · <?=e($v['room_name'])?></b><p><?=e($v['phone'])?> · <?=e(date_id($v['survey_date']))?> · <?=survey_badge($v['status'])?><?php if (!empty($v['owner_confirmed']) && $v['status'] !== 'rented'): ?> <?=badge('Pemilik konfirmasi menyewa', 'ok')?><?php endif; ?></p></div>
<form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="admin_status"><input type="hidden" name="survey_id" value="<?=$v['id']?>"><select name="status" aria-label="Status survei"><?=options_html($surOpts, $v['status'])?></select><button class="btn small">Simpan</button></form></div><?php endforeach; ?></section>
<section class="panel"><h2>Biaya layanan · Rp100.000/transaksi</h2>
<?php foreach ($rent as $v): ?><div class="manageitem"><span>Rental #<?=$v['id']?> · <?=e($v['tenant_name'])?> · <?=e(PAYMENT_STATUS[$v['payment_status']] ?? $v['payment_status'])?></span><?php if ($v['payment_status'] === 'unpaid'): ?><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="fee_paid"><input type="hidden" name="rental_id" value="<?=$v['id']?>"><button class="btn small">Tandai dibayar</button></form><?php endif; ?></div><?php endforeach; ?></section>
<section class="panel"><h2>Moderasi ulasan</h2>
<?php foreach ($rev as $v): ?><div class="manageitem"><span>⭐ <?=$v['rating']?> · <?=e($v['reviewer_name'])?> — <?=e($v['review_text'])?> (<?=e(REVIEW_STATUS[$v['status']] ?? $v['status'])?>)</span><form method="post"><input type="hidden" name="csrf" value="<?=e(csrf())?>"><input type="hidden" name="action" value="review_status"><input type="hidden" name="review_id" value="<?=$v['id']?>"><select name="status" aria-label="Status ulasan"><?=options_html($revOpts, $v['status'])?></select><button class="btn small">Simpan</button></form></div><?php endforeach; ?></section>

<?php } elseif ($page === 'reviews') { $komen = daftar_komentar($pdo);
    $rows = $pdo->query("SELECT rv.*,r.name room_name FROM reviews rv JOIN rentals rt ON rt.id=rv.rental_id JOIN rooms r ON r.id=rt.room_id WHERE rv.status='published' ORDER BY rv.created_at DESC")->fetchAll(); ?>
<section class="pageintro"><span class="eyebrow">CERITA PENGHUNI</span><h1>Ulasan penyewa</h1></section>
<section class="panel"><?php if (!$rows): ?><p class="muted">Belum ada ulasan yang terbit.</p><?php endif; ?><?php foreach ($rows as $v): ?><div class="review"><b><?=e($v['room_name'])?></b><p>⭐ <?=$v['rating']?>/5 · <?=e($v['reviewer_name'])?></p><?=e($v['review_text'])?></div><?php endforeach; ?></section>
<section class="panel"><h2>Komentar pengguna</h2><?php tampil_komentar($komen, $me, true); ?></section>

<?php } else {
    $q = trim($_GET['q'] ?? '');
    $max = (int)($_GET['max'] ?? 0);
    $gender = $_GET['gender'] ?? '';
    $sort = $_GET['sort'] ?? 'baru';
    $kosong = !empty($_GET['kosong']);
    $sorts = ['baru' => ['Terbaru', 'r.created_at DESC'], 'murah' => ['Termurah', 'r.price ASC'],
              'mahal' => ['Termahal', 'r.price DESC'], 'rating' => ['Rating tertinggi', 'rating DESC']];
    if (!isset($sorts[$sort])) $sort = 'baru';

    $sql = "SELECT r.*,(SELECT ROUND(AVG(rating),1) FROM v_rating v WHERE v.room_id=r.id) rating,
            (SELECT photo_path FROM room_photos rp WHERE rp.room_id=r.id ORDER BY rp.id LIMIT 1) cover
            FROM rooms r WHERE r.status='active'";
    $args = [];
    if ($max > 0) { $sql .= ' AND r.price<=?'; $args[] = $max; }
    if ($q !== '') { $sql .= ' AND (r.name LIKE ? OR r.headline LIKE ? OR r.address LIKE ?)'; array_push($args, "%$q%", "%$q%", "%$q%"); }
    if (in_array($gender, ['Putra', 'Putri', 'Campur'], true)) { $sql .= ' AND r.gender=?'; $args[] = $gender; }
    if ($kosong) $sql .= ' AND r.available_rooms>0';
    $s = $pdo->prepare($sql . ' ORDER BY (r.available_rooms>0) DESC, ' . $sorts[$sort][1]);
    $s->execute($args); $rows = $s->fetchAll();

    $totalKamar = array_sum(array_column($rows, 'available_rooms'));
    $termurah = $rows ? min(array_column($rows, 'price')) : 0;
    $link = fn(string $g) => '?' . http_build_query(['q' => $q, 'max' => $max ?: '', 'sort' => $sort, 'kosong' => $kosong ? 1 : '', 'gender' => $g]); ?>
<section class="hero">
  <div class="hero-copy"><span class="eyebrow">KOSTKU · KEBON JERUK</span>
    <h1>Cari kost tanpa ribet, survei tanpa antre.</h1>
    <p>Lihat foto, bandingkan harga, lalu jadwalkan survei dalam satu tempat.</p></div>
  <div class="herostats">
    <div><b><?=count($rows)?></b><span>kost ditemukan</span></div>
    <div><b><?=(int)$totalKamar?></b><span>kamar kosong</span></div>
    <div><b><?=$termurah ? rupiah((int)$termurah) : '-'?></b><span>harga mulai</span></div>
  </div>
  <form class="search" method="get">
    <input type="hidden" name="gender" value="<?=e($gender)?>">
    <input name="q" value="<?=e($q)?>" placeholder="Nama kost atau lokasi" aria-label="Cari kost">
    <input type="number" name="max" value="<?=$max ?: ''?>" min="0" placeholder="Harga maksimal" aria-label="Harga maksimal">
    <select name="sort" aria-label="Urutkan"><?php foreach ($sorts as $k => $v): ?><option value="<?=$k?>" <?=$sort === $k ? 'selected' : ''?>><?=$v[0]?></option><?php endforeach; ?></select>
    <label class="check"><input type="checkbox" name="kosong" value="1" <?=$kosong ? 'checked' : ''?>> Masih kosong</label>
    <button class="btn">Cari</button>
  </form>
</section>
<div class="tabs filters">
<?php foreach (['' => 'Semua', 'Putra' => 'Putra', 'Putri' => 'Putri', 'Campur' => 'Campur'] as $g => $label): ?><a class="tab <?=$gender === $g ? 'on' : ''?>" href="<?=e($link($g))?>"><?=$label?></a><?php endforeach; ?>
</div>
<div class="cards">
<?php foreach ($rows as $r): $sisa = (int)$r['available_rooms']; ?>
  <article class="card">
    <a class="cardimage" href="?page=room&id=<?=$r['id']?>"><img src="<?=photo_url($r['cover'] ?: $r['photo'])?>" alt="Foto <?=e($r['name'])?>" loading="lazy"><span><?=e($r['gender'])?></span></a>
    <div class="cardbody">
      <span class="badge <?=$sisa ? 'badge-ok' : 'badge-bad'?>"><?=$sisa ? "Sisa $sisa kamar" : 'Penuh'?></span>
      <h3><?=e($r['headline'] ?: $r['name'])?></h3>
      <p class="muted"><?=e($r['name'])?> · <?=e($r['address'])?></p>
      <div class="cardbottom"><strong><?=rupiah((int)$r['price'])?><small>/bulan</small></strong><span>⭐ <?=$r['rating'] ? e($r['rating']) : 'Baru'?></span></div>
      <a class="btn full" href="?page=room&id=<?=$r['id']?>">Lihat detail</a>
    </div>
  </article>
<?php endforeach; ?>
</div>
<?php if (!$rows): ?><div class="empty"><h3>Belum ada kost yang cocok</h3><p>Coba ubah filter pencarian.</p><a class="btn" href="index_muhamadadrian.php">Reset filter</a></div><?php endif; ?>
<?php }
foot();
