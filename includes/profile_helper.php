<?php
/**
 * Shared Profile & Account Security Helper
 * SMART EDUCATION PAREPARE
 */

if (!defined('BASEPATH')) {
    define('BASEPATH', dirname(__DIR__));
}

require_once __DIR__ . '/../config/helper.php';

/**
 * Ambil data profil lengkap milik pengguna yang sedang login saja.
 */
function fetch_own_profile_data(PDO $pdo, int $user_id): ?array {
    $stmt = $pdo->prepare("
        SELECT id, kode_user, username, nama_lengkap, email, no_telepon, alamat, role, id_siswa, foto, status, created_at, updated_at
        FROM users
        WHERE id = :id
        LIMIT 1
    ");
    $stmt->execute([':id' => $user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$user) {
        return null;
    }

    $linkedStudent = null;
    $linkedParent = null;
    $linkedRegistrations = [];
    $linkedClasses = [];

    if (rbac_normalize_role($user['role'] ?? '') === 'siswa_orang_tua' && !empty($user['id_siswa'])) {
        $sid = (int)$user['id_siswa'];

        $stmtS = $pdo->prepare("SELECT * FROM siswa WHERE id_siswa = :sid LIMIT 1");
        $stmtS->execute([':sid' => $sid]);
        $linkedStudent = $stmtS->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($linkedStudent) {
            if (empty(trim((string)($user['no_telepon'] ?? ''))) && !empty($linkedStudent['no_hp'])) {
                $user['no_telepon'] = $linkedStudent['no_hp'];
            }
            if (empty(trim((string)($user['alamat'] ?? ''))) && !empty($linkedStudent['alamat_rumah'])) {
                $user['alamat'] = $linkedStudent['alamat_rumah'];
            }

            $stmtOT = $pdo->prepare("SELECT * FROM orang_tua WHERE id_siswa = :sid LIMIT 1");
            $stmtOT->execute([':sid' => $sid]);
            $linkedParent = $stmtOT->fetch(PDO::FETCH_ASSOC) ?: null;

            $stmtReg = $pdo->prepare("
                SELECT pd.*, pk.kode_paket, pk.nama_paket, pk.jenjang, pk.harga, pk.durasi
                FROM pendaftaran pd
                LEFT JOIN paket_belajar pk ON pk.id_paket = pd.id_paket
                WHERE pd.id_siswa = :sid
                ORDER BY FIELD(pd.status_pendaftaran, 'Diterima', 'Menunggu', 'Ditolak'), pd.id_pendaftaran DESC
            ");
            $stmtReg->execute([':sid' => $sid]);
            $linkedRegistrations = $stmtReg->fetchAll(PDO::FETCH_ASSOC);

            $stmtCls = $pdo->prepare("
                SELECT k.id_kelas, k.kode_kelas, k.nama_kelas, k.status_kelas, pk.nama_paket
                FROM anggota_kelas ak
                INNER JOIN kelas k ON k.id_kelas = ak.id_kelas AND k.status_kelas = 'Aktif'
                LEFT JOIN paket_belajar pk ON pk.id_paket = k.id_paket
                WHERE ak.id_siswa = :sid
                  AND (
                      k.id_paket IS NULL
                      OR EXISTS (
                          SELECT 1
                          FROM pendaftaran pd_ok
                          WHERE pd_ok.id_siswa = ak.id_siswa
                            AND pd_ok.id_paket = k.id_paket
                            AND pd_ok.status_pendaftaran = 'Diterima'
                      )
                  )
                ORDER BY ak.id_anggota DESC
            ");
            $stmtCls->execute([':sid' => $sid]);
            $linkedClasses = $stmtCls->fetchAll(PDO::FETCH_ASSOC);
        }
    }

    return [
        'user'          => $user,
        'siswa'         => $linkedStudent,
        'orang_tua'     => $linkedParent,
        'pendaftaran'   => $linkedRegistrations,
        'kelas_aktif'   => $linkedClasses,
    ];
}

/**
 * Proses POST untuk edit profil dan ubah password milik pengguna yang sedang login.
 */
function handle_own_profile_post(PDO $pdo, array $userRow, string $csrfSessionKey, string $redirectUrl): void {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        return;
    }

    $aksi = trim((string)($_POST['aksi'] ?? ''));
    if (!in_array($aksi, ['update_profil', 'ubah_password'], true)) {
        return;
    }

    $csrfPost = $_POST['csrf_token'] ?? '';
    if (
        empty($_SESSION[$csrfSessionKey]) ||
        !is_string($csrfPost) ||
        !hash_equals($_SESSION[$csrfSessionKey], $csrfPost)
    ) {
        set_flash('danger', 'Permintaan tidak valid (token keamanan tidak cocok). Silakan coba lagi.');
        header('Location: ' . $redirectUrl);
        exit;
    }

    $ownId = (int)$userRow['id'];
    $ownRole = rbac_normalize_role($userRow['role'] ?? '');

    if ($aksi === 'update_profil') {
        $nama_lengkap = trim((string)($_POST['nama_lengkap'] ?? ''));
        $email        = trim((string)($_POST['email'] ?? ''));
        $no_telepon   = trim((string)($_POST['no_telepon'] ?? ''));
        $alamat       = trim((string)($_POST['alamat'] ?? ''));

        if ($nama_lengkap === '' || mb_strlen($nama_lengkap) > 100) {
            set_flash('danger', 'Nama lengkap wajib diisi dan maksimal 100 karakter.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        if ($ownRole === 'admin' && $email === '') {
            set_flash('danger', 'Email wajib diisi untuk akun Administrator.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            set_flash('danger', 'Format alamat email tidak valid.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        if ($no_telepon !== '' && !preg_match('/^[0-9+\-\s()]{8,20}$/', $no_telepon)) {
            set_flash('danger', 'Nomor telepon harus terdiri dari 8-20 karakter angka atau tanda hubung yang valid.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        if (mb_strlen($alamat) > 500) {
            set_flash('danger', 'Alamat maksimal 500 karakter.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        if ($email !== '') {
            $stmtCekEmail = $pdo->prepare("SELECT id FROM users WHERE email = :email AND id <> :id LIMIT 1");
            $stmtCekEmail->execute([':email' => $email, ':id' => $ownId]);
            if ($stmtCekEmail->fetchColumn()) {
                set_flash('danger', 'Email sudah digunakan oleh akun lain.');
                header('Location: ' . $redirectUrl);
                exit;
            }
        }

        $newFoto = $userRow['foto'] ?? null;
        if (isset($_FILES['foto_profil']) && (int)($_FILES['foto_profil']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $upload = upload_profile_photo($_FILES['foto_profil'], $userRow['foto'] ?? null);
            if (empty($upload['success'])) {
                set_flash('danger', $upload['message'] ?? 'Gagal mengunggah foto profil.');
                header('Location: ' . $redirectUrl);
                exit;
            }
            $newFoto = $upload['relative_path'];
        }

        try {
            $pdo->beginTransaction();

            $stmtUpd = $pdo->prepare("
                UPDATE users
                SET
                    nama_lengkap = :nama_lengkap,
                    email        = :email,
                    no_telepon   = :no_telepon,
                    alamat       = :alamat,
                    foto         = :foto
                WHERE id = :id
            ");
            $stmtUpd->execute([
                ':nama_lengkap' => $nama_lengkap,
                ':email'        => $email !== '' ? $email : null,
                ':no_telepon'   => $no_telepon !== '' ? $no_telepon : null,
                ':alamat'       => $alamat !== '' ? $alamat : null,
                ':foto'         => $newFoto,
                ':id'           => $ownId,
            ]);

            // Jika akun siswa/orang tua memiliki relasi id_siswa, sinkronkan kontak milik sendiri saja
            if ($ownRole === 'siswa_orang_tua' && !empty($userRow['id_siswa'])) {
                $sid = (int)$userRow['id_siswa'];
                $fields = [];
                $sParams = [':sid' => $sid];
                if ($no_telepon !== '') {
                    $fields[] = "no_hp = :no_hp";
                    $sParams[':no_hp'] = $no_telepon;
                }
                if ($alamat !== '') {
                    $fields[] = "alamat_rumah = :alamat_rumah";
                    $sParams[':alamat_rumah'] = $alamat;
                }
                if (!empty($fields)) {
                    $pdo->prepare("UPDATE siswa SET " . implode(', ', $fields) . " WHERE id_siswa = :sid")
                        ->execute($sParams);
                }
            }

            $pdo->commit();

            $_SESSION['nama_lengkap'] = $nama_lengkap;
            $_SESSION['email']        = $email;
            $_SESSION['no_telepon']   = $no_telepon;
            $_SESSION['alamat']       = $alamat;
            $_SESSION['foto']         = $newFoto ?: 'default.png';

            set_flash('success', 'Data profil pribadi Anda berhasil diperbarui.');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Update profile error: ' . $e->getMessage());
            set_flash('danger', 'Gagal menyimpan perubahan profil. Silakan periksa kembali data Anda.');
        }

        header('Location: ' . $redirectUrl);
        exit;
    }

    if ($aksi === 'ubah_password') {
        $password_lama       = (string)($_POST['password_lama'] ?? '');
        $password_baru       = (string)($_POST['password_baru'] ?? '');
        $konfirmasi_password = (string)($_POST['konfirmasi_password'] ?? '');

        if ($password_lama === '' || $password_baru === '' || $konfirmasi_password === '') {
            set_flash('danger', 'Seluruh kolom password wajib diisi.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        if (strlen($password_baru) < 8) {
            set_flash('danger', 'Password baru minimal terdiri dari 8 karakter.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        if ($password_baru !== $konfirmasi_password) {
            set_flash('danger', 'Konfirmasi password baru tidak cocok.');
            header('Location: ' . $redirectUrl);
            exit;
        }

        try {
            $stmtPw = $pdo->prepare("SELECT password FROM users WHERE id = :id LIMIT 1");
            $stmtPw->execute([':id' => $ownId]);
            $currentHash = (string)($stmtPw->fetchColumn() ?: '');

            if ($currentHash === '' || !password_verify($password_lama, $currentHash)) {
                set_flash('danger', 'Password lama yang Anda masukkan salah.');
                header('Location: ' . $redirectUrl);
                exit;
            }

            if (password_verify($password_baru, $currentHash)) {
                set_flash('danger', 'Password baru tidak boleh sama dengan password lama.');
                header('Location: ' . $redirectUrl);
                exit;
            }

            $newHash = password_hash($password_baru, PASSWORD_BCRYPT);
            $stmtUpdPw = $pdo->prepare("UPDATE users SET password = :pw WHERE id = :id");
            $stmtUpdPw->execute([
                ':pw' => $newHash,
                ':id' => $ownId,
            ]);

            set_flash('success', 'Password akun berhasil diubah dan diamankan dengan Bcrypt.');
        } catch (Throwable $e) {
            error_log('Change password error: ' . $e->getMessage());
            set_flash('danger', 'Terjadi kesalahan saat mengubah password.');
        }

        header('Location: ' . $redirectUrl);
        exit;
    }
}
