<?php
/**
 * Penjadwalan Otomatis CSP sudah langsung menyimpan ke database saat dijalankan.
 * File ini dipertahankan agar tautan lama tetap aman.
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_permission('penjadwalan', 'monitor');

set_flash('info', 'Penjadwalan otomatis CSP Backtracking sekarang langsung menyimpan hasil ke database saat dijalankan.');
header('Location: ' . base_url('modules/jadwal/index.php'));
exit;
