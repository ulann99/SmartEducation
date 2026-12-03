<?php
/**
 * HALAMAN SEMUA NOTIFIKASI
 * SMART EDUCATION PAREPARE
 */

$root = dirname(__DIR__, 2);

if (!defined('BASEPATH')) {
    define('BASEPATH', $root);
}

require_once $root . '/config/helper.php';
require_login();

$userId   = (int)($_SESSION['user_id'] ?? 0);
$userRole = (string)($_SESSION['role'] ?? '');
$idSiswa  = (int)($_SESSION['id_siswa'] ?? 0);

if (empty($_SESSION['csrf_notifikasi'])) {
    $_SESSION['csrf_notifikasi'] = bin2hex(random_bytes(32));
}

sync_user_notifications($pdo, $userId, $userRole, $idSiswa);

$filter = trim((string)($_GET['status'] ?? 'all'));
if (!in_array($filter, ['all', 'unread', 'read'], true)) {
    $filter = 'all';
}

$reqPage = (int)($_GET['page'] ?? 1);
$perPage = 12;
$totalRows = count_user_notifications($pdo, $userId, $userRole, $idSiswa, $filter);
$pg = paginate_params($totalRows, $perPage, $reqPage);

$notifList = get_user_notifications($pdo, $userId, $userRole, $idSiswa, $pg['per_page'], $pg['offset'], $filter);
$unreadCount = get_unread_notification_count($pdo, $userId, $userRole, $idSiswa);

$current_page = 'notifikasi';
$page_title   = 'Semua Notifikasi';

require_once $root . '/includes/header.php';
require_once $root . '/includes/sidebar.php';
require_once $root . '/includes/navbar.php';
?>

<div class="container-fluid py-3 px-3 px-md-4" style="background:#f5fbfa;min-height:calc(100vh - 140px);color:#000000;">

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-4">
        <div>
            <h3 class="fw-bold mb-1" style="color:#000000;font-size:22px;">Pusat Notifikasi</h3>
            <p class="text-muted mb-0" style="font-size:13px;">
                Pantau seluruh pemberitahuan aktivitas sistem sesuai hak akses akun Anda.
            </p>
        </div>

        <?php if ($unreadCount > 0): ?>
            <form method="POST" action="<?= base_url('modules/notifikasi/aksi.php'); ?>">
                <input type="hidden" name="aksi" value="mark_all_read">
                <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_notifikasi'], ENT_QUOTES, 'UTF-8'); ?>">
                <button type="submit" class="btn fw-semibold px-3 py-2" style="background:#98EDE1;color:#000000;border:1px solid #76d8ca;border-radius:10px;">
                    <i class="bi bi-check2-all me-1"></i>
                    Tandai Semua Dibaca (<?= $unreadCount; ?>)
                </button>
            </form>
        <?php endif; ?>
    </div>

    <!-- FILTER TAB -->
    <div class="card border-0 shadow-sm mb-4" style="border-radius:14px;border:1px solid #e2efec !important;">
        <div class="card-body py-2 px-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div class="d-flex flex-wrap gap-2">
                <a href="?status=all" class="btn btn-sm <?= $filter === 'all' ? 'fw-bold' : 'btn-light'; ?>" style="<?= $filter === 'all' ? 'background:#98EDE1;color:#000000;border:1px solid #76d8ca;' : 'color:#000000;'; ?>">
                    Semua
                </a>
                <a href="?status=unread" class="btn btn-sm <?= $filter === 'unread' ? 'fw-bold' : 'btn-light'; ?>" style="<?= $filter === 'unread' ? 'background:#98EDE1;color:#000000;border:1px solid #76d8ca;' : 'color:#000000;'; ?>">
                    Belum Dibaca (<?= $unreadCount; ?>)
                </a>
                <a href="?status=read" class="btn btn-sm <?= $filter === 'read' ? 'fw-bold' : 'btn-light'; ?>" style="<?= $filter === 'read' ? 'background:#98EDE1;color:#000000;border:1px solid #76d8ca;' : 'color:#000000;'; ?>">
                    Sudah Dibaca
                </a>
            </div>
            <span class="small text-muted">Menampilkan <?= count($notifList); ?> dari <?= $totalRows; ?> notifikasi</span>
        </div>
    </div>

    <!-- DAFTAR NOTIFIKASI -->
    <div class="card border-0 shadow-sm" style="border-radius:16px;border:1px solid #e2efec !important;">
        <div class="card-body p-0">
            <?php if (!empty($notifList)): ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($notifList as $nf): ?>
                        <?php
                        $isUnread = ($nf['status_baca'] === 'Belum Dibaca');
                        $meta = notification_category_meta($nf['kategori'] ?? 'umum');
                        $targetUrl = !empty($nf['link_tujuan']) ? base_url($nf['link_tujuan']) : '';
                        ?>
                        <div
                            class="list-group-item p-3 p-md-4 notif-page-item <?= $isUnread ? 'notif-page-unread' : ''; ?>"
                            data-id="<?= (int)$nf['id_notifikasi']; ?>"
                            style="<?= $isUnread ? 'background:#E8FDFF;border-left:4px solid #287e72;' : 'background:#ffffff;'; ?>"
                        >
                            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-3">
                                <div class="d-flex align-items-start gap-3 flex-grow-1">
                                    <div class="rounded-3 d-flex align-items-center justify-content-center flex-shrink-0" style="width:44px;height:44px;background:<?= $isUnread ? '#98EDE1' : '#f1f5f4'; ?>;color:#000000;font-size:18px;">
                                        <i class="bi <?= htmlspecialchars($meta['icon'], ENT_QUOTES, 'UTF-8'); ?>"></i>
                                    </div>
                                    <div>
                                        <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                                            <span class="badge <?= htmlspecialchars($meta['badge'], ENT_QUOTES, 'UTF-8'); ?>"><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?></span>
                                            <span class="badge notif-status-badge <?= $isUnread ? 'bg-danger' : 'bg-secondary-subtle text-dark border'; ?>">
                                                <?= htmlspecialchars($nf['status_baca'], ENT_QUOTES, 'UTF-8'); ?>
                                            </span>
                                            <small class="text-muted">
                                                <i class="bi bi-clock me-1"></i>
                                                <?= format_tanggal($nf['created_at']); ?>
                                            </small>
                                        </div>
                                        <h6 class="mb-1 <?= $isUnread ? 'fw-bold' : 'fw-semibold'; ?>" style="color:#000000;">
                                            <?= htmlspecialchars($nf['judul'], ENT_QUOTES, 'UTF-8'); ?>
                                        </h6>
                                        <p class="mb-0 small" style="color:#000000;line-height:1.6;">
                                            <?= htmlspecialchars($nf['pesan'], ENT_QUOTES, 'UTF-8'); ?>
                                        </p>
                                    </div>
                                </div>

                                <div class="d-flex flex-wrap gap-2 flex-shrink-0">
                                    <button
                                        type="button"
                                        class="btn btn-sm fw-semibold btn-open-notif-detail"
                                        style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;"
                                        data-id="<?= (int)$nf['id_notifikasi']; ?>"
                                        data-judul="<?= htmlspecialchars($nf['judul'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-pesan="<?= htmlspecialchars($nf['pesan'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-kategori="<?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-waktu="<?= htmlspecialchars(format_tanggal($nf['created_at']), ENT_QUOTES, 'UTF-8'); ?>"
                                        data-status="<?= htmlspecialchars($nf['status_baca'], ENT_QUOTES, 'UTF-8'); ?>"
                                        data-link="<?= htmlspecialchars($targetUrl, ENT_QUOTES, 'UTF-8'); ?>"
                                        data-unread="<?= $isUnread ? '1' : '0'; ?>"
                                    >
                                        <i class="bi bi-eye me-1"></i>
                                        Detail
                                    </button>

                                    <?php if ($isUnread): ?>
                                        <form method="POST" action="<?= base_url('modules/notifikasi/aksi.php'); ?>" class="d-inline form-mark-read-page">
                                            <input type="hidden" name="aksi" value="mark_read">
                                            <input type="hidden" name="id_notifikasi" value="<?= (int)$nf['id_notifikasi']; ?>">
                                            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_notifikasi'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" class="btn btn-sm btn-outline-success fw-semibold">
                                                <i class="bi bi-check2 me-1"></i>
                                                Tandai Dibaca
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php if ($pg['total_rows'] > $pg['per_page']): ?>
                    <?= render_pagination($pg['total_rows'], $pg['per_page'], $pg['current'], ['status' => $filter]); ?>
                <?php endif; ?>
            <?php else: ?>
                <div class="text-center py-5">
                    <div class="mb-3" style="font-size:36px;color:#287e72;"><i class="bi bi-bell-slash"></i></div>
                    <h6 class="fw-bold" style="color:#000000;">Belum Ada Notifikasi</h6>
                    <p class="text-muted small mb-0">Tidak ada pemberitahuan pada kategori ini saat ini.</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<?php require_once $root . '/includes/footer.php'; ?>
