<?php
/**
 * Shared Notification Detail Modal & AJAX Interaction Script
 * SMART EDUCATION PAREPARE
 */

if (empty($_SESSION['csrf_notifikasi'])) {
    $_SESSION['csrf_notifikasi'] = bin2hex(random_bytes(32));
}
$notifApiUrl  = base_url('modules/notifikasi/aksi.php');
$notifCsrf    = $_SESSION['csrf_notifikasi'];
?>

<!-- MODAL DETAIL NOTIFIKASI -->
<div class="modal fade" id="modalDetailNotifikasi" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4" style="color:#000000;">
            <div class="modal-header" style="background:#98EDE1;">
                <h5 class="modal-title fw-bold d-flex align-items-center gap-2" style="color:#000000;font-size:16px;">
                    <i class="bi bi-bell-fill"></i>
                    <span>Detail Notifikasi</span>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <span class="badge rounded-pill px-3 py-2" id="detNotifKategori" style="background:#E8FDFF;color:#000000;border:1px solid #98EDE1;">Informasi</span>
                    <span class="badge bg-success-subtle text-success border" id="detNotifStatus">Sudah Dibaca</span>
                </div>
                <h6 class="fw-bold mb-2" id="detNotifJudul" style="color:#000000;font-size:16px;">-</h6>
                <div class="small text-muted mb-3">
                    <i class="bi bi-clock me-1"></i>
                    <span id="detNotifWaktu">-</span>
                </div>
                <div class="p-3 rounded-3" style="background:#f8fcfb;border:1px solid #e2efec;color:#000000;line-height:1.7;" id="detNotifPesan">
                    -
                </div>
            </div>
            <div class="modal-footer border-top d-flex justify-content-between">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Tutup</button>
                <a href="#" id="detNotifLink" class="btn fw-semibold d-none" style="background:#287e72;color:#ffffff;">
                    <i class="bi bi-box-arrow-up-right me-1"></i>
                    Buka Halaman Terkait
                </a>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    var notifApiUrl = <?= json_encode($notifApiUrl); ?>;
    var notifCsrf   = <?= json_encode($notifCsrf); ?>;

    function updateBadgeCount(newCount) {
        newCount = Math.max(0, parseInt(newCount || 0, 10));
        var badge = document.getElementById('notifBadgeCount');
        var headerCount = document.getElementById('notifHeaderUnread');
        var btnAll = document.getElementById('btnMarkAllNotifRead');

        if (badge) {
            badge.textContent = newCount > 99 ? '99+' : String(newCount);
            if (newCount > 0) {
                badge.classList.remove('d-none');
            } else {
                badge.classList.add('d-none');
            }
        }
        if (headerCount) {
            headerCount.textContent = newCount + ' Belum Dibaca';
        }
        if (btnAll && newCount === 0) {
            btnAll.classList.add('d-none');
        }
    }

    function markItemReadDom(notifId) {
        document.querySelectorAll('.notif-dropdown-item[data-id="' + notifId + '"]').forEach(function (el) {
            el.setAttribute('data-unread', '0');
            el.setAttribute('data-status', 'Sudah Dibaca');
            el.classList.remove('notif-unread');
            el.style.background = '#ffffff';
            var dot = el.querySelector('.notif-unread-dot');
            if (dot) dot.classList.add('d-none');
            var title = el.querySelector('.notif-item-title');
            if (title) {
                title.classList.remove('fw-bold');
                title.classList.add('fw-medium');
            }
            var stBadge = el.querySelector('.notif-item-status');
            if (stBadge) {
                stBadge.textContent = 'Sudah Dibaca';
                stBadge.className = 'badge bg-light text-muted border notif-item-status';
            }
        });

        document.querySelectorAll('.notif-page-item[data-id="' + notifId + '"]').forEach(function (el) {
            el.classList.remove('notif-page-unread');
            el.style.background = '#ffffff';
            el.style.borderLeft = '';
            var stBadge = el.querySelector('.notif-status-badge');
            if (stBadge) {
                stBadge.textContent = 'Sudah Dibaca';
                stBadge.className = 'badge notif-status-badge bg-secondary-subtle text-dark border';
            }
            var markForm = el.querySelector('.form-mark-read-page');
            if (markForm) markForm.remove();
            var btnDet = el.querySelector('.btn-open-notif-detail');
            if (btnDet) {
                btnDet.setAttribute('data-unread', '0');
                btnDet.setAttribute('data-status', 'Sudah Dibaca');
            }
        });
    }

    function sendNotifAction(aksi, extraParams, callback) {
        var body = new URLSearchParams();
        body.append('aksi', aksi);
        body.append('csrf_token', notifCsrf);
        body.append('response_type', 'json');
        if (extraParams) {
            Object.keys(extraParams).forEach(function (k) {
                body.append(k, extraParams[k]);
            });
        }

        fetch(notifApiUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8',
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: body.toString(),
            credentials: 'same-origin'
        })
        .then(function (res) { return res.json(); })
        .then(function (data) {
            if (callback) callback(data);
        })
        .catch(function (err) {
            console.error('Notification error:', err);
        });
    }

    function openNotifModalFromDataset(el) {
        var id       = el.getAttribute('data-id') || '';
        var judul    = el.getAttribute('data-judul') || 'Notifikasi';
        var pesan    = el.getAttribute('data-pesan') || '';
        var kategori = el.getAttribute('data-kategori') || 'Informasi';
        var waktu    = el.getAttribute('data-waktu') || '-';
        var link     = el.getAttribute('data-link') || '';
        var isUnread = el.getAttribute('data-unread') === '1';

        document.getElementById('detNotifJudul').textContent = judul;
        document.getElementById('detNotifPesan').textContent = pesan;
        document.getElementById('detNotifKategori').textContent = kategori;
        document.getElementById('detNotifWaktu').textContent = waktu;

        var stEl = document.getElementById('detNotifStatus');
        stEl.textContent = 'Sudah Dibaca';
        stEl.className = 'badge bg-success-subtle text-success border';

        var linkEl = document.getElementById('detNotifLink');
        if (link && link !== '#') {
            linkEl.setAttribute('href', link);
            linkEl.classList.remove('d-none');
        } else {
            linkEl.classList.add('d-none');
        }

        var modalEl = document.getElementById('modalDetailNotifikasi');
        if (modalEl && typeof bootstrap !== 'undefined') {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }

        if (isUnread && id) {
            sendNotifAction('mark_read', { id_notifikasi: id }, function (res) {
                if (res && res.success) {
                    markItemReadDom(id);
                    updateBadgeCount(res.unread_count);
                }
            });
        }
    }

    document.addEventListener('click', function (e) {
        var item = e.target.closest('.notif-dropdown-item, .btn-open-notif-detail');
        if (item) {
            e.preventDefault();
            openNotifModalFromDataset(item);
            return;
        }

        var btnAll = e.target.closest('#btnMarkAllNotifRead');
        if (btnAll) {
            e.preventDefault();
            sendNotifAction('mark_all_read', {}, function (res) {
                if (res && res.success) {
                    document.querySelectorAll('.notif-dropdown-item[data-unread="1"]').forEach(function (el) {
                        markItemReadDom(el.getAttribute('data-id'));
                    });
                    updateBadgeCount(0);
                }
            });
        }
    });
});
</script>
