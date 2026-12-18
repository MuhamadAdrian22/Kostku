<?php
// Tampilan khusus pemilik kost: ringkasan, daftar kost, form tambah/ubah, kelola foto, jadwal survei.
if (!defined('KOSTKU')) { http_response_code(403); exit; }

function csrf_fields(string $action, array $extra = []): string {
    $h = '<input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($extra as $k => $v) $h .= '<input type="hidden" name="' . e($k) . '" value="' . e((string)$v) . '">';
    return $h;
}

function owner_nav(string $active, int $upcoming = 0): void { ?>
<nav class="ownernav" aria-label="Menu pemilik">
  <a href="?page=owner" <?=$active === 'owner' ? 'class="on" aria-current="page"' : ''?>>Kost saya</a>
  <a href="?page=owner_survey" <?=$active === 'owner_survey' ? 'class="on" aria-current="page"' : ''?>>Jadwal survei<?php if ($upcoming > 0): ?> <span class="pill"><?=$upcoming?></span><?php endif; ?></a>
  <a href="?page=owner_add" class="addlink <?=$active === 'owner_add' ? 'on' : ''?>" <?=$active === 'owner_add' ? 'aria-current="page"' : ''?>>+ Tambah kost</a>
</nav>
<?php }

// ───────────────────────── Kost saya ─────────────────────────
function view_owner_home(PDO $pdo, array $me): void {
    $ownerId = (int)$me['id'];
    $s = $pdo->prepare("SELECT r.*,
        (SELECT photo_path FROM room_photos p WHERE p.room_id=r.id ORDER BY p.id LIMIT 1) cover,
        (SELECT COUNT(*) FROM room_photos p WHERE p.room_id=r.id) photo_count,
        (SELECT COUNT(*) FROM survey_requests sr WHERE sr.room_id=r.id AND sr.status IN ('new','contacted') AND sr.survey_date>=?) survey_count,
        (SELECT COUNT(*) FROM survey_requests sr WHERE sr.room_id=r.id) survey_total
        FROM rooms r WHERE r.owner_id=? ORDER BY r.created_at DESC");
    $s->execute([date('Y-m-d'), $ownerId]);
    $rooms = $s->fetchAll();
    $upcoming = owner_upcoming_surveys($pdo, $ownerId);
    $totalEmpty = 0; $pending = 0; $todo = [];
    foreach ($rooms as $r) {
        if ($r['status'] === 'active') $totalEmpty += (int)$r['available_rooms'];
        if ($r['status'] === 'pending') $pending++;
        if ($r['status'] === 'rejected') $todo[] = ['tone' => 'bad', 'text' => '"' . $r['name'] . '" ditolak admin. Perbaiki datanya lalu ajukan ulang.', 'url' => '?page=owner_edit&id=' . $r['id'], 'cta' => 'Perbaiki'];
        if ((int)$r['photo_count'] === 0) $todo[] = ['tone' => 'wait', 'text' => '"' . $r['name'] . '" belum punya foto. Tambahkan foto agar calon penyewa tertarik.', 'url' => '?page=owner_edit&id=' . $r['id'] . '#foto', 'cta' => 'Tambah foto'];
    }
    if ($upcoming > 0) $todo[] = ['tone' => 'info', 'text' => $upcoming . ' survei akan datang di kost Anda.', 'url' => '?page=owner_survey', 'cta' => 'Lihat jadwal'];
    $first = explode(' ', trim($me['name']))[0] ?: 'Pemilik';
    ?>
<div class="oa">
  <header class="ownerhead">
    <div><h1>Halo, <?=e($first)?></h1><p>Atur kost, kamar kosong, dan foto dari satu tempat.</p></div>
    <a class="btn" href="?page=owner_add">+ Tambah kost</a>
  </header>
  <?php owner_nav('owner', $upcoming); ?>

  <?php if ($rooms): ?>
  <section class="ostats" aria-label="Ringkasan">
    <div><b><?=count($rooms)?></b><span>Kost terdaftar</span></div>
    <div><b><?=$totalEmpty?></b><span>Kamar kosong (kost tayang)</span></div>
    <div><b><?=$upcoming?></b><span>Survei akan datang</span></div>
    <div><b><?=$pending?></b><span>Menunggu verifikasi</span></div>
  </section>

  <?php if ($todo): ?>
  <section class="todo" aria-label="Perlu perhatian">
    <h2>Perlu perhatian</h2>
    <ul>
      <?php foreach ($todo as $t): ?>
      <li class="todo-<?=e($t['tone'])?>"><span><?=e($t['text'])?></span><a class="btn ghost small" href="<?=e($t['url'])?>"><?=e($t['cta'])?></a></li>
      <?php endforeach; ?>
    </ul>
  </section>
  <?php endif; ?>

  <h2 class="osection">Kost saya <span class="count"><?=count($rooms)?></span></h2>
  <?php foreach ($rooms as $r):
      $id = (int)$r['id']; $empty = (int)$r['available_rooms'];
      $delSurveys = (int)$r['survey_total']; ?>
  <article class="prop" id="kost-<?=$id?>">
    <a class="prop-img" href="?page=owner_edit&id=<?=$id?>" aria-label="Edit <?=e($r['name'])?>"><img src="<?=photo_url($r['cover'] ?: $r['photo'])?>" alt=""></a>
    <div class="prop-main">
      <div class="prop-title"><h3><?=e($r['name'])?></h3><?=room_badge($r['status'])?></div>
      <p class="muted"><?=e($r['headline'] ?: 'Belum ada judul promosi')?></p>
      <p class="prop-meta"><b><?=rupiah((int)$r['price'])?></b>/bulan · <?=e($r['gender'])?> · <?=(int)$r['photo_count']?> foto</p>
      <div class="rooms" role="group" aria-label="Kamar kosong di <?=e($r['name'])?>">
        <span class="rooms-label">Kamar kosong</span>
        <form method="post" class="stepperform">
          <?=csrf_fields('adjust_rooms', ['room_id' => $id])?>
          <div class="stepper">
            <button name="delta" value="-1" aria-label="Kurangi kamar kosong" <?=$empty <= 0 ? 'disabled' : ''?>>−</button>
            <output><?=$empty?></output>
            <button name="delta" value="1" aria-label="Tambah kamar kosong">+</button>
          </div>
        </form>
        <?php if ($empty === 0): ?><?=badge('Penuh', 'bad')?><?php endif; ?>
      </div>
      <?php if ($r['status'] === 'pending'): ?><p class="prop-hint">Sedang diperiksa admin. Kost belum tampil di pencarian.</p>
      <?php elseif ($r['status'] === 'rejected'): ?><p class="prop-hint prop-hint-bad">Ditolak admin. Perbaiki data atau foto, lalu ajukan ulang.</p><?php endif; ?>
    </div>
    <div class="prop-actions">
      <?php if ($r['status'] === 'rejected'): ?>
      <form method="post"><?=csrf_fields('resubmit_room', ['room_id' => $id])?><button class="btn">Ajukan ulang</button></form>
      <?php endif; ?>
      <a class="btn <?=$r['status'] === 'rejected' ? 'ghost' : ''?>" href="?page=owner_edit&id=<?=$id?>">Edit kost</a>
      <a class="btn ghost" href="?page=owner_edit&id=<?=$id?>#foto">Kelola foto</a>
      <a class="btn ghost" href="?page=owner_survey&room=<?=$id?>">Survei<?=(int)$r['survey_count'] ? ' (' . (int)$r['survey_count'] . ')' : ''?></a>
      <a class="btn ghost" href="?page=room&id=<?=$id?>"><?=$r['status'] === 'active' ? 'Lihat halaman' : 'Pratinjau'?></a>
      <details class="more">
        <summary>Lainnya</summary>
        <form method="post" data-confirm="Hapus &quot;<?=e($r['name'])?>&quot;? Kost, semua foto<?=$delSurveys ? ', dan ' . $delSurveys . ' jadwal survei' : ''?> akan terhapus permanen." data-confirm-ok="Ya, hapus kost">
          <?=csrf_fields('delete_room', ['room_id' => $id])?>
          <button class="btn danger small">Hapus kost</button>
        </form>
      </details>
    </div>
  </article>
  <?php endforeach; ?>

  <?php else: ?>
  <section class="empty bigempty">
    <h2>Belum ada kost</h2>
    <p>Tambahkan kost pertama Anda. Isi data dasar dulu, foto bisa menyusul. Setelah disimpan, admin memeriksa sebelum kost tampil di pencarian.</p>
    <a class="btn" href="?page=owner_add">+ Tambah kost pertama</a>
  </section>
  <?php endif; ?>
</div>
<?php }

// ───────────────────────── Formulir kost (tambah & ubah) ─────────────────────────
function render_room_fields(array $v): void {
    $count = mb_strlen($v['headline']); ?>
  <section class="panel">
    <h2>Info kost</h2>
    <div class="field"><label for="f-name">Nama kost</label>
      <input id="f-name" name="name" value="<?=e($v['name'])?>" required maxlength="160" autocomplete="off" placeholder="Contoh: Kost Melati">
    </div>
    <div class="field"><label for="f-headline">Judul promosi</label>
      <input id="f-headline" name="headline" value="<?=e($v['headline'])?>" required minlength="8" maxlength="100" data-counter="#c-headline" aria-describedby="h-headline c-headline" placeholder="Contoh: Kost nyaman dekat stasiun, ada AC dan Wi-Fi">
      <div class="hintrow"><span class="hint" id="h-headline">Kalimat singkat yang tampil di daftar pencarian.</span><span class="counter" id="c-headline"><?=$count?>/100</span></div>
    </div>
    <div class="field"><label for="f-address">Alamat lengkap</label>
      <input id="f-address" name="address" value="<?=e($v['address'])?>" required maxlength="255" placeholder="Jalan, nomor, RT/RW, kelurahan">
    </div>
    <div class="field"><span class="label" id="l-gender">Kost untuk</span>
      <div class="seg" role="radiogroup" aria-labelledby="l-gender">
        <?php foreach (['Campur' => 'Campur', 'Putra' => 'Putra', 'Putri' => 'Putri'] as $g => $label): ?>
        <label><input type="radio" name="gender" value="<?=$g?>" <?=$v['gender'] === $g ? 'checked' : ''?>><span><?=$label?></span></label>
        <?php endforeach; ?>
      </div>
    </div>
  </section>

  <section class="panel">
    <h2>Harga dan kamar</h2>
    <div class="twocol">
      <div class="field"><label for="f-price">Harga per bulan</label>
        <div class="moneyfield"><span aria-hidden="true">Rp</span><input id="f-price" name="price" value="<?=e($v['price'])?>" required inputmode="numeric" autocomplete="off" data-money placeholder="1.500.000" aria-describedby="h-price"></div>
        <span class="hint" id="h-price">Ketik angkanya saja, titik ditambahkan otomatis.</span>
      </div>
      <div class="field"><label for="f-rooms">Kamar kosong sekarang</label>
        <input id="f-rooms" type="number" name="available_rooms" value="<?=e($v['available_rooms'])?>" min="0" max="999" required inputmode="numeric" aria-describedby="h-rooms">
        <span class="hint" id="h-rooms">Isi 0 jika semua kamar terisi.</span>
      </div>
    </div>
  </section>

  <section class="panel">
    <h2>Fasilitas</h2>
    <p class="hint">Centang yang tersedia di kost Anda.</p>
    <div class="chips" role="group" aria-label="Fasilitas">
      <?php foreach (FACILITY_OPTIONS as $f): ?>
      <label class="chip"><input type="checkbox" name="fac[]" value="<?=e($f)?>" <?=in_array($f, $v['fac'], true) ? 'checked' : ''?>><span><?=e($f)?></span></label>
      <?php endforeach; ?>
    </div>
    <div class="field"><label for="f-other">Fasilitas lain <span class="opt">(opsional)</span></label>
      <input id="f-other" name="fac_other" value="<?=e($v['fac_other'])?>" maxlength="200" placeholder="Pisahkan dengan koma, mis. Kulkas, Mesin cuci">
    </div>
  </section>

  <section class="panel">
    <h2>Deskripsi <span class="opt">(opsional)</span></h2>
    <div class="field">
      <label class="sr" for="f-desc">Deskripsi kost</label>
      <textarea id="f-desc" name="description" rows="5" placeholder="Ceritakan lingkungan sekitar, aturan kost, jam malam, dan hal lain yang perlu calon penyewa tahu."><?=e($v['description'])?></textarea>
    </div>
  </section>
<?php }

function render_photo_picker(string $id = 'photos'): void { ?>
  <div class="uploadbox">
    <div class="field"><label for="<?=$id?>">Pilih foto <span class="opt">(boleh lebih dari satu)</span></label>
      <input id="<?=$id?>" type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple data-preview="#<?=$id?>-preview">
      <span class="hint">JPG, PNG, atau WebP. Maksimal 5 MB per foto, <?=MAX_PHOTOS_PER_ROOM?> foto per kost. Foto pertama jadi foto utama.</span>
    </div>
    <div class="previews" id="<?=$id?>-preview" aria-live="polite"></div>
    <div class="twocol">
      <div class="field"><label for="<?=$id?>-cat">Kategori foto yang dipilih</label>
        <select id="<?=$id?>-cat" name="photo_category"><?=options_html(PHOTO_CATEGORIES, 'front')?></select>
      </div>
      <div class="field"><label for="<?=$id?>-desc">Keterangan <span class="opt">(opsional)</span></label>
        <input id="<?=$id?>-desc" name="photo_description" maxlength="180" placeholder="Mis. Kamar tipe A, 3x4 m">
      </div>
    </div>
  </div>
<?php }

function view_owner_add(PDO $pdo, array $me): void {
    $old = $_SESSION['old'] ?? null; unset($_SESSION['old']);
    $v = room_form_values(null, $old);
    $upcoming = owner_upcoming_surveys($pdo, (int)$me['id']); ?>
<div class="oa">
  <header class="ownerhead"><div><h1>Tambah kost</h1><p>Isi data dasar dulu. Foto bisa ditambahkan sekarang atau nanti.</p></div></header>
  <?php owner_nav('owner_add', $upcoming); ?>
  <form method="post" enctype="multipart/form-data" class="oform js-busy" data-dirty-guard>
    <?=csrf_fields('add_room')?>
    <?php render_room_fields($v); ?>
    <section class="panel">
      <h2>Foto <span class="opt">(opsional)</span></h2>
      <?php render_photo_picker(); ?>
    </section>
    <div class="formbar">
      <p class="hint">Setelah disimpan, admin memeriksa kost Anda sebelum tampil di pencarian.</p>
      <div class="formbar-actions"><a class="btn ghost" href="?page=owner" data-no-guard>Batal</a><button class="btn">Simpan kost</button></div>
    </div>
  </form>
</div>
<?php }

function view_owner_edit(PDO $pdo, array $me, array $room): void {
    $id = (int)$room['id'];
    $old = $_SESSION['old'] ?? null; unset($_SESSION['old']);
    if ($old && (int)($old['room_id'] ?? 0) !== $id) $old = null;
    $v = room_form_values($room, $old);
    $ph = $pdo->prepare('SELECT * FROM room_photos WHERE room_id=? ORDER BY id'); $ph->execute([$id]);
    $photos = $ph->fetchAll();
    $sv = $pdo->prepare('SELECT COUNT(*) FROM survey_requests WHERE room_id=?'); $sv->execute([$id]);
    $surveys = (int)$sv->fetchColumn();
    $upcoming = owner_upcoming_surveys($pdo, (int)$me['id']);
    $firstId = $photos ? (int)$photos[0]['id'] : 0;
    $statusHint = ['active' => 'Kost ini tampil di pencarian.', 'pending' => 'Admin sedang memeriksa kost ini. Belum tampil di pencarian.', 'rejected' => 'Admin menolak kost ini. Perbaiki data atau foto, lalu simpan untuk mengajukan ulang.'][$room['status']] ?? ''; ?>
<div class="oa">
  <a class="backlink" href="?page=owner">← Kembali ke Kost saya</a>
  <header class="ownerhead">
    <div><h1><?=e($room['name'])?></h1><p><?=room_badge($room['status'])?> <span class="muted"><?=e($statusHint)?></span></p></div>
    <a class="btn ghost" href="?page=room&id=<?=$id?>"><?=$room['status'] === 'active' ? 'Lihat halaman' : 'Pratinjau'?></a>
  </header>
  <nav class="ownernav" aria-label="Bagian halaman">
    <a href="#info">Info kost</a><a href="#foto">Foto (<?=count($photos)?>)</a><a href="#hapus">Hapus kost</a>
  </nav>

  <form method="post" class="oform js-busy" id="info" data-dirty-guard>
    <?=csrf_fields('update_room', ['room_id' => $id])?>
    <?php render_room_fields($v); ?>
    <div class="formbar">
      <p class="hint">Harga, fasilitas, dan kamar kosong langsung berlaku. Mengubah nama, judul, alamat, atau deskripsi membuat admin memeriksa ulang.</p>
      <div class="formbar-actions"><a class="btn ghost" href="?page=owner" data-no-guard>Kembali</a><button class="btn">Simpan perubahan</button></div>
    </div>
  </form>

  <section class="panel" id="foto">
    <div class="panelhead"><h2>Foto kost</h2><span class="muted"><?=count($photos)?> dari <?=MAX_PHOTOS_PER_ROOM?> foto</span></div>
    <p class="hint">Foto pertama menjadi foto utama di pencarian. Gunakan foto tampak depan yang terang.</p>
    <?php if (!$photos): ?>
    <div class="empty smallempty"><p>Belum ada foto. Tambahkan foto di bawah agar calon penyewa bisa melihat kost Anda.</p></div>
    <?php else: ?>
    <div class="photogrid">
      <?php foreach ($photos as $p): $pid = (int)$p['id']; ?>
      <figure class="pcard">
        <div class="pimg"><img src="<?=photo_url($p['photo_path'])?>" alt="<?=e(PHOTO_CATEGORIES[$p['category']] ?? 'Foto kost')?>"><?php if ($pid === $firstId): ?><span class="cover-tag">Foto utama</span><?php endif; ?></div>
        <figcaption><b><?=e(PHOTO_CATEGORIES[$p['category']] ?? 'Lainnya')?></b><?=$p['description'] ? '<span>' . e($p['description']) . '</span>' : ''?></figcaption>
        <div class="pactions">
          <?php if ($pid !== $firstId): ?>
          <form method="post"><?=csrf_fields('set_cover_photo', ['room_id' => $id, 'photo_id' => $pid])?><button class="btn ghost small">Jadikan foto utama</button></form>
          <?php endif; ?>
          <form method="post" enctype="multipart/form-data"><?=csrf_fields('replace_room_photo', ['room_id' => $id, 'photo_id' => $pid])?>
            <label class="btn ghost small filebtn">Ganti foto<input type="file" name="photo" accept="image/jpeg,image/png,image/webp" data-autosubmit></label>
          </form>
          <details class="more"><summary>Ubah keterangan</summary>
            <form method="post" class="metaform"><?=csrf_fields('update_photo_meta', ['room_id' => $id, 'photo_id' => $pid])?>
              <label class="sr" for="cat-<?=$pid?>">Kategori</label><select id="cat-<?=$pid?>" name="photo_category"><?=options_html(PHOTO_CATEGORIES, (string)$p['category'])?></select>
              <label class="sr" for="desc-<?=$pid?>">Keterangan</label><input id="desc-<?=$pid?>" name="photo_description" value="<?=e($p['description'])?>" maxlength="180" placeholder="Keterangan foto">
              <button class="btn small">Simpan</button>
            </form>
          </details>
          <form method="post" data-confirm="Hapus foto ini? Foto yang dihapus tidak bisa dikembalikan." data-confirm-ok="Ya, hapus foto"><?=csrf_fields('delete_room_photo', ['room_id' => $id, 'photo_id' => $pid])?><button class="btn danger small">Hapus</button></form>
        </div>
      </figure>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if (count($photos) < MAX_PHOTOS_PER_ROOM): ?>
    <form method="post" enctype="multipart/form-data" class="js-busy addphotos">
      <?=csrf_fields('add_room_photos', ['room_id' => $id])?>
      <h3>Tambah foto</h3>
      <?php render_photo_picker('addphotos'); ?>
      <button class="btn">Unggah foto</button>
    </form>
    <?php else: ?><p class="hint">Batas foto tercapai. Hapus satu foto untuk menambah yang baru.</p><?php endif; ?>
  </section>

  <section class="panel dangerzone" id="hapus">
    <h2>Hapus kost</h2>
    <p>Kost, semua foto<?=$surveys ? ', dan ' . $surveys . ' jadwal survei' : ''?> akan terhapus permanen dan tidak bisa dikembalikan.</p>
    <p class="hint">Kamar hanya penuh? Cukup ubah "Kamar kosong sekarang" menjadi 0. Kost tetap tampil dengan label Penuh.</p>
    <form method="post" data-confirm="Hapus &quot;<?=e($room['name'])?>&quot;? Kost, semua foto<?=$surveys ? ', dan ' . $surveys . ' jadwal survei' : ''?> akan terhapus permanen." data-confirm-ok="Ya, hapus kost">
      <?=csrf_fields('delete_room', ['room_id' => $id])?>
      <button class="btn danger">Hapus kost ini</button>
    </form>
  </section>
</div>
<?php }

// ───────────────────────── Jadwal survei ─────────────────────────
function view_owner_survey(PDO $pdo, array $me): void {
    $ownerId = (int)$me['id'];
    $roomFilter = (int)($_GET['room'] ?? 0);
    $mine = $pdo->prepare('SELECT id,name FROM rooms WHERE owner_id=? ORDER BY name'); $mine->execute([$ownerId]);
    $myRooms = $mine->fetchAll(PDO::FETCH_KEY_PAIR);
    if ($roomFilter && !isset($myRooms[$roomFilter])) $roomFilter = 0;
    $sql = 'SELECT sr.*,r.name room_name FROM survey_requests sr JOIN rooms r ON r.id=sr.room_id WHERE r.owner_id=?';
    $args = [$ownerId];
    if ($roomFilter) { $sql .= ' AND r.id=?'; $args[] = $roomFilter; }
    $q = $pdo->prepare($sql . ' ORDER BY sr.survey_date ASC, sr.id ASC'); $q->execute($args);
    $all = $q->fetchAll();
    $groups = ['aktif' => ['Aktif', ['new', 'contacted', 'visited']], 'selesai' => ['Berhasil menyewa', ['rented']], 'batal' => ['Dibatalkan', ['cancelled']]];
    $tab = $_GET['tab'] ?? 'aktif'; if (!isset($groups[$tab])) $tab = 'aktif';
    $counts = [];
    foreach ($groups as $k => [$_, $sts]) $counts[$k] = count(array_filter($all, fn($r) => in_array($r['status'], $sts, true)));
    $rows = array_values(array_filter($all, fn($r) => in_array($r['status'], $groups[$tab][1], true)));
    if ($tab !== 'aktif') $rows = array_reverse($rows);
    $upcoming = owner_upcoming_surveys($pdo, $ownerId);
    $qs = fn(string $t) => '?page=owner_survey&tab=' . $t . ($roomFilter ? '&room=' . $roomFilter : ''); ?>
<div class="oa">
  <header class="ownerhead"><div><h1>Jadwal survei</h1><p>Calon penyewa yang mengajukan survei ke kost Anda. Status diperbarui oleh tim KostKu.</p></div></header>
  <?php owner_nav('owner_survey', $upcoming); ?>
  <nav class="tabs" aria-label="Filter status survei">
    <?php foreach ($groups as $k => [$label, $_]): ?>
    <a href="<?=e($qs($k))?>" class="tab <?=$tab === $k ? 'on' : ''?>" <?=$tab === $k ? 'aria-current="page"' : ''?>><?=e($label)?> <span class="pill"><?=$counts[$k]?></span></a>
    <?php endforeach; ?>
  </nav>
  <?php if ($roomFilter): ?><p class="filternote">Menampilkan survei untuk <b><?=e($myRooms[$roomFilter])?></b>. <a href="?page=owner_survey&tab=<?=e($tab)?>">Tampilkan semua kost</a></p><?php endif; ?>

  <?php if (!$rows): ?>
  <section class="empty"><h3><?=$tab === 'aktif' ? 'Belum ada survei aktif' : 'Belum ada data'?></h3>
    <p><?=$tab === 'aktif' ? 'Saat calon penyewa menjadwalkan survei, jadwalnya muncul di sini. Foto yang jelas dan harga yang tepat membantu menarik pengajuan.' : 'Survei dengan status ini akan muncul di sini.'?></p></section>
  <?php endif; ?>

  <?php foreach ($rows as $r): $d = days_from_today($r['survey_date']); ?>
  <article class="svy">
    <div class="datebox <?=$d < 0 && $tab === 'aktif' ? 'past' : ''?>"><b><?=date('j', strtotime($r['survey_date']))?></b><span><?=e(month_short_id($r['survey_date']))?></span></div>
    <div class="svy-main">
      <h3><?=e($r['name'])?></h3>
      <p><?=e($r['room_name'])?></p>
      <p class="muted"><?=e(date_id($r['survey_date']))?> · <?=e(relative_day($r['survey_date']))?></p>
    </div>
    <div class="svy-side">
      <?=survey_badge($r['status'])?>
      <?php if (in_array($r['status'], ['contacted', 'visited'], true)): ?>
        <?php if ($r['owner_confirmed']): ?><span class="muted small">Anda sudah konfirmasi. Menunggu dicatat tim KostKu.</span>
        <?php else: ?>
        <form method="post" data-confirm="Konfirmasi bahwa <?=e($r['name'])?> jadi menyewa di <?=e($r['room_name'])?>? Tim KostKu akan mencatatnya." data-confirm-ok="Ya, jadi menyewa">
          <?=csrf_fields('owner_confirm_rent', ['survey_id' => $r['id']])?><button class="btn ghost small">Konfirmasi jadi menyewa</button>
        </form>
        <?php endif; ?>
      <?php endif; ?>
    </div>
  </article>
  <?php endforeach; ?>
</div>
<?php }
