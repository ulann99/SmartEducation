<?php
/**
 * Shared View Partial: Data Pribadi & Keamanan Akun
 * Dipakai oleh modules/users/profil.php dan portal_siswa/dashboard_siswa.php?menu=profil
 *
 * Variabel yang diharapkan tersedia:
 * - $profileData (hasil fetch_own_profile_data)
 * - $profileActionUrl (URL target POST form)
 * - $profileCsrfToken (CSRF token string)
 */

$u = $profileData['user'];
$linkedSiswa = $profileData['siswa'];
$linkedOrtu = $profileData['orang_tua'];
$linkedRegs = $profileData['pendaftaran'];
$linkedClasses = $profileData['kelas_aktif'];

$normRole = rbac_normalize_role($u['role'] ?? '');
$labelRole = match ($normRole) {
    'superadmin'      => 'Super Admin',
    'admin'           => 'Administrator Akademik',
    'siswa_orang_tua' => 'Siswa / Orang Tua',
    default           => ucfirst((string)($u['role'] ?? 'Pengguna')),
};

$namaUser   = $u['nama_lengkap'] ?? 'Pengguna';
$inisial    = strtoupper(substr(trim($namaUser), 0, 1)) ?: 'U';
$avatarUrl  = get_user_avatar_url($u['foto'] ?? null);
$kodeUser   = !empty($u['kode_user']) ? $u['kode_user'] : ('U' . str_pad((string)$u['id'], 3, '0', STR_PAD_LEFT));
?>

<div class="dp-wrapper" style="color:#000000;">

    <!-- HEADER HALAMAN -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h3 class="fw-bold mb-1" style="color:#000000;font-size:22px;">Data Pribadi</h3>
            <p class="text-muted mb-0" style="font-size:13px;">
                Kelola informasi profil pribadi, foto akun, dan keamanan kata sandi Anda.
            </p>
        </div>

        <button
            type="button"
            class="btn fw-semibold d-inline-flex align-items-center gap-2 px-3 py-2"
            style="background:#98EDE1;color:#000000;border:1px solid #76d8ca;border-radius:10px;"
            data-bs-toggle="modal"
            data-bs-target="#modalEditProfilPribadi"
        >
            <i class="bi bi-pencil-square"></i>
            Edit Profil
        </button>
    </div>

    <!-- KARTU IDENTITAS & INFORMASI PROFIL -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius:16px;border:1px solid #e2efec !important;">
        <div class="card-body p-4">
            <div class="d-flex flex-column flex-sm-row align-items-sm-center gap-3 pb-4 mb-4 border-bottom" style="border-color:#edf3f1 !important;">
                <div class="dp-avatar-box">
                    <?php if ($avatarUrl): ?>
                        <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Foto Profil" class="dp-avatar-img">
                    <?php else: ?>
                        <span class="dp-avatar-initial"><?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endif; ?>
                </div>

                <div class="flex-grow-1">
                    <h4 class="fw-bold mb-2" style="color:#000000;font-size:20px;">
                        <?= htmlspecialchars($namaUser, ENT_QUOTES, 'UTF-8'); ?>
                    </h4>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <span class="badge rounded-pill px-3 py-2" style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;font-weight:600;">
                            <i class="bi bi-upc-scan me-1"></i>
                            <?= htmlspecialchars($kodeUser, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <span class="badge rounded-pill px-3 py-2" style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;font-weight:600;">
                            <i class="bi bi-shield-check me-1"></i>
                            <?= htmlspecialchars($labelRole, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                        <span class="badge rounded-pill px-3 py-2 bg-success-subtle text-success border border-success-subtle">
                            <i class="bi bi-circle-fill me-1" style="font-size:8px;"></i>
                            <?= htmlspecialchars($u['status'] ?? 'Aktif', ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                </div>
            </div>

            <div class="row g-3">
                <div class="col-md-6">
                    <div class="dp-info-item">
                        <div class="dp-info-icon"><i class="bi bi-person"></i></div>
                        <div>
                            <small class="text-muted d-block">Nama Lengkap</small>
                            <strong style="color:#000000;"><?= htmlspecialchars($namaUser, ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="dp-info-item">
                        <div class="dp-info-icon"><i class="bi bi-at"></i></div>
                        <div>
                            <small class="text-muted d-block">Username</small>
                            <strong style="color:#000000;"><?= htmlspecialchars($u['username'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="dp-info-item">
                        <div class="dp-info-icon"><i class="bi bi-envelope"></i></div>
                        <div>
                            <small class="text-muted d-block">Email</small>
                            <strong style="color:#000000;"><?= htmlspecialchars(!empty($u['email']) ? $u['email'] : '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="dp-info-item">
                        <div class="dp-info-icon"><i class="bi bi-telephone"></i></div>
                        <div>
                            <small class="text-muted d-block">Nomor Telepon</small>
                            <strong style="color:#000000;"><?= htmlspecialchars(!empty($u['no_telepon']) ? $u['no_telepon'] : '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="dp-info-item">
                        <div class="dp-info-icon"><i class="bi bi-geo-alt"></i></div>
                        <div>
                            <small class="text-muted d-block">Alamat</small>
                            <strong style="color:#000000;"><?= htmlspecialchars(!empty($u['alamat']) ? $u['alamat'] : '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="dp-info-item">
                        <div class="dp-info-icon"><i class="bi bi-calendar-check"></i></div>
                        <div>
                            <small class="text-muted d-block">Tanggal Pembuatan Akun</small>
                            <strong style="color:#000000;"><?= format_tanggal($u['created_at'] ?? ''); ?></strong>
                        </div>
                    </div>
                </div>

                <div class="col-md-6">
                    <div class="dp-info-item">
                        <div class="dp-info-icon"><i class="bi bi-person-badge"></i></div>
                        <div>
                            <small class="text-muted d-block">Role Pengguna</small>
                            <strong style="color:#000000;"><?= htmlspecialchars($labelRole, ENT_QUOTES, 'UTF-8'); ?></strong>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php if ($normRole === 'siswa_orang_tua'): ?>
        <!-- INTEGRASI DATA SISWA (KHUSUS AKUN SISWA / ORANG TUA) -->
        <div class="card border-0 shadow-sm mb-4" style="border-radius:16px;border:1px solid #e2efec !important;">
            <div class="card-header bg-white border-bottom py-3 d-flex justify-content-between align-items-center">
                <h5 class="mb-0 fw-bold" style="color:#000000;font-size:16px;">
                    <i class="bi bi-mortarboard-fill me-2" style="color:#287e72;"></i>
                    Informasi Data Siswa Terhubung
                </h5>
                <?php if ($linkedSiswa): ?>
                    <span class="badge rounded-pill" style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;">
                        <?= htmlspecialchars($linkedSiswa['kode_siswa'] ?: ('S' . str_pad((string)$linkedSiswa['id_siswa'], 3, '0', STR_PAD_LEFT)), ENT_QUOTES, 'UTF-8'); ?>
                    </span>
                <?php endif; ?>
            </div>
            <div class="card-body p-4">
                <?php if ($linkedSiswa): ?>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <div class="dp-info-item">
                                <div class="dp-info-icon"><i class="bi bi-person-vcard"></i></div>
                                <div>
                                    <small class="text-muted d-block">Nama Siswa</small>
                                    <strong style="color:#000000;"><?= htmlspecialchars($linkedSiswa['nama_lengkap'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="dp-info-item">
                                <div class="dp-info-icon"><i class="bi bi-gender-ambiguous"></i></div>
                                <div>
                                    <small class="text-muted d-block">Jenis Kelamin</small>
                                    <strong style="color:#000000;"><?= htmlspecialchars(!empty($linkedSiswa['jenis_kelamin']) ? $linkedSiswa['jenis_kelamin'] : 'Belum diisi', ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="dp-info-item">
                                <div class="dp-info-icon"><i class="bi bi-cake2"></i></div>
                                <div>
                                    <small class="text-muted d-block">Tempat &amp; Tanggal Lahir</small>
                                    <strong style="color:#000000;">
                                        <?= htmlspecialchars($linkedSiswa['tempat_lahir'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>,
                                        <?= format_tanggal($linkedSiswa['tanggal_lahir'] ?? ''); ?>
                                    </strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="dp-info-item">
                                <div class="dp-info-icon"><i class="bi bi-easel"></i></div>
                                <div>
                                    <small class="text-muted d-block">Kelas &amp; Jenjang</small>
                                    <strong style="color:#000000;">
                                        <?= htmlspecialchars(($linkedSiswa['jenjang'] ?? '-') . ' - Kelas ' . ($linkedSiswa['kelas'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?>
                                    </strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="dp-info-item">
                                <div class="dp-info-icon"><i class="bi bi-building"></i></div>
                                <div>
                                    <small class="text-muted d-block">Sekolah Asal</small>
                                    <strong style="color:#000000;"><?= htmlspecialchars($linkedSiswa['sekolah_asal'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="dp-info-item">
                                <div class="dp-info-icon"><i class="bi bi-book"></i></div>
                                <div>
                                    <small class="text-muted d-block">Agama &amp; Status Siswa</small>
                                    <strong style="color:#000000;">
                                        <?= htmlspecialchars($linkedSiswa['agama'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>
                                        &bull;
                                        <span class="badge <?= ($linkedSiswa['status_siswa'] ?? 'Aktif') === 'Aktif' ? 'bg-success' : 'bg-secondary'; ?>">
                                            <?= htmlspecialchars($linkedSiswa['status_siswa'] ?? 'Aktif', ENT_QUOTES, 'UTF-8'); ?>
                                        </span>
                                    </strong>
                                </div>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($linkedOrtu)): ?>
                        <div class="p-3 rounded-3 mb-3" style="background:#E8FDFF;border:1px solid #cceee8;">
                            <h6 class="fw-bold mb-2" style="color:#000000;font-size:13px;">
                                <i class="bi bi-people-fill me-1"></i> Data Orang Tua / Wali
                            </h6>
                            <div class="row g-2 small" style="color:#000000;">
                                <div class="col-md-6"><strong>Ayah:</strong> <?= htmlspecialchars($linkedOrtu['nama_ayah'] ?? '-', ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($linkedOrtu['no_hp_ayah'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>)</div>
                                <div class="col-md-6"><strong>Ibu:</strong> <?= htmlspecialchars($linkedOrtu['nama_ibu'] ?? '-', ENT_QUOTES, 'UTF-8'); ?> (<?= htmlspecialchars($linkedOrtu['no_hp_ibu'] ?? '-', ENT_QUOTES, 'UTF-8'); ?>)</div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php if (!empty($linkedClasses) || !empty($linkedRegs)): ?>
                        <?php
                        $linkedRegsDiterima = array_values(array_filter($linkedRegs, fn($r) => ($r['status_pendaftaran'] ?? '') === 'Diterima'));
                        $linkedRegsMenunggu = array_values(array_filter($linkedRegs, fn($r) => ($r['status_pendaftaran'] ?? '') === 'Menunggu'));
                        ?>
                        <div class="p-3 rounded-3" style="background:#f8fcfb;border:1px solid #e2efec;">
                            <h6 class="fw-bold mb-2" style="color:#000000;font-size:13px;">
                                <i class="bi bi-journal-check me-1"></i> Ringkasan Pendidikan di Smart Education
                            </h6>
                            <div class="small" style="color:#000000;">
                                <div class="mb-1">
                                    <strong>Paket Sedang Diikuti (Diterima):</strong>
                                    <?php if (!empty($linkedRegsDiterima)): ?>
                                        <?= htmlspecialchars(implode(', ', array_map(fn($r) => ($r['nama_paket'] ?? '-') . ' (' . ($r['nomor_registrasi'] ?? '-') . ')', $linkedRegsDiterima)), ENT_QUOTES, 'UTF-8'); ?>
                                    <?php else: ?>
                                        Belum ada paket berstatus Diterima
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($linkedRegsMenunggu)): ?>
                                    <div class="mb-1 text-muted">
                                        <strong>Menunggu Verifikasi:</strong>
                                        <?= htmlspecialchars(implode(', ', array_map(fn($r) => ($r['nama_paket'] ?? '-') . ' (' . ($r['nomor_registrasi'] ?? '-') . ')', $linkedRegsMenunggu)), ENT_QUOTES, 'UTF-8'); ?>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <strong>Kelas Bimbel Aktif:</strong>
                                    <?php if (!empty($linkedClasses)): ?>
                                        <?= htmlspecialchars(implode(', ', array_column($linkedClasses, 'nama_kelas')), ENT_QUOTES, 'UTF-8'); ?>
                                    <?php else: ?>
                                        Belum ditempatkan di kelas aktif
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="text-muted mb-0 small">Akun Anda belum terhubung dengan data siswa di database.</p>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>

    <!-- KEAMANAN AKUN (UBAH PASSWORD) -->
    <div class="card border-0 shadow-sm" style="border-radius:16px;border:1px solid #e2efec !important;">
        <div class="card-header bg-white border-bottom py-3 d-flex align-items-center gap-3">
            <div class="dp-info-icon" style="background:#98EDE1;color:#000000;">
                <i class="bi bi-shield-lock-fill"></i>
            </div>
            <div>
                <h5 class="mb-0 fw-bold" style="color:#000000;font-size:16px;">Keamanan Akun &amp; Ubah Password</h5>
                <small class="text-muted">Perbarui kata sandi secara berkala (minimal 8 karakter, terenkripsi Bcrypt).</small>
            </div>
        </div>
        <div class="card-body p-4">
            <form method="POST" action="<?= htmlspecialchars($profileActionUrl, ENT_QUOTES, 'UTF-8'); ?>" id="formUbahPassword">
                <input type="hidden" name="aksi" value="ubah_password">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($profileCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold" style="color:#000000;">Password Lama *</label>
                        <div class="input-group">
                            <input type="password" name="password_lama" id="pw_lama" class="form-control" required autocomplete="current-password" placeholder="Masukkan password lama">
                            <button class="btn btn-outline-secondary dp-toggle-pw" type="button" data-target="#pw_lama" aria-label="Lihat Password Lama">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold" style="color:#000000;">Password Baru *</label>
                        <div class="input-group">
                            <input type="password" name="password_baru" id="pw_baru" class="form-control" minlength="8" required autocomplete="new-password" placeholder="Minimal 8 karakter">
                            <button class="btn btn-outline-secondary dp-toggle-pw" type="button" data-target="#pw_baru" aria-label="Lihat Password Baru">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold" style="color:#000000;">Konfirmasi Password Baru *</label>
                        <div class="input-group">
                            <input type="password" name="konfirmasi_password" id="pw_konfirm" class="form-control" minlength="8" required autocomplete="new-password" placeholder="Ulangi password baru">
                            <button class="btn btn-outline-secondary dp-toggle-pw" type="button" data-target="#pw_konfirm" aria-label="Lihat Konfirmasi Password">
                                <i class="bi bi-eye"></i>
                            </button>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end mt-3">
                    <button type="submit" class="btn fw-semibold px-4" style="background:#287e72;color:#ffffff;border-radius:9px;">
                        <i class="bi bi-key me-1"></i>
                        Simpan Password Baru
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<!-- MODAL EDIT PROFIL -->
<div class="modal fade" id="modalEditProfilPribadi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow rounded-4" style="color:#000000;">
            <form method="POST" action="<?= htmlspecialchars($profileActionUrl, ENT_QUOTES, 'UTF-8'); ?>" enctype="multipart/form-data">
                <input type="hidden" name="aksi" value="update_profil">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($profileCsrfToken, ENT_QUOTES, 'UTF-8'); ?>">

                <div class="modal-header" style="background:#98EDE1;">
                    <h5 class="modal-title fw-bold" style="color:#000000;">
                        <i class="bi bi-person-gear me-2"></i>
                        Edit Data Pribadi
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>

                <div class="modal-body p-4">
                    <div class="d-flex align-items-center gap-3 mb-4 p-3 rounded-3" style="background:#E8FDFF;border:1px solid #cceee8;">
                        <div class="dp-avatar-box" id="dpPreviewBox" style="width:64px;height:64px;min-width:64px;">
                            <?php if ($avatarUrl): ?>
                                <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES, 'UTF-8'); ?>" alt="Preview" class="dp-avatar-img" id="dpPreviewImg">
                            <?php else: ?>
                                <span class="dp-avatar-initial" id="dpPreviewInitial" style="font-size:22px;"><?= htmlspecialchars($inisial, ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="flex-grow-1">
                            <label class="form-label fw-semibold mb-1" style="color:#000000;">Ganti Foto Profil</label>
                            <input type="file" name="foto_profil" id="dpInputFoto" class="form-control form-control-sm" accept="image/jpeg,image/png,image/webp">
                            <small class="text-muted">Format JPG, PNG, atau WEBP. Maksimal 2 MB.</small>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#000000;">Nama Lengkap *</label>
                            <input type="text" name="nama_lengkap" class="form-control" maxlength="100" required value="<?= htmlspecialchars($namaUser, ENT_QUOTES, 'UTF-8'); ?>">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#000000;">Username</label>
                            <input type="text" class="form-control bg-light" value="<?= htmlspecialchars($u['username'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" readonly>
                            <small class="text-muted">Username tidak dapat diubah mandiri.</small>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#000000;">Email <?= $normRole === 'admin' ? '*' : ''; ?></label>
                            <input type="email" name="email" class="form-control" maxlength="100" <?= $normRole === 'admin' ? 'required' : ''; ?> value="<?= htmlspecialchars($u['email'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="nama@email.com">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold" style="color:#000000;">Nomor Telepon</label>
                            <input type="text" name="no_telepon" class="form-control" maxlength="20" value="<?= htmlspecialchars($u['no_telepon'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="08xxxxxxxxxx">
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold" style="color:#000000;">Alamat</label>
                            <textarea name="alamat" class="form-control" rows="3" maxlength="500" placeholder="Alamat lengkap tempat tinggal..."><?= htmlspecialchars($u['alamat'] ?? '', ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                    </div>
                </div>

                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn fw-semibold px-4" style="background:#287e72;color:#ffffff;">
                        <i class="bi bi-check-circle me-1"></i>
                        Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<style>
.dp-avatar-box {
    width: 78px;
    height: 78px;
    min-width: 78px;
    border-radius: 50%;
    overflow: hidden;
    background: #98EDE1;
    display: flex;
    align-items: center;
    justify-content: center;
    border: 2px solid #76d8ca;
}
.dp-avatar-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}
.dp-avatar-initial {
    color: #000000;
    font-size: 30px;
    font-weight: 700;
}
.dp-info-item {
    display: flex;
    align-items: center;
    gap: 13px;
    padding: 15px;
    border: 1px solid #edf3f1;
    border-radius: 12px;
    background: #ffffff;
    height: 100%;
}
.dp-info-icon {
    width: 42px;
    height: 42px;
    min-width: 42px;
    border-radius: 11px;
    background: #E8FDFF;
    color: #287e72;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 18px;
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.dp-toggle-pw').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.querySelector(this.getAttribute('data-target'));
            var icon = this.querySelector('i');
            if (!input) return;
            if (input.type === 'password') {
                input.type = 'text';
                if (icon) { icon.classList.remove('bi-eye'); icon.classList.add('bi-eye-slash'); }
            } else {
                input.type = 'password';
                if (icon) { icon.classList.remove('bi-eye-slash'); icon.classList.add('bi-eye'); }
            }
        });
    });

    var fotoInput = document.getElementById('dpInputFoto');
    var previewBox = document.getElementById('dpPreviewBox');
    if (fotoInput && previewBox) {
        fotoInput.addEventListener('change', function () {
            var file = this.files && this.files[0];
            if (!file) return;
            if (file.size > 2 * 1024 * 1024) {
                alert('Ukuran foto maksimal 2 MB.');
                this.value = '';
                return;
            }
            var reader = new FileReader();
            reader.onload = function (ev) {
                previewBox.innerHTML = '<img src="' + ev.target.result + '" alt="Preview" class="dp-avatar-img">';
            };
            reader.readAsDataURL(file);
        });
    }

    var formPw = document.getElementById('formUbahPassword');
    if (formPw) {
        formPw.addEventListener('submit', function (e) {
            var baru = document.getElementById('pw_baru').value;
            var konf = document.getElementById('pw_konfirm').value;
            if (baru.length < 8) {
                e.preventDefault();
                alert('Password baru minimal 8 karakter.');
                return;
            }
            if (baru !== konf) {
                e.preventDefault();
                alert('Konfirmasi password baru tidak cocok.');
            }
        });
    }
});
</script>
