<?php
/**
 * PENGATURAN HAK AKSES (RBAC TETAP)
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';

require_permission('hak_akses', 'view');

$current_page = 'hak_akses';
$page_title = 'Informasi Hak Akses (RBAC)';

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';

$matrix = rbac_fixed_matrix();

$level_meta = [
    'manage'  => ['label' => 'Kelola Penuh', 'class' => 'permission-manage',  'icon' => 'bi-check-circle-fill'],
    'monitor' => ['label' => 'Pantau',       'class' => 'permission-monitor', 'icon' => 'bi-eye-fill'],
    'view'    => ['label' => 'Lihat',        'class' => 'permission-view',    'icon' => 'bi-journal-text'],
    'none'    => ['label' => 'Tidak Ada',    'class' => 'permission-none',    'icon' => 'bi-dash-circle'],
];
?>

<div class="access-page">

    <div class="access-heading">
        <div>
            <h3>Pengaturan &amp; Informasi Hak Akses (RBAC)</h3>
            <p>
                Pembagian kewenangan sistem menggunakan Role-Based Access Control (RBAC) yang ditetapkan secara tetap berdasarkan role pengguna.
            </p>
        </div>
    </div>

    <!-- RINGKASAN ROLE -->
    <div class="role-cards">

        <div class="role-card">
            <div class="role-icon super">
                <i class="bi bi-shield-lock-fill"></i>
            </div>
            <div>
                <h5>Super Admin <span class="badge bg-success-subtle text-success border ms-1">Akses Penuh</span></h5>
                <p>Memiliki kewenangan penuh terhadap seluruh menu, data, pengelolaan pengguna, administrator, pengaturan pembayaran, dan operasional sistem.</p>
            </div>
        </div>

        <div class="role-card">
            <div class="role-icon admin">
                <i class="bi bi-person-gear"></i>
            </div>
            <div>
                <h5>Admin <span class="badge bg-primary-subtle text-primary border ms-1">Operasional</span></h5>
                <p>Mengelola data operasional bimbel: siswa, pendaftaran, paket belajar, tutor, ruangan, kelas, penjadwalan CSP, informasi jadwal, pembayaran, dan analisis RFM.</p>
            </div>
        </div>

        <div class="role-card">
            <div class="role-icon siswa">
                <i class="bi bi-mortarboard-fill"></i>
            </div>
            <div>
                <h5>Siswa / Orang Tua <span class="badge bg-info-subtle text-dark border ms-1">Portal Siswa</span></h5>
                <p>Mengakses portal pribadi untuk melihat profil, pendaftaran paket, jadwal kelas milik sendiri, tagihan, serta mengunggah bukti pembayaran dan bukti siswa aktif.</p>
            </div>
        </div>

    </div>

    <!-- TABEL HAK AKSES INFORMATIF (READ-ONLY RBAC) -->
    <div class="access-card">

        <div class="access-card-heading d-flex justify-content-between align-items-center flex-wrap gap-2">
            <div>
                <h5>Matriks Hak Akses Role-Based Access Control (RBAC)</h5>
                <p>
                    Hak akses ditetapkan secara baku oleh sistem dan divalidasi langsung di sisi backend pada setiap halaman dan aksi.
                </p>
            </div>
            <span class="badge bg-light text-dark border px-3 py-2">
                <i class="bi bi-lock-fill text-success me-1"></i> Kebijakan RBAC Tetap
            </span>
        </div>

        <div class="table-responsive">
            <table class="access-table">
                <thead>
                    <tr>
                        <th style="width:55px;">No.</th>
                        <th>Modul Sistem</th>
                        <th>Super Admin</th>
                        <th>Admin</th>
                        <th>Siswa / Orang Tua</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $no = 1; ?>
                    <?php foreach ($matrix as $mkey => $info): ?>
                        <tr>
                            <td><?= $no++; ?></td>
                            <td>
                                <strong><?= htmlspecialchars($info['label'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                <small class="d-block text-muted">Modul: <code><?= htmlspecialchars($mkey, ENT_QUOTES, 'UTF-8'); ?></code></small>
                            </td>
                            <?php foreach (['superadmin', 'admin', 'siswa_orang_tua'] as $rKey): ?>
                                <?php
                                $lvl = $info[$rKey] ?? 'none';
                                $meta = $level_meta[$lvl] ?? $level_meta['none'];
                                ?>
                                <td>
                                    <span class="permission-badge <?= $meta['class']; ?>">
                                        <i class="bi <?= $meta['icon']; ?> me-1"></i>
                                        <?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <!-- KETERANGAN -->
        <div class="legend">
            <h6>Keterangan Tingkat Kewenangan</h6>

            <div class="legend-items">
                <span>
                    <i class="legend-dot manage"></i>
                    <strong>Kelola Penuh:</strong> Tambah, lihat, ubah, verifikasi, dan hapus data
                </span>
                <span>
                    <i class="legend-dot monitor"></i>
                    <strong>Pantau:</strong> Melihat dan memantau data sistem
                </span>
                <span>
                    <i class="legend-dot view"></i>
                    <strong>Lihat:</strong> Melihat informasi sesuai kepemilikan akun
                </span>
                <span>
                    <i class="legend-dot none"></i>
                    <strong>Tidak Ada:</strong> Akses diblokir pada menu dan URL langsung
                </span>
            </div>
        </div>

    </div>

    <div class="access-note">
        <i class="bi bi-shield-check"></i>
        <div>
            <strong>Keamanan Berbasis Role (Backend Enforcement)</strong>
            <p>
                Setiap halaman dan endpoint backend memeriksa role pengguna melalui fungsi <code>require_permission()</code> dan <code>require_roles()</code>. Pengguna tidak dapat mengakses halaman di luar kewenangannya meskipun mencoba membuka URL secara langsung.
            </p>
        </div>
    </div>

</div>

<style>
.access-page {
    padding: 24px 28px 35px;
    background: #f5fbfa;
    min-height: calc(100vh - 140px);
}

.access-heading {
    margin-bottom: 23px;
}

.access-heading h3 {
    margin: 0 0 7px;
    color: #173b38;
    font-size: 22px;
    font-weight: 700;
}

.access-heading p {
    margin: 0;
    color: #718582;
    font-size: 13px;
}

.role-cards {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    margin-bottom: 22px;
}

.role-card {
    display: flex;
    align-items: flex-start;
    gap: 13px;
    padding: 19px;
    background: white;
    border: 1px solid #e4f0ed;
    border-radius: 14px;
}

.role-icon {
    width: 45px;
    height: 45px;
    min-width: 45px;
    display: flex;
    align-items: center;
    justify-content: center;
    border-radius: 12px;
    font-size: 21px;
}

.role-icon.super { background: #e8fdff; color: #287e72; }
.role-icon.admin { background: #eaf1ff; color: #4268a8; }
.role-icon.siswa { background: #eff8e9; color: #648b43; }

.role-card h5 {
    margin: 0 0 6px;
    color: #173b38;
    font-size: 13px;
    font-weight: 700;
}

.role-card p {
    margin: 0;
    color: #718582;
    font-size: 11px;
    line-height: 1.6;
}

.access-card {
    padding: 23px;
    background: white;
    border: 1px solid #e4f0ed;
    border-radius: 16px;
    box-shadow: 0 4px 18px rgba(31, 92, 81, .04);
}

.access-card-heading {
    margin-bottom: 20px;
}

.access-card-heading h5 {
    margin: 0 0 5px;
    color: #173b38;
    font-size: 16px;
    font-weight: 700;
}

.access-card-heading p {
    margin: 0;
    color: #718582;
    font-size: 12px;
}

.access-table {
    width: 100%;
    border-collapse: collapse;
    white-space: nowrap;
}

.access-table th {
    padding: 14px 12px;
    background: #f5fbfa;
    color: #52736c;
    font-size: 12px;
    text-align: left;
    border-bottom: 1px solid #e4f0ed;
}

.access-table td {
    padding: 13px 12px;
    color: #526b65;
    font-size: 12px;
    border-bottom: 1px solid #edf3f1;
    vertical-align: middle;
}

.access-table td strong {
    color: #173b38;
    font-weight: 600;
}

.permission-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 11px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
}

.permission-manage { background: #e3f7f1; color: #19735a; }
.permission-monitor { background: #e8fdff; color: #287e72; }
.permission-view { background: #edf2ff; color: #4968a5; }
.permission-none { background: #f1f3f3; color: #87938f; }

.legend {
    margin-top: 23px;
    padding-top: 18px;
    border-top: 1px solid #edf3f1;
}

.legend h6 {
    margin-bottom: 13px;
    color: #173b38;
    font-size: 12px;
    font-weight: 700;
}

.legend-items {
    display: flex;
    flex-wrap: wrap;
    gap: 14px 24px;
}

.legend-items span {
    display: flex;
    align-items: center;
    gap: 7px;
    color: #55766f;
    font-size: 11px;
}

.legend-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
}

.legend-dot.manage { background: #20765f; }
.legend-dot.monitor { background: #287e72; }
.legend-dot.view { background: #4968a5; }
.legend-dot.none { background: #aab4b0; }

.access-note {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    margin-top: 18px;
    padding: 17px;
    background: #e8fdff;
    border: 1px solid #d5f1ed;
    border-radius: 12px;
    color: #287e72;
}

.access-note > i { font-size: 20px; }
.access-note strong { display: block; margin-bottom: 4px; font-size: 13px; }
.access-note p { margin: 0; color: #55766f; font-size: 12px; line-height: 1.7; }

@media (max-width: 900px) {
    .role-cards { grid-template-columns: 1fr; }
}

@media (max-width: 768px) {
    .access-page { padding: 20px 15px; }
    .access-card { padding: 16px; }
}
</style>

<?php require_once $root . '/includes/footer.php'; ?>
