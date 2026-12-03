<?php
/**
 * Endpoint API & Aksi Notifikasi Terintegrasi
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

$isAjax = (
    !empty($_SERVER['HTTP_X_REQUESTED_WITH']) &&
    strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest'
) || (
    strpos((string)($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json') !== false
) || (
    ($_POST['response_type'] ?? $_GET['response_type'] ?? '') === 'json'
);

function notif_json_response(array $payload, int $status = 200): void {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $aksi = trim((string)($_GET['aksi'] ?? 'list'));
    if ($aksi === 'list') {
        sync_user_notifications($pdo, $userId, $userRole, $idSiswa);
        $items = get_user_notifications($pdo, $userId, $userRole, $idSiswa, 8, 0, 'all');
        $unread = get_unread_notification_count($pdo, $userId, $userRole, $idSiswa);

        $formatted = array_map(function ($n) {
            $meta = notification_category_meta($n['kategori'] ?? 'umum');
            return [
                'id_notifikasi' => (int)$n['id_notifikasi'],
                'judul'         => $n['judul'],
                'pesan'         => $n['pesan'],
                'kategori'      => $n['kategori'] ?? 'umum',
                'kategori_label'=> $meta['label'],
                'icon'          => $meta['icon'],
                'status_baca'   => $n['status_baca'],
                'is_unread'     => ($n['status_baca'] === 'Belum Dibaca'),
                'created_at'    => $n['created_at'],
                'waktu_format'  => format_tanggal($n['created_at']),
                'link_tujuan'   => !empty($n['link_tujuan']) ? base_url($n['link_tujuan']) : '',
            ];
        }, $items);

        notif_json_response([
            'success'      => true,
            'unread_count' => $unread,
            'items'        => $formatted,
        ]);
    }
    notif_json_response(['success' => false, 'message' => 'Aksi tidak dikenal.'], 400);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . base_url('modules/notifikasi/index.php'));
    exit;
}

$csrfPost = $_POST['csrf_token'] ?? '';
if (!is_string($csrfPost) || !hash_equals($_SESSION['csrf_notifikasi'], $csrfPost)) {
    if ($isAjax) {
        notif_json_response(['success' => false, 'message' => 'Token keamanan tidak valid.'], 403);
    }
    set_flash('danger', 'Permintaan tidak valid (token keamanan tidak cocok).');
    header('Location: ' . base_url('modules/notifikasi/index.php'));
    exit;
}

$aksi = trim((string)($_POST['aksi'] ?? ''));

if ($aksi === 'mark_read') {
    $idNotif = filter_var($_POST['id_notifikasi'] ?? null, FILTER_VALIDATE_INT);
    if (!$idNotif || $idNotif <= 0) {
        if ($isAjax) {
            notif_json_response(['success' => false, 'message' => 'ID notifikasi tidak valid.'], 400);
        }
        set_flash('danger', 'ID notifikasi tidak valid.');
        header('Location: ' . base_url('modules/notifikasi/index.php'));
        exit;
    }

    $changed = mark_notification_read($pdo, (int)$idNotif, $userId, $userRole, $idSiswa);
    $unread = get_unread_notification_count($pdo, $userId, $userRole, $idSiswa);

    if ($isAjax) {
        notif_json_response([
            'success'      => true,
            'changed'      => $changed,
            'unread_count' => $unread,
        ]);
    }

    set_flash('success', 'Notifikasi ditandai sudah dibaca.');
    header('Location: ' . base_url('modules/notifikasi/index.php'));
    exit;
}

if ($aksi === 'mark_all_read') {
    $updated = mark_all_notifications_read($pdo, $userId, $userRole, $idSiswa);
    $unread = get_unread_notification_count($pdo, $userId, $userRole, $idSiswa);

    if ($isAjax) {
        notif_json_response([
            'success'      => true,
            'updated'      => $updated,
            'unread_count' => $unread,
        ]);
    }

    set_flash('success', 'Seluruh notifikasi telah ditandai sudah dibaca.');
    header('Location: ' . base_url('modules/notifikasi/index.php'));
    exit;
}

if ($isAjax) {
    notif_json_response(['success' => false, 'message' => 'Aksi tidak valid.'], 400);
}
header('Location: ' . base_url('modules/notifikasi/index.php'));
exit;
