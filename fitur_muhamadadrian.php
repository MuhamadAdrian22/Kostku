<?php
// Fitur tambahan: lupa password, bantuan, komentar & ulasan
if (!defined('KOSTKU')) exit;

function handle_fitur_post(PDO $pdo, ?array $me, string $action): void {
    if ($action === 'forgot') {
        $s = $pdo->prepare('SELECT id FROM users WHERE email=?'); $s->execute([strtolower(trim($_POST['email'] ?? ''))]);
        if ($id = $s->fetchColumn()) $pdo->prepare('INSERT IGNORE INTO password_resets(user_id) VALUES(?)')->execute([$id]);
        flash('Jika email terdaftar, permintaan sudah diterima. Admin akan mengirim kode ke WhatsApp Anda.'); go('?page=reset');
    }
    if ($action === 'make_code') {
        require_role('admin'); $id = (int)($_POST['user_id'] ?? 0); $code = (string)random_int(10000000, 99999999);
        $pdo->prepare('UPDATE password_resets SET code_hash=?,expires_at=?,attempts=0 WHERE user_id=?')
            ->execute([password_hash($code, PASSWORD_DEFAULT), date('Y-m-d H:i:s', time() + 1800), $id]);
        flash('Kode reset: ' . $code . ' (berlaku 30 menit). Kirim ke WhatsApp pemilik akun.'); go('?page=admin');
    }
    if ($action === 'reset_password') {
        $pw = $_POST['password'] ?? '';
        $s = $pdo->prepare('SELECT p.* FROM password_resets p JOIN users u ON u.id=p.user_id WHERE u.email=?');
        $s->execute([strtolower(trim($_POST['email'] ?? ''))]); $r = $s->fetch();
        if (strlen($pw) < 10) { flash('Password baru minimal 10 karakter.', 'err'); go('?page=reset'); }
        if ($r && $r['code_hash'] && $r['attempts'] < 5 && $r['expires_at'] >= date('Y-m-d H:i:s')) {
            if (password_verify(trim($_POST['code'] ?? ''), $r['code_hash'])) {
                $pdo->prepare('UPDATE users SET password_hash=? WHERE id=?')->execute([password_hash($pw, PASSWORD_DEFAULT), $r['user_id']]);
                $pdo->prepare('DELETE FROM password_resets WHERE user_id=?')->execute([$r['user_id']]);
                flash('Password berhasil diganti. Silakan masuk.'); go('?page=login');
            }
            $pdo->prepare('UPDATE password_resets SET attempts=attempts+1 WHERE user_id=?')->execute([$r['user_id']]);
        }
        flash('Email atau kode salah, atau kode sudah kedaluwarsa.', 'err'); go('?page=reset');
    }
    if ($action === 'comment') {
        require_role('tenant', 'owner', 'admin');
        $room = (int)($_POST['room_id'] ?? 0); $body = trim($_POST['body'] ?? '');
        $rating = $me['role'] === 'tenant' ? (int)($_POST['rating'] ?? 0) : null; // hanya pencari kost yang memberi bintang
        $s = $pdo->prepare("SELECT id FROM rooms WHERE id=? AND status='active'"); $s->execute([$room]);
        if (!$s->fetch() || strlen($body) < 3 || strlen($body) > 1000 || ($rating !== null && ($rating < 1 || $rating > 5))) {
            flash('Komentar harus 3 sampai 1000 karakter dan bintang harus dipilih.', 'err');
        } else {
            $pdo->prepare('INSERT INTO comments(room_id,user_id,rating,body) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE rating=VALUES(rating),body=VALUES(body)')
                ->execute([$room, $me['id'], $rating, $body]);
            flash('Komentar tersimpan.');
        }
        go('?page=room&id=' . $room . '#komentar');
    }
    if ($action === 'delete_comment') {
        require_role('tenant', 'owner', 'admin');
        $pdo->prepare("DELETE FROM comments WHERE id=? AND (user_id=? OR ?='admin')")->execute([(int)($_POST['comment_id'] ?? 0), $me['id'], $me['role']]);
        flash('Komentar dihapus.'); go('?page=reviews');
    }
}

function token_form(string $action): string {
    return '<input type="hidden" name="csrf" value="' . e(csrf()) . '"><input type="hidden" name="action" value="' . $action . '">';
}

function daftar_komentar(PDO $pdo, int $room = 0): array {
    $s = $pdo->prepare('SELECT c.*,u.name,u.role,r.name room_name FROM comments c JOIN users u ON u.id=c.user_id JOIN rooms r ON r.id=c.room_id'
        . " WHERE r.status='active'" . ($room ? ' AND c.room_id=?' : '') . ' ORDER BY c.created_at DESC LIMIT 100');
    $s->execute($room ? [$room] : []); return $s->fetchAll();
}

function tampil_komentar(array $rows, ?array $me, bool $withRoom = false): void {
    if (!$rows) echo '<p class="muted">Belum ada komentar. Jadilah yang pertama.</p>';
    foreach ($rows as $c) {
        echo '<article class="komen"><b>' . e($c['name']) . '</b>' . ($c['role'] !== 'tenant' ? ' <span class="tag">' . ($c['role'] === 'owner' ? 'Pemilik' : 'Admin') . '</span>' : '');
        if ($withRoom) echo ' di <a href="?page=room&id=' . (int)$c['room_id'] . '">' . e($c['room_name']) . '</a>';
        if ($c['rating']) echo ' <span class="bintang">' . str_repeat('★', (int)$c['rating']) . '</span>';
        echo '<p>' . nl2br(e($c['body'])) . '</p><small class="muted">' . date('d/m/Y', strtotime($c['created_at'])) . '</small>';
        if ($me && ($me['role'] === 'admin' || (int)$me['id'] === (int)$c['user_id']))
            echo '<form method="post" data-confirm="Hapus komentar ini?" data-confirm-ok="Ya, hapus">' . token_form('delete_comment') . '<input type="hidden" name="comment_id" value="' . (int)$c['id'] . '"><button class="btn small danger">Hapus</button></form>';
        echo '</article>';
    }
}

function view_komentar(PDO $pdo, ?array $me, int $room): void {
    echo '<section class="panel" id="komentar"><h2>Komentar</h2>';
    if ($me) {
        echo '<form method="post" class="stack">' . token_form('comment') . '<input type="hidden" name="room_id" value="' . $room . '">';
        if ($me['role'] === 'tenant') {
            echo '<label>Bintang<select name="rating" required><option value="">Pilih</option>';
            for ($n = 5; $n >= 1; $n--) echo '<option value="' . $n . '">' . $n . ' bintang</option>';
            echo '</select></label>';
        }
        echo '<label>Komentar Anda<textarea name="body" minlength="3" maxlength="1000" required></textarea></label><button class="btn">Kirim komentar</button></form>';
    } else {
        $_SESSION['back'] = $room;
        echo '<p><a class="btn small" href="?page=login">Masuk untuk berkomentar</a> Belum punya akun? <a href="?page=register">Daftar</a></p>';
    }
    tampil_komentar(daftar_komentar($pdo, $room), $me); echo '</section>';
}

function view_fitur(string $page): void {
    if ($page === 'forgot') {
        echo '<section class="panel auth"><h1>Lupa password</h1><p class="muted">Isi email akun Anda. Admin akan mengirim kode ke nomor WhatsApp yang terdaftar.</p><form method="post">' . token_form('forgot')
            . '<label>Email<input type="email" name="email" required></label><button class="btn full">Minta kode reset</button></form><p><a href="?page=reset">Sudah punya kode</a></p></section>';
    } elseif ($page === 'reset') {
        echo '<section class="panel auth"><h1>Buat password baru</h1><form method="post">' . token_form('reset_password')
            . '<label>Email<input type="email" name="email" required></label><label>Kode 8 angka<input name="code" inputmode="numeric" maxlength="8" required></label><label>Password baru<input type="password" name="password" minlength="10" required></label><button class="btn full">Simpan password</button></form></section>';
    } else {
        $faq = [
            'Bagaimana cara mencari kost?' => 'Buka Jelajahi, isi nama atau lokasi, pilih jenis kost dan harga maksimal.',
            'Apakah survei harus punya akun?' => 'Tidak. Masuk sebagai pencari kost jika ingin riwayat surveinya tersimpan.',
            'Bagaimana cara memberi komentar?' => 'Masuk atau daftar, buka detail kost, lalu isi bagian Komentar.',
            'Saya lupa password.' => 'Tekan Lupa password di halaman masuk, lalu tunggu kode dari admin lewat WhatsApp.',
            'Bagaimana cara memasang kost?' => 'Daftar sebagai Pemilik kost, lalu pilih Tambah kost. Kost tayang setelah diperiksa admin.',
        ];
        echo '<section class="panel faq"><h1>Pusat bantuan</h1>';
        foreach ($faq as $q => $a) echo '<details><summary>' . e($q) . '</summary><p>' . e($a) . '</p></details>';
        echo '</section>';
    }
}

function view_admin_reset(PDO $pdo): void {
    $rows = $pdo->query('SELECT u.id,u.name,u.email,u.phone FROM password_resets p JOIN users u ON u.id=p.user_id ORDER BY p.requested_at DESC')->fetchAll();
    echo '<section class="panel"><h2>Permintaan reset password</h2>';
    if (!$rows) echo '<p class="muted">Tidak ada permintaan.</p>';
    foreach ($rows as $u) echo '<div class="manageitem"><span>' . e($u['name']) . ', ' . e($u['email']) . ', WhatsApp ' . e($u['phone']) . '</span><form method="post">' . token_form('make_code')
        . '<input type="hidden" name="user_id" value="' . (int)$u['id'] . '"><button class="btn small">Buat kode</button></form></div>';
    echo '</section>';
}
