<?php
// Semua aksi (POST) khusus pemilik kost. Dipanggil dari index_muhamadadrian.php setelah CSRF diverifikasi.
if (!defined('KOSTKU')) { http_response_code(403); exit; }

const OWNER_ACTIONS = [
    'add_room', 'update_room', 'adjust_rooms', 'resubmit_room', 'delete_room',
    'add_room_photos', 'replace_room_photo', 'delete_room_photo', 'set_cover_photo', 'update_photo_meta',
    'owner_confirm_rent',
];

function owner_fail_message(Throwable $e): string {
    return $e instanceof RuntimeException ? $e->getMessage() : 'Terjadi kesalahan saat menyimpan. Coba lagi beberapa saat.';
}

function handle_owner_post(PDO $pdo, ?array $me, string $action): void {
    require_role('owner');
    $ownerId = (int)$me['id'];
    $roomId = (int)($_POST['room_id'] ?? 0);
    $back = '?page=owner';

    // Aksi yang menyangkut satu kost: pastikan kost itu milik pemilik yang sedang masuk.
    $room = null;
    if ($action !== 'add_room' && $action !== 'owner_confirm_rent') {
        $room = get_owner_room($pdo, $roomId, $ownerId);
        if (!$room) { flash('Kost tidak ditemukan atau bukan milik Anda.', 'err'); go($back); }
    }

    switch ($action) {
        case 'add_room':
            [$d, $errs] = validate_room($_POST, true);
            if ($errs) { $_SESSION['old'] = $_POST; flash('Kost belum bisa disimpan. Periksa poin berikut:', 'err', $errs); go('?page=owner_add'); }
            try {
                $pdo->beginTransaction();
                $pdo->prepare("INSERT INTO rooms(owner_id,name,headline,address,area,gender,price,available_rooms,facilities,description,status) VALUES(?,?,?,?,?,?,?,?,?,?,'pending')")
                    ->execute([$ownerId, $d['name'], $d['headline'], $d['address'], 'Kebon Jeruk', $d['gender'], $d['price'], $d['available_rooms'], $d['facilities'], $d['description']]);
                $newId = (int)$pdo->lastInsertId();
                $n = save_room_photos($pdo, $newId, $_FILES['photos'] ?? [], (string)($_POST['photo_category'] ?? 'other'), trim((string)($_POST['photo_description'] ?? '')));
                $pdo->commit();
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                $_SESSION['old'] = $_POST;
                flash('Kost belum bisa disimpan. ' . owner_fail_message($e), 'err');
                go('?page=owner_add');
            }
            flash('"' . $d['name'] . '" tersimpan. Admin akan memeriksanya sebelum tampil di pencarian.' . ($n === 0 ? ' Tambahkan foto lewat tombol Kelola foto agar kost lebih menarik.' : ''));
            go($back . '#kost-' . $newId);

        case 'update_room':
            [$d, $errs] = validate_room($_POST, false);
            if ($errs) { $_SESSION['old'] = $_POST; flash('Perubahan belum bisa disimpan. Periksa poin berikut:', 'err', $errs); go('?page=owner_edit&id=' . $roomId); }
            // Hanya perubahan nama, judul, alamat, atau deskripsi yang memicu pemeriksaan ulang admin.
            $keyChanged = $room['name'] !== $d['name'] || (string)($room['headline'] ?? '') !== $d['headline']
                || $room['address'] !== $d['address'] || (string)($room['description'] ?? '') !== $d['description'];
            $newStatus = $room['status'];
            if ($keyChanged && in_array($room['status'], ['active', 'rejected'], true)) $newStatus = 'pending';
            $pdo->prepare('UPDATE rooms SET name=?,headline=?,address=?,gender=?,price=?,available_rooms=?,facilities=?,description=?,status=? WHERE id=? AND owner_id=?')
                ->execute([$d['name'], $d['headline'], $d['address'], $d['gender'], $d['price'], $d['available_rooms'], $d['facilities'], $d['description'], $newStatus, $roomId, $ownerId]);
            if ($room['status'] === 'active' && $newStatus === 'pending') flash('Perubahan tersimpan. Karena info utama berubah, admin memeriksa ulang dan kost sementara tidak tampil di pencarian.');
            elseif ($room['status'] === 'rejected' && $newStatus === 'pending') flash('Perubahan tersimpan dan kost diajukan ulang ke admin.');
            else flash('Perubahan tersimpan.');
            go($back . '#kost-' . $roomId);

        case 'adjust_rooms':
            $delta = ((int)($_POST['delta'] ?? 0)) >= 1 ? 1 : -1;
            $n = max(0, min(999, (int)$room['available_rooms'] + $delta));
            $pdo->prepare('UPDATE rooms SET available_rooms=? WHERE id=? AND owner_id=?')->execute([$n, $roomId, $ownerId]);
            flash($n === 0 ? '"' . $room['name'] . '" ditandai penuh (0 kamar kosong).' : '"' . $room['name'] . '": ' . $n . ' kamar kosong.');
            go($back . '#kost-' . $roomId);

        case 'resubmit_room':
            $s = $pdo->prepare("UPDATE rooms SET status='pending' WHERE id=? AND owner_id=? AND status='rejected'");
            $s->execute([$roomId, $ownerId]);
            flash($s->rowCount() ? 'Kost diajukan ulang ke admin.' : 'Kost ini tidak perlu diajukan ulang.', $s->rowCount() ? 'ok' : 'err');
            go($back . '#kost-' . $roomId);

        case 'delete_room':
            $r = $pdo->prepare('SELECT COUNT(*) FROM rentals WHERE room_id=?'); $r->execute([$roomId]);
            if ((int)$r->fetchColumn() > 0) {
                flash('"' . $room['name'] . '" tidak bisa dihapus karena sudah punya riwayat sewa. Jika kamar penuh, kurangi kamar kosong sampai 0.', 'err');
                go($back . '#kost-' . $roomId);
            }
            $paths = $pdo->prepare('SELECT photo_path FROM room_photos WHERE room_id=?'); $paths->execute([$roomId]);
            $files = $paths->fetchAll(PDO::FETCH_COLUMN);
            try {
                $pdo->prepare('DELETE FROM rooms WHERE id=? AND owner_id=?')->execute([$roomId, $ownerId]);
            } catch (Throwable $e) {
                flash('Kost belum bisa dihapus. Coba lagi beberapa saat.', 'err'); go($back . '#kost-' . $roomId);
            }
            foreach ($files as $f) delete_upload($f);
            flash('"' . $room['name'] . '" sudah dihapus.');
            go($back);

        case 'add_room_photos':
            try {
                $n = save_room_photos($pdo, $roomId, $_FILES['photos'] ?? [], (string)($_POST['photo_category'] ?? 'other'), trim((string)($_POST['photo_description'] ?? '')));
                $n > 0 ? flash($n . ' foto ditambahkan.') : flash('Pilih minimal satu foto dulu.', 'err');
            } catch (Throwable $e) { flash('Foto belum bisa ditambahkan. ' . owner_fail_message($e), 'err'); }
            go('?page=owner_edit&id=' . $roomId . '#foto');

        case 'replace_room_photo':
            $pid = (int)($_POST['photo_id'] ?? 0);
            $q = $pdo->prepare('SELECT photo_path FROM room_photos WHERE id=? AND room_id=?'); $q->execute([$pid, $roomId]);
            $old = $q->fetchColumn();
            if (!$old || empty($_FILES['photo']['tmp_name'])) { flash('Foto tidak ditemukan atau file belum dipilih.', 'err'); go('?page=owner_edit&id=' . $roomId . '#foto'); }
            $f = $_FILES['photo'];
            try {
                $new = store_image_file($f['tmp_name'], (int)$f['size'], (int)$f['error']);
                try { $pdo->prepare('UPDATE room_photos SET photo_path=? WHERE id=?')->execute([$new, $pid]); }
                catch (Throwable $e) { delete_upload($new); throw $e; }
                delete_upload($old);
                flash('Foto diganti.');
            } catch (Throwable $e) { flash('Foto belum bisa diganti. ' . owner_fail_message($e), 'err'); }
            go('?page=owner_edit&id=' . $roomId . '#foto');

        case 'delete_room_photo':
            $pid = (int)($_POST['photo_id'] ?? 0);
            $q = $pdo->prepare('SELECT photo_path FROM room_photos WHERE id=? AND room_id=?'); $q->execute([$pid, $roomId]);
            $old = $q->fetchColumn();
            if ($old) {
                $pdo->prepare('DELETE FROM room_photos WHERE id=?')->execute([$pid]);
                delete_upload($old);
                flash('Foto dihapus.');
            } else flash('Foto tidak ditemukan.', 'err');
            go('?page=owner_edit&id=' . $roomId . '#foto');

        case 'set_cover_photo':
            // Foto utama = foto dengan id terkecil. Tukar isi foto terpilih dengan foto pertama.
            $pid = (int)($_POST['photo_id'] ?? 0);
            $first = (int)$pdo->query('SELECT MIN(id) FROM room_photos WHERE room_id=' . $roomId)->fetchColumn();
            $q = $pdo->prepare('SELECT * FROM room_photos WHERE id=? AND room_id=?'); $q->execute([$pid, $roomId]);
            $pick = $q->fetch();
            if (!$pick) { flash('Foto tidak ditemukan.', 'err'); go('?page=owner_edit&id=' . $roomId . '#foto'); }
            if ($pid === $first) { flash('Foto itu sudah menjadi foto utama.'); go('?page=owner_edit&id=' . $roomId . '#foto'); }
            $q = $pdo->prepare('SELECT * FROM room_photos WHERE id=?'); $q->execute([$first]);
            $cur = $q->fetch();
            try {
                $pdo->beginTransaction();
                $u = $pdo->prepare('UPDATE room_photos SET photo_path=?,category=?,description=? WHERE id=?');
                $u->execute([$pick['photo_path'], $pick['category'], $pick['description'], $first]);
                $u->execute([$cur['photo_path'], $cur['category'], $cur['description'], $pid]);
                $pdo->commit();
                flash('Foto utama diganti.');
            } catch (Throwable $e) { if ($pdo->inTransaction()) $pdo->rollBack(); flash('Foto utama belum bisa diganti. Coba lagi.', 'err'); }
            go('?page=owner_edit&id=' . $roomId . '#foto');

        case 'update_photo_meta':
            $pid = (int)($_POST['photo_id'] ?? 0);
            $cat = (string)($_POST['photo_category'] ?? 'other'); if (!isset(PHOTO_CATEGORIES[$cat])) $cat = 'other';
            $s = $pdo->prepare('UPDATE room_photos SET category=?,description=? WHERE id=? AND room_id=?');
            $s->execute([$cat, mb_substr(trim((string)($_POST['photo_description'] ?? '')), 0, 180), $pid, $roomId]);
            flash('Keterangan foto disimpan.');
            go('?page=owner_edit&id=' . $roomId . '#foto');

        case 'owner_confirm_rent':
            $sid = (int)($_POST['survey_id'] ?? 0);
            $s = $pdo->prepare("UPDATE survey_requests sr JOIN rooms r ON r.id=sr.room_id SET sr.owner_confirmed=1 WHERE sr.id=? AND r.owner_id=? AND sr.status IN ('contacted','visited')");
            $s->execute([$sid, $ownerId]);
            flash($s->rowCount() ? 'Terima kasih. Konfirmasi Anda diteruskan ke tim KostKu untuk dicatat.' : 'Survei ini belum bisa dikonfirmasi atau sudah dikonfirmasi.', $s->rowCount() ? 'ok' : 'err');
            go('?page=owner_survey');
    }
}
