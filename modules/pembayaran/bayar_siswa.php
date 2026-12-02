<?php
/**
 * Redirect Pembayaran Siswa ke Portal Siswa Terintegrasi
 * SMART EDUCATION PAREPARE
 */

define('BASEPATH', dirname(dirname(__DIR__)));
require_once BASEPATH . '/config/helper.php';
require_roles(['siswa', 'siswa_orang_tua']);

header('Location: ' . base_url('portal_siswa/dashboard_siswa.php?menu=pembayaran'));
exit;
