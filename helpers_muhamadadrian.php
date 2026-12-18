<?php
// Fungsi bantu KostKu: label status, format tanggal/rupiah, validasi form kost, dan penanganan foto.
if (!defined('KOSTKU')) { http_response_code(403); exit; }

const FACILITY_OPTIONS = [
    'AC', 'Kamar mandi dalam', 'Wi-Fi', 'Kasur', 'Lemari', 'Meja belajar', 'Dapur bersama',
    'Parkir motor', 'Parkir mobil', 'CCTV', 'Laundry', 'Listrik termasuk', 'Air termasuk', 'Akses 24 jam',
];
const PHOTO_CATEGORIES = [
    'front' => 'Tampak depan', 'bedroom' => 'Kamar tidur', 'bathroom' => 'Kamar mandi',
    'pantry' => 'Pantry / dapur', 'facility' => 'Fasilitas', 'other' => 'Lainnya',
];
const MAX_PHOTOS_PER_ROOM = 15;
const ROOM_STATUS = [
    'active' => ['Tayang', 'ok'], 'pending' => ['Menunggu verifikasi', 'wait'], 'rejected' => ['Ditolak', 'bad'],
];
const SURVEY_STATUS = [
    'new' => ['Baru', 'wait'], 'contacted' => ['Dihubungi', 'info'], 'visited' => ['Sudah survei', 'info'],
    'rented' => ['Berhasil menyewa', 'ok'], 'cancelled' => ['Dibatalkan', 'bad'],
];
const PAYMENT_STATUS = ['unpaid' => 'Belum dibayar', 'paid' => 'Sudah dibayar', 'waived' => 'Dibebaskan'];
const REVIEW_STATUS = ['pending' => 'Menunggu', 'published' => 'Terbit', 'hidden' => 'Disembunyikan'];

function photo_url(?string $p): string { return $p ? e($p) : 'assets/img/kost-placeholder_muhamadadrian.svg'; }
function rupiah(int $n): string { return 'Rp' . number_format($n, 0, ',', '.'); }
function badge(string $text, string $tone): string { return '<span class="badge badge-' . e($tone) . '">' . e($text) . '</span>'; }
function room_badge(string $status): string { [$t, $c] = ROOM_STATUS[$status] ?? [$status, 'info']; return badge($t, $c); }
function survey_badge(string $status): string { [$t, $c] = SURVEY_STATUS[$status] ?? [$status, 'info']; return badge($t, $c); }
function options_html(array $pairs, string $current): string {
    $h = '';
    foreach ($pairs as $value => $label) { $h .= '<option value="' . e($value) . '"' . ((string)$value === $current ? ' selected' : '') . '>' . e($label) . '</option>'; }
    return $h;
}

function date_id(string $ymd): string {
    $t = strtotime($ymd); if (!$t) return $ymd;
    $days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $mon = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $days[(int)date('w', $t)] . ', ' . date('j', $t) . ' ' . $mon[(int)date('n', $t)] . ' ' . date('Y', $t);
}
function month_short_id(string $ymd): string {
    $mon = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $t = strtotime($ymd); return $t ? $mon[(int)date('n', $t)] : '';
}
function days_from_today(string $ymd): int {
    return (int)(new DateTimeImmutable('today'))->diff(new DateTimeImmutable($ymd))->format('%r%a');
}
function relative_day(string $ymd): string {
    $d = days_from_today($ymd);
    return match (true) {
        $d === 0 => 'Hari ini', $d === 1 => 'Besok', $d > 1 => $d . ' hari lagi',
        $d === -1 => 'Kemarin', default => abs($d) . ' hari lalu',
    };
}

// "1.500.000" / "Rp 1500000" -> 1500000
function parse_money($s): int { return (int)substr(preg_replace('/\D+/', '', (string)$s), 0, 10); }

// Pecah teks fasilitas tersimpan menjadi [daftar fasilitas umum yang dicentang, sisa teks bebas].
function split_facilities(?string $s): array {
    $lower = array_map('mb_strtolower', FACILITY_OPTIONS);
    $known = []; $other = [];
    foreach (array_filter(array_map('trim', explode(',', (string)$s)), 'strlen') as $it) {
        $i = array_search(mb_strtolower($it), $lower, true);
        if ($i === false) $other[] = $it; else $known[] = FACILITY_OPTIONS[$i];
    }
    return [$known, implode(', ', $other)];
}
function collect_facilities(array $in): string {
    $picked = array_values(array_intersect(FACILITY_OPTIONS, (array)($in['fac'] ?? [])));
    $other = array_filter(array_map('trim', explode(',', (string)($in['fac_other'] ?? ''))), 'strlen');
    return mb_substr(implode(', ', array_values(array_unique(array_merge($picked, $other)))), 0, 500);
}

// Validasi isian kost. Mengembalikan [data bersih, daftar pesan kesalahan].
function validate_room(array $in, bool $isNew): array {
    $d = [
        'name' => trim((string)($in['name'] ?? '')),
        'headline' => trim((string)($in['headline'] ?? '')),
        'address' => trim((string)($in['address'] ?? '')),
        'gender' => (string)($in['gender'] ?? 'Campur'),
        'price' => parse_money($in['price'] ?? ''),
        'available_rooms' => (int)($in['available_rooms'] ?? 0),
        'facilities' => collect_facilities($in),
        'description' => trim((string)($in['description'] ?? '')),
    ];
    $err = [];
    if (mb_strlen($d['name']) < 3) $err[] = 'Nama kost minimal 3 huruf.';
    if (mb_strlen($d['name']) > 160) $err[] = 'Nama kost maksimal 160 huruf.';
    if (mb_strlen($d['headline']) < 8) $err[] = 'Judul promosi minimal 8 huruf. Contoh: "Kost nyaman dekat stasiun, ada AC dan Wi-Fi".';
    if (mb_strlen($d['headline']) > 100) $err[] = 'Judul promosi maksimal 100 huruf.';
    if ($d['address'] === '') $err[] = 'Alamat lengkap wajib diisi.';
    if (mb_strlen($d['address']) > 255) $err[] = 'Alamat maksimal 255 huruf.';
    if (!in_array($d['gender'], ['Putra', 'Putri', 'Campur'], true)) $err[] = 'Pilih jenis kost: Putra, Putri, atau Campur.';
    if ($d['price'] < 100000) $err[] = 'Harga per bulan minimal Rp100.000.';
    if ($d['price'] > 50000000) $err[] = 'Harga per bulan maksimal Rp50.000.000. Periksa kembali angkanya.';
    if ($d['available_rooms'] < ($isNew ? 1 : 0)) $err[] = $isNew ? 'Kamar tersedia minimal 1.' : 'Kamar tersedia tidak boleh negatif.';
    if ($d['available_rooms'] > 999) $err[] = 'Kamar tersedia maksimal 999.';
    return [$d, $err];
}

function get_owner_room(PDO $pdo, int $roomId, int $ownerId): ?array {
    $s = $pdo->prepare('SELECT * FROM rooms WHERE id=? AND owner_id=?');
    $s->execute([$roomId, $ownerId]);
    return $s->fetch() ?: null;
}

// Hapus file unggahan dengan aman (hanya di dalam uploads/rooms).
function delete_upload(?string $relative): void {
    if (!$relative) return;
    $dir = realpath(__DIR__ . '/uploads/rooms'); $file = realpath(__DIR__ . '/' . $relative);
    if ($dir && $file && is_file($file) && str_starts_with($file, $dir . DIRECTORY_SEPARATOR)) @unlink($file);
}

// Validasi dan simpan satu file gambar. Mengembalikan path relatif, mis. uploads/rooms/abc.jpg.
function store_image_file(string $tmp, int $size, int $err): string {
    $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) throw new RuntimeException('Foto terlalu besar. Maksimal 5 MB per foto.');
    if ($err !== UPLOAD_ERR_OK) throw new RuntimeException('Ada foto yang gagal diunggah. Coba pilih ulang.');
    if ($size > 5 * 1024 * 1024) throw new RuntimeException('Foto terlalu besar. Maksimal 5 MB per foto.');
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
    if (!isset($allowed[$mime])) throw new RuntimeException('Format foto harus JPG, PNG, atau WebP.');
    $dir = __DIR__ . '/uploads/rooms';
    if (!is_dir($dir) && !mkdir($dir, 0755, true)) throw new RuntimeException('Folder upload tidak dapat dibuat. Periksa izin folder uploads.');
    $name = bin2hex(random_bytes(16)) . '.' . $allowed[$mime];
    if (!move_uploaded_file($tmp, $dir . '/' . $name)) throw new RuntimeException('Foto gagal disimpan. Periksa izin folder uploads/rooms.');
    return 'uploads/rooms/' . $name;
}

// Simpan banyak foto sekaligus dengan kategori dan keterangan yang sama. Mengembalikan jumlah foto tersimpan.
function save_room_photos(PDO $pdo, int $roomId, array $files, string $cat, string $desc): int {
    if (!isset($files['name']) || !is_array($files['name'])) return 0;
    $selected = 0;
    foreach ($files['error'] as $er) if ($er !== UPLOAD_ERR_NO_FILE) $selected++;
    if ($selected === 0) return 0;
    if (!isset(PHOTO_CATEGORIES[$cat])) $cat = 'other';
    $c = $pdo->prepare('SELECT COUNT(*) FROM room_photos WHERE room_id=?'); $c->execute([$roomId]);
    $have = (int)$c->fetchColumn();
    if ($have + $selected > MAX_PHOTOS_PER_ROOM) {
        throw new RuntimeException('Satu kost maksimal ' . MAX_PHOTOS_PER_ROOM . ' foto. Sekarang ada ' . $have . ' foto.');
    }
    $saved = [];
    try {
        foreach ($files['name'] as $i => $_) {
            if ($files['error'][$i] === UPLOAD_ERR_NO_FILE) continue;
            $path = store_image_file($files['tmp_name'][$i], (int)$files['size'][$i], (int)$files['error'][$i]);
            $saved[] = $path;
            $pdo->prepare('INSERT INTO room_photos(room_id,category,photo_path,description) VALUES(?,?,?,?)')
                ->execute([$roomId, $cat, $path, mb_substr($desc, 0, 180)]);
        }
    } catch (Throwable $e) { foreach ($saved as $p) delete_upload($p); throw $e; }
    return count($saved);
}

// Nilai awal formulir kost: dari isian sebelumnya (jika gagal validasi), dari database, atau kosong.
function room_form_values(?array $row, ?array $old): array {
    if ($old) {
        return [
            'name' => (string)($old['name'] ?? ''), 'headline' => (string)($old['headline'] ?? ''),
            'address' => (string)($old['address'] ?? ''), 'gender' => (string)($old['gender'] ?? 'Campur'),
            'price' => (string)($old['price'] ?? ''), 'available_rooms' => (string)($old['available_rooms'] ?? ''),
            'fac' => (array)($old['fac'] ?? []), 'fac_other' => (string)($old['fac_other'] ?? ''),
            'description' => (string)($old['description'] ?? ''),
        ];
    }
    if ($row) {
        [$known, $other] = split_facilities($row['facilities'] ?? '');
        return [
            'name' => $row['name'], 'headline' => (string)($row['headline'] ?? ''), 'address' => $row['address'],
            'gender' => $row['gender'], 'price' => number_format((int)$row['price'], 0, ',', '.'),
            'available_rooms' => (string)$row['available_rooms'], 'fac' => $known, 'fac_other' => $other,
            'description' => (string)($row['description'] ?? ''),
        ];
    }
    return ['name' => '', 'headline' => '', 'address' => '', 'gender' => 'Campur', 'price' => '', 'available_rooms' => '1',
            'fac' => [], 'fac_other' => '', 'description' => ''];
}

// Jumlah survei yang masih akan datang untuk semua kost milik pemilik (dipakai sebagai angka di menu).
function owner_upcoming_surveys(PDO $pdo, int $ownerId): int {
    $s = $pdo->prepare("SELECT COUNT(*) FROM survey_requests sr JOIN rooms r ON r.id=sr.room_id WHERE r.owner_id=? AND sr.status IN ('new','contacted') AND sr.survey_date>=?");
    $s->execute([$ownerId, date('Y-m-d')]);
    return (int)$s->fetchColumn();
}
