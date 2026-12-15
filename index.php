<?php
$pageTitle = "Smart Education Parepare";

$paketList = [];

// Ambil data live dari database secara aman tanpa menghentikan render halaman jika DB offline
try {
    mysqli_report(MYSQLI_REPORT_OFF);
    $connLanding = @mysqli_connect("localhost", "root", "", "smart_education");
    if ($connLanding) {
        mysqli_set_charset($connLanding, "utf8mb4");

        $resPaket = @mysqli_query($connLanding, "
            SELECT id_paket, nama_paket, jenjang, harga, deskripsi
            FROM paket_belajar
            WHERE status = 'aktif'
            ORDER BY FIELD(jenjang, 'TK', 'SD', 'SMP', 'SMA', 'Semua'), harga ASC
        ");
        if ($resPaket) {
            while ($row = mysqli_fetch_assoc($resPaket)) {
                $paketList[] = $row;
            }
            mysqli_free_result($resPaket);
        }

        mysqli_close($connLanding);
    }
} catch (Throwable $e) {
    // Gunakan fallback default
}

if (empty($paketList)) {
    $paketList = [
        [
            'nama_paket' => 'Calistung Reguler',
            'jenjang' => 'TK',
            'harga' => 190000,
            'deskripsi' => 'Membantu anak membaca, menulis, dan berhitung sejak dini dengan metode yang ceria dan bertahap.',
        ],
        [
            'nama_paket' => 'Paket 2 Mapel SD',
            'jenjang' => 'SD',
            'harga' => 200000,
            'deskripsi' => 'Pendampingan 2 mata pelajaran inti sekolah dasar untuk memperkuat pemahaman konsep dan latihan soal.',
        ],
         [
            'nama_paket' => 'Paket 3 Mapel SD',
            'jenjang' => 'SD',
            'harga' => 310000,
            'deskripsi' => 'Pendampingan 3 mata pelajaran inti sekolah dasar untuk memperkuat pemahaman konsep dan latihan soal.',
        ],
        [
            'nama_paket' => 'Paket 3 Mapel SMP',
            'jenjang' => 'SMP',
            'harga' => 380000,
            'deskripsi' => 'Bimbingan terstruktur 3 mata pelajaran tingkat SMP bersama tutor berpengalaman.',
        ],
        [
            'nama_paket' => 'Paket 2 Mapel SMP',
            'jenjang' => 'SMP',
            'harga' => 225000,
            'deskripsi' => 'Bimbingan terstruktur 2 mata pelajaran tingkat SMP bersama tutor berpengalaman.',
        ],
        [
            'nama_paket' => 'Paket Privat SMP',
            'jenjang' => 'SMP',
            'harga' => 395000,
            'deskripsi' => 'Pendampingan belajar lebih personal sesuai tempo dan kebutuhan belajar siswa.',
        ],
        [
            'nama_paket' => 'Paket 3 Mapel SMA',
            'jenjang' => 'SMA',
            'harga' => 480000,
            'deskripsi' => 'Pendalaman materi SMA dan persiapan ujian sekolah dengan metode pembelajaran terarah.',
        ],
        [
            'nama_paket' => 'Paket 2 Mapel SMA',
            'jenjang' => 'SMA',
            'harga' => 290000,
            'deskripsi' => 'Pendalaman materi SMA dan persiapan ujian sekolah dengan metode pembelajaran terarah.',
        ],
        [
            'nama_paket' => 'Paket Privat SD',
            'jenjang' => 'SD',
            'harga' => 340000,
            'deskripsi' => 'Pendampingan belajar lebih personal sesuai tempo dan kebutuhan belajar siswa.',
        ],
        [
            'nama_paket' => 'Paket Privat Plus SD',
            'jenjang' => 'SD',
            'harga' => 380000,
            'deskripsi' => 'Pendampingan belajar lebih personal sesuai tempo dan kebutuhan belajar siswa berkebutuhan khusus.',
        ],
        [
            'nama_paket' => 'Paket Anak Sholeh',
            'jenjang' => 'Semua',
            'harga' => 50000,
            'deskripsi' => 'Program pembinaan karakter dan keagamaan untuk melengkapi pembelajaran akademik siswa.',
        ],
    ];
}

function landing_e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, "UTF-8");
}

function landing_rupiah($angka): string
{
    return "Rp " . number_format((float)$angka, 0, ",", ".");
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Smart Education Parepare - Bimbingan belajar terarah untuk TK, SD, SMP, dan SMA di Kota Parepare.">

    <title><?= landing_e($pageTitle); ?></title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="assets/css/style.css">

    <style>
        /* Hilangkan strip hijau tua di atas navbar */
        .top-strip {
            display: none !important;
        }

        /* Navbar menghilang saat scroll ke bawah dan muncul saat scroll ke atas */
        .site-header {
            position: sticky !important;
            top: 0 !important;
            z-index: 1000 !important;
            width: 100%;
            padding-top: 10px !important;
            padding-bottom: 10px !important;
            min-height: 0 !important;
            transition: transform 0.3s ease-in-out;
        }

        .site-header.navbar-hidden {
            transform: translateY(-100%);
        }

        /* Pertahankan ukuran font navigasi */
        .main-nav a {
            font-size: 1.05rem !important;
        }

        /* Emoji pada ilustrasi portal */
        .art-badge-pill,
        .art-emblem,
        .art-feature-pills span {
            align-items: center;
        }

        .art-badge-pill > span:first-child {
            display: inline-flex;
            margin-right: 7px;
            font-size: 1.15em;
        }

        .art-emblem > span {
            display: inline-block;
            font-size: clamp(2.6rem, 5vw, 4rem);
            line-height: 1;
        }

        .art-feature-pills > span > span {
            display: inline-block;
            margin-right: 5px;
            font-size: 1.05em;
        }

        /* Filter jenjang paket belajar */
        .program-filters {
            display: flex;
            flex-wrap: wrap;
            justify-content: center;
            align-items: center;
            gap: 10px;
            margin: 26px auto 34px;
        }

        .program-filters .filter-chip {
            appearance: none;
            border: 1px solid #b9e8e2;
            border-radius: 999px;
            background: #fff;
            color: #173f3a;
            padding: 10px 19px;
            font: inherit;
            font-size: .96rem;
            font-weight: 600;
            line-height: 1.2;
            cursor: pointer;
            transition: background .2s ease, color .2s ease, border-color .2s ease, transform .2s ease;
        }

        .program-filters .filter-chip:hover {
            border-color: #168879;
            background: #e8fbf8;
            transform: translateY(-1px);
        }

        .program-filters .filter-chip.active {
            border-color: #168879;
            background: #168879;
            color: #fff;
        }

        .program-filters .filter-chip:focus-visible {
            outline: 3px solid rgba(22, 136, 121, .25);
            outline-offset: 3px;
        }

        /* Kartu yang tidak sesuai filter tidak mengambil ruang layout */
        .program-card[hidden] {
            display: none !important;
        }

        /* Kurangi ruang kosong sebelum judul Paket Belajar */
        .programs-section {
            padding-top: clamp(54px, 6vw, 76px) !important;
        }

        .programs-section .section-heading {
            margin-top: 0 !important;
        }

        /* Sejajarkan tombol Daftar dan Login dengan lebar yang konsisten */
        .cta-actions {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 10px !important;
        }

        .cta-actions .button {
            width: min(100%, 256px);
            min-height: 68px;
            justify-content: center;
            margin: 0 !important;
            box-sizing: border-box;
        }

        @media (max-width: 768px) {
            .main-nav a {
                font-size: 1rem !important;
            }

            .program-filters {
                gap: 8px;
                margin: 22px auto 28px;
            }

            .program-filters .filter-chip {
                padding: 9px 14px;
                font-size: .9rem;
            }

            .cta-actions {
                align-items: center;
                gap: 10px !important;
            }

            .cta-actions .button {
                width: min(100%, 256px);
            }
        }

        /* Rapikan ilustrasi portal pada hero */
        .hero-art {
            position: relative;
            isolation: isolate;
            display: flex;
            align-items: center;
            justify-content: center;
            min-width: 0;
            padding: 34px 30px;
        }

        .art-main {
            position: relative;
            z-index: 2;
            width: min(100%, 420px);
            min-height: 410px;
            box-sizing: border-box;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            gap: 15px;
            padding: 42px 30px 38px;
            text-align: center;
            transform: none !important;
        }

        .art-window-top {
            display: none !important;
        }

        .art-badge-pill {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 9px;
            max-width: 100%;
            margin: 0 auto;
            white-space: nowrap;
            text-align: center;
            line-height: 1.35;
        }

        .art-badge-pill > span:first-child {
            flex: 0 0 auto;
            margin: 0;
        }

        .art-emblem {
            display: flex;
            align-items: center;
            justify-content: center;
            width: 100%;
            margin: 0;
        }

        .art-emblem > span {
            font-size: clamp(3.2rem, 5vw, 4.2rem);
        }

        .art-feature-pills {
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 10px 16px;
            width: 100%;
            margin: 0;
        }

        .art-feature-pills > span {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 7px;
            white-space: nowrap;
            margin: 0;
            line-height: 1.4;
        }

        .art-feature-pills > span > span {
            flex: 0 0 auto;
            margin: 0;
        }

        .art-caption {
            width: 100%;
            max-width: 340px;
            box-sizing: border-box;
            margin: 0 auto;
            padding: 19px 18px;
            text-align: center;
        }

        .art-caption strong,
        .art-caption small {
            display: block;
            text-align: center;
        }

        .art-card {
            position: absolute;
            z-index: 3;
            display: flex;
            align-items: center;
            gap: 12px;
            box-sizing: border-box;
            max-width: 230px;
            padding: 15px 18px;
        }

        .card-note {
            top: 8%;
            left: 0;
            transform: rotate(-3deg);
        }

        .card-score {
            right: 0;
            bottom: 8%;
            transform: rotate(0);
        }

        .card-note > span:last-child,
        .card-score > span:last-child {
            min-width: 0;
        }

        .card-note > span:last-child,
        .card-score strong,
        .card-score small {
            line-height: 1.35;
        }

        .card-score strong,
        .card-score small {
            display: block;
        }

        @media (max-width: 768px) {
            .hero-art {
                padding: 54px 12px 58px;
            }

            .art-main {
                width: min(100%, 390px);
                min-height: 360px;
                padding: 38px 20px 30px;
                gap: 13px;
            }

            .art-badge-pill {
                white-space: normal;
                font-size: .98rem;
            }

            .art-feature-pills {
                gap: 8px 12px;
            }

            .art-feature-pills > span {
                white-space: normal;
                font-size: .94rem;
            }

            .art-caption {
                max-width: 100%;
                padding: 16px 12px;
            }

            .art-card {
                max-width: 190px;
                padding: 12px 14px;
                gap: 9px;
            }

            .card-note {
                top: 1%;
                left: 2%;
            }

            .card-score {
                right: 2%;
                bottom: 1%;
            }
        }

        @media (max-width: 420px) {
            .hero-art {
                padding-left: 4px;
                padding-right: 4px;
            }

            .art-main {
                min-height: 340px;
                padding-left: 14px;
                padding-right: 14px;
            }

            .art-card {
                max-width: 165px;
                padding: 10px 11px;
                font-size: .82rem;
            }
        }

        /* FAQ SECTION */
        .faq-section {
            background: #f8fefd;
            border-top: 1px solid #e6f4f2;
        }

        .faq-container {
            width: min(880px, 100%);
            margin: 0 auto;
            display: grid;
            gap: 14px;
        }

        .faq-item {
            background: #ffffff;
            border: 1px solid #dcefec;
            border-radius: 18px;
            overflow: hidden;
            transition: border-color .22s ease, box-shadow .22s ease;
        }

        .faq-item.is-open {
            border-color: #168879;
            box-shadow: 0 12px 30px rgba(23, 83, 75, 0.08);
        }

        .faq-question {
            width: 100%;
            border: 0;
            background: transparent;
            padding: 20px 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
            text-align: left;
            font-family: inherit;
            font-size: 15px;
            font-weight: 800;
            color: #153d39;
            cursor: pointer;
            transition: background .2s ease, color .2s ease;
        }

        .faq-question:hover {
            background: #f2fcfb;
        }

        .faq-question:focus-visible {
            outline: 3px solid rgba(22, 136, 121, .28);
            outline-offset: -3px;
        }

        .faq-question-text {
            display: flex;
            align-items: center;
            gap: 12px;
            min-width: 0;
        }

        .faq-tag {
            flex: 0 0 auto;
            padding: 4px 10px;
            border-radius: 999px;
            background: #e8fdff;
            border: 1px solid #c3ece6;
            color: #176d63;
            font-size: 11px;
            font-weight: 800;
            letter-spacing: .02em;
        }

        .faq-icon {
            flex: 0 0 32px;
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: #effbf9;
            color: #168879;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 15px;
            transition: transform .25s ease, background .25s ease, color .25s ease;
        }

        .faq-item.is-open .faq-icon {
            background: #168879;
            color: #ffffff;
            transform: rotate(180deg);
        }

        .faq-answer-wrap {
            display: grid;
            grid-template-rows: 0fr;
            transition: grid-template-rows .26s ease;
        }

        .faq-item.is-open .faq-answer-wrap {
            grid-template-rows: 1fr;
        }

        .faq-answer-inner {
            overflow: hidden;
        }

        .faq-answer {
            padding: 0 24px 20px 24px;
            color: #53615f;
            font-size: 14px;
            line-height: 1.8;
            border-top: 1px solid #eef7f5;
            padding-top: 14px;
            margin-top: 0;
        }

        @media (max-width: 760px) {
            .faq-question {
                padding: 16px 18px;
                font-size: 14px;
            }

            .faq-question-text {
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }

            .faq-answer {
                padding: 12px 18px 18px 18px;
                font-size: 13px;
            }
        }

    </style>
    <script src="assets/js/script.js" defer></script>
</head>

<body>

<!-- TOP STRIP -->
<div class="top-strip">
    <span><i class="bi bi-mortarboard-fill"></i> SMART EDUCATION PAREPARE · Bimbingan Belajar Terarah untuk TK, SD, SMP &amp; SMA</span>
</div>

<!-- HEADER -->
<header class="site-header" id="siteHeader">

    <a class="brand" href="#beranda">
        <span class="brand-mark">
            <img src="assets/images/logo.png" alt="Logo Smart Education">
        </span>
        <span class="brand-copy">
            <strong>SMART EDUCATION</strong>
            <small>PAREPARE</small>
        </span>
    </a>

    <nav class="main-nav" id="mainNav" aria-label="Navigasi utama">
        <a class="active" href="#beranda">Beranda</a>
        <a href="#tentang">Tentang Kami</a>
        <a href="#program">Paket Belajar</a>
        <a href="#keunggulan">Keunggulan</a>
        <a href="#kontak">Kontak</a>
    </nav>

    <div class="header-actions">
        <a class="button button-outline" href="modules/auth/login.php">
            <i class="bi bi-box-arrow-in-right"></i>
            <span>Login</span>
        </a>

        <a class="button button-dark" href="modules/auth/register.php">
            <span>Daftar</span>
            <i class="bi bi-arrow-right"></i>
        </a>

        <button type="button"
                class="menu-toggle"
                aria-label="Buka menu navigasi"
                aria-controls="mainNav"
                aria-expanded="false">
            <span></span>
            <span></span>
            <span></span>
        </button>
    </div>

</header>

<main>

    <!-- HERO SECTION -->
    <section class="hero" id="beranda">

        <div class="hero-bg-shape shape-one"></div>
        <div class="hero-bg-shape shape-two"></div>

        <div class="hero-inner">

            <div class="hero-copy">

                <span class="eyebrow">
        
                BIMBINGAN BELAJAR SMART EDUCATION
                </span>

                <h1>
                    Belajar Lebih Mudah,
                    <span>Raih Masa Depan Cerah!</span>
                </h1>

                <p class="hero-description">
                    Temukan pengalaman belajar yang nyaman, terarah, dan terpantau.
                    Kembangkan potensi akademik siswa TK, SD, SMP, hingga SMA
                    bersama tutor terbaik di Smart Education Parepare.
                </p>

                <div class="hero-actions">
                    <a class="button button-dark button-large" href="modules/auth/register.php">
                        <span>Daftar Sekarang</span>
                        <i class="bi bi-arrow-right"></i>
                    </a>

                    <a class="button button-outline button-large" href="#program">
                        <i class="bi bi-journal-bookmark"></i>
                        <span>Lihat Paket Belajar</span>
                    </a>
                </div>



            </div>

            <!-- ILUSTRASI HERO -->
            <div class="hero-art">

                <div class="art-orbit orbit-one"></div>
                <div class="art-orbit orbit-two"></div>

                <div class="art-card card-note">
                    <span class="mini-icon"><i class="bi bi-calendar2-check"></i></span>
                    <span>Jadwal Terstruktur</span>
                </div>

                <div class="art-main">

                    <div class="art-window-top">
                        <i></i>
                        <i></i>
                        <i></i>
                    </div>

                    <div class="art-badge-pill">
                        <span aria-hidden="true">✨</span>
                        Portal Siswa &amp; Orang Tua
                    </div>

                    <div class="art-emblem" aria-label="Bimbingan belajar">
                        <span aria-hidden="true">🎓</span>
                    </div>

                    <div class="art-feature-pills">
                        <span><span aria-hidden="true">☑️</span> Reguler &amp; Privat</span>
                        <span><span aria-hidden="true">🧾</span> Cek Tagihan Online</span>
                    </div>

                    <div class="art-caption">
                        <strong>Waktunya Berkembang!</strong>
                        <small>Langkah terarah menuju prestasi terbaik</small>
                    </div>

                </div>

            </div>

        </div>

        <div class="hero-bottom-wave"></div>

    </section>

    <!-- KEUNGGULAN SINGKAT -->
    <section class="quick-benefits" aria-label="Keunggulan singkat">

        <article class="quick-item">
            <span class="quick-icon"><i class="bi bi-book-half"></i></span>
            <span>
                <strong>Belajar Terarah</strong>
                <small>Materi sesuai jenjang &amp; kebutuhan</small>
            </span>
        </article>

        <article class="quick-item">
            <span class="quick-icon"><i class="bi bi-person-workspace"></i></span>
            <span>
                <strong>Pendampingan Tutor</strong>
                <small>Dibimbing tutor berpengalaman</small>
            </span>
        </article>

        <article class="quick-item">
            <span class="quick-icon"><i class="bi bi-laptop"></i></span>
            <span>
                <strong>Portal Terintegrasi</strong>
                <small>Pantau jadwal, tagihan &amp; pembayaran</small>
            </span>
        </article>

    </section>

    <!-- TENTANG KAMI -->
    <section class="section about-section" id="tentang">

        <div class="section-heading">
            <span class="section-kicker">TENTANG KAMI</span>
            <h2>
                Tempat Belajar untuk
                <span>Tumbuh dan Berprestasi</span>
            </h2>
            <p>
                Smart Education Parepare hadir untuk mendukung proses belajar siswa
                melalui pendampingan personal, jadwal teratur, dan lingkungan belajar yang positif.
            </p>
        </div>

        <div class="about-grid">

            <div class="about-visual">
                <div class="about-visual-inner">
                    <span class="about-big-icon"><i class="bi bi-backpack2-fill"></i></span>

                    <span class="floating-bubble bubble-one">
                        <i class="bi bi-chat-heart-fill"></i> Ayo Belajar!
                    </span>

                    <span class="floating-bubble bubble-two">
                        <i class="bi bi-stars"></i>
                    </span>
                </div>
            </div>

            <div class="about-content">
                <h3>Setiap anak punya potensi untuk berkembang.</h3>

                <p>
                    Kami percaya bahwa proses belajar yang baik dimulai dari pemahaman konsep,
                    pendampingan yang sabar, dan semangat untuk terus mencoba. Smart Education
                    menjadi ruang bagi siswa untuk membangun kepercayaan diri dan meraih hasil belajar optimal.
                </p>

                <ul class="check-list">
                    <li>
                        <span><i class="bi bi-check-lg"></i></span>
                        Suasana belajar yang nyaman dan kondusif
                    </li>
                    <li>
                        <span><i class="bi bi-check-lg"></i></span>
                        Pilihan kelas Reguler maupun Privat sesuai kebutuhan
                    </li>
                    <li>
                        <span><i class="bi bi-check-lg"></i></span>
                        Kemudahan pantau jadwal dan tagihan lewat Portal Siswa
                    </li>
                </ul>

                <div class="about-actions">
                    <a class="button button-dark" href="modules/auth/register.php">
                        <span>Mulai Daftar</span>
                        <i class="bi bi-arrow-right"></i>
                    </a>
                    <a class="button button-soft" href="#kontak">
                        Hubungi Kami
                    </a>
                </div>
            </div>

        </div>

    </section>

    <!-- PROGRAM & PAKET BELAJAR -->
    <section class="section programs-section" id="program">

        <div class="section-heading">
            <span class="section-kicker">PROGRAM &amp; PAKET BELAJAR</span>
            <h2>
                Pilih Paket Belajar
                <span>yang Tepat untukmu</span>
            </h2>
            <p>
                Tersedia beragam pilihan paket bimbingan belajar dari jenjang TK hingga SMA
                dengan biaya bulanan yang transparan.
            </p>
        </div>

        <!-- FILTER JENJANG -->
        <div class="program-filters" role="group" aria-label="Filter jenjang paket belajar">
            <button type="button" class="filter-chip active" data-jenjang="all" aria-pressed="true">Semua Jenjang</button>
            <button type="button" class="filter-chip" data-jenjang="TK" aria-pressed="false">TK</button>
            <button type="button" class="filter-chip" data-jenjang="SD" aria-pressed="false">SD</button>
            <button type="button" class="filter-chip" data-jenjang="SMP" aria-pressed="false">SMP</button>
            <button type="button" class="filter-chip" data-jenjang="SMA" aria-pressed="false">SMA</button>
            <button type="button" class="filter-chip" data-jenjang="Semua" aria-pressed="false">Umum / Semua</button>
        </div>

        <div class="program-grid" id="programGrid">
            <?php foreach ($paketList as $idx => $pkt): ?>
                <?php
                $jenjang = $pkt['jenjang'] ?? 'Semua';
                $iconMap = [
                    'TK' => ['bi-palette-fill', 'icon-yellow'],
                    'SD' => ['bi-book-fill', 'icon-mint'],
                    'SMP' => ['bi-journal-code', 'icon-blue'],
                    'SMA' => ['bi-mortarboard-fill', 'icon-mint'],
                    'Semua' => ['bi-stars', 'icon-yellow'],
                ];
                $iconClass = $iconMap[$jenjang][0] ?? 'bi-journal-bookmark-fill';
                $bgClass = $iconMap[$jenjang][1] ?? 'icon-mint';
                $isFeatured = ($idx === 1);
                ?>
                <article class="program-card <?= $isFeatured ? 'featured-card' : ''; ?>" data-jenjang="<?= landing_e($jenjang); ?>">
                    <div class="program-card-top">
                        <div class="program-icon <?= $bgClass; ?>">
                            <i class="bi <?= $iconClass; ?>"></i>
                        </div>
                        <span class="jenjang-pill"><?= landing_e($jenjang === 'Semua' ? 'Semua Jenjang' : 'Jenjang ' . $jenjang); ?></span>
                    </div>

                    <h3><?= landing_e($pkt['nama_paket']); ?></h3>

                    <div class="program-price">
                        <strong><?= landing_rupiah($pkt['harga']); ?></strong>
                        <span>/ bulan</span>
                    </div>

                    <p><?= landing_e($pkt['deskripsi'] ?: 'Pendampingan belajar intensif dan terarah bersama tutor Smart Education.'); ?></p>

                    <a href="modules/auth/register.php" class="program-cta">
                        <span>Daftar Paket Ini</span>
                        <i class="bi bi-arrow-right"></i>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>

    </section>

    <!-- KEUNGGULAN -->
    <section class="section advantage-section" id="keunggulan">

        <div class="advantage-intro">
            <span class="section-kicker">MENGAPA SMART EDUCATION?</span>
            <h2>
                Dukungan Belajar untuk
                <span>Setiap Langkahmu</span>
            </h2>
            <p>
                Kami memadukan pendampingan tutor berkualitas dengan sistem informasi terpadu
                agar siswa dan orang tua selalu mendapatkan layanan terbaik.
            </p>
        </div>

        <div class="advantage-list">

            <article>
                <span>01</span>
                <div>
                    <h3>Fokus pada Perkembangan Siswa</h3>
                    <p>
                        Materi dan pendekatan belajar disesuaikan dengan jenjang serta kemampuan masing-masing siswa.
                    </p>
                </div>
            </article>

            <article>
                <span>02</span>
                <div>
                    <h3>Jadwal &amp; Kelas Terkelola Rapi</h3>
                    <p>
                        Penjadwalan kelas, tutor, dan ruangan disusun secara sistematis sehingga kegiatan belajar berjalan lancar.
                    </p>
                </div>
            </article>

            <article>
                <span>03</span>
                <div>
                    <h3>Transparansi Tagihan &amp; Pembayaran</h3>
                    <p>
                        Siswa dan orang tua dapat memantau tagihan, mengunggah bukti bayar QRIS, serta mencetak kwitansi secara online.
                    </p>
                </div>
            </article>

        </div>

    </section>

    <!-- CALL TO ACTION -->
    <section class="cta-section">

        <div class="cta-copy">
            <span class="section-kicker">MULAI LANGKAHMU</span>
            <h2>Siap Belajar dan Berkembang Bersama Kami?</h2>
            <p>
                Daftarkan akun siswa sekarang untuk memilih paket belajar, jadwal, dan bergabung di Smart Education Parepare.
            </p>
        </div>

        <div class="cta-actions">
            <a class="button button-dark button-large" href="modules/auth/register.php">
                <span>Daftar Sekarang</span>
                <i class="bi bi-arrow-right"></i>
            </a>
            <a class="button button-outline button-large" href="modules/auth/login.php">
                <i class="bi bi-person-circle"></i>
                <span>Login Portal</span>
            </a>
        </div>

    </section>

    <!-- FAQ (PERTANYAAN YANG SERING DIAJUKAN) -->
    <section class="section faq-section" id="faq" aria-labelledby="faqHeading">

        <div class="section-heading">
            <span class="section-kicker">FAQ · BANTUAN CALON SISWA &amp; ORANG TUA</span>
            <h2 id="faqHeading">
                Pertanyaan yang
                <span>Sering Diajukan</span>
            </h2>
            <p>
                Temukan jawaban cepat seputar pendaftaran siswa baru, jenjang pendidikan, paket belajar,
                jadwal les, serta mekanisme pembayaran di Smart Education Parepare.
            </p>
        </div>

        <div class="faq-container" id="faqAccordion">
            <?php
            $faqItems = [
                [
                    'kategori' => 'Pendaftaran',
                    'tanya'    => 'Bagaimana cara mendaftarkan siswa baru di Smart Education Parepare?',
                    'jawab'    => 'Calon siswa atau orang tua dapat klik tombol Daftar pada halaman ini, lalu mengisi data akun, data siswa, data orang tua, memilih jenjang pendidikan, memilih paket belajar serta jadwal yang tersedia, dan mengunggah bukti status siswa aktif (format PNG, opsional saat pendaftaran). Setelah formulir dikirim, tim Admin akan memverifikasi pendaftaran dan penempatan kelas.',
                ],
                [
                    'kategori' => 'Jenjang Pendidikan',
                    'tanya'    => 'Jenjang pendidikan apa saja yang tersedia dan bagaimana kesesuaian paketnya?',
                    'jawab'    => 'Smart Education Parepare melayani bimbingan belajar untuk jenjang TK, SD, SMP, dan SMA. Saat melakukan pendaftaran, sistem secara otomatis hanya menampilkan paket belajar yang sesuai dengan jenjang pendidikan yang dipilih siswa agar materi belajar dan penempatan kelas tepat sasaran.',
                ],
                [
                    'kategori' => 'Paket Belajar',
                    'tanya'    => 'Apa perbedaan program Reguler dan Privat pada paket belajar?',
                    'jawab'    => 'Program Reguler dilaksanakan bersama siswa lain dalam kelompok kelas kecil yang kondusif sesuai kapasitas ruangan, sedangkan Program Privat memberikan pendampingan yang lebih personal sesuai kebutuhan dan tempo belajar masing-masing siswa. Pilihan paket lengkap beserta biaya bulanannya dapat dilihat pada bagian Paket Belajar di atas.',
                ],
                [
                    'kategori' => 'Jadwal Les',
                    'tanya'    => 'Bagaimana sistem penjadwalan les di Smart Education Parepare?',
                    'jawab'    => 'Setiap paket belajar terhubung dengan jadwal kelas resmi yang mencakup hari, jam mulai–selesai, tutor pengajar, serta ruangan belajar. Jadwal disusun secara terstruktur agar tidak bentrok dengan jam sekolah siswa, dan siswa yang sudah terdaftar dapat memantau jadwal terbarunya kapan saja melalui Portal Siswa.',
                ],
                [
                    'kategori' => 'Pembayaran',
                    'tanya'    => 'Bagaimana cara membayar tagihan pendaftaran dan biaya bulanan?',
                    'jawab'    => 'Pembayaran dapat dilakukan melalui Transfer Bank, QRIS, maupun Tunai di kantor Smart Education Parepare. Untuk pembayaran non-tunai, siswa atau orang tua dapat mengunggah bukti pembayaran melalui menu Tagihan & Pembayaran di Portal Siswa. Setelah diverifikasi oleh Admin, status tagihan otomatis menjadi Lunas dan kwitansi dapat dicetak langsung.',
                ],
                [
                    'kategori' => 'Pembelajaran',
                    'tanya'    => 'Apakah orang tua dapat memantau tagihan, jadwal, dan status pendaftaran secara online?',
                    'jawab'    => 'Ya. Akun yang dibuat saat pendaftaran sekaligus berfungsi sebagai akun Portal Siswa & Orang Tua. Melalui portal tersebut, orang tua dan siswa dapat memeriksa jadwal kelas, melihat rincian tagihan, memantau riwayat pembayaran, menerima notifikasi pengingat internal, serta memperbarui profil siswa.',
                ],
                [
                    'kategori' => 'Paket Belajar',
                    'tanya'    => 'Apakah siswa bisa menambah atau memperpanjang paket belajar setelah terdaftar?',
                    'jawab'    => 'Bisa. Siswa aktif dapat mengajukan penambahan paket belajar sesuai jenjang pendidikannya melalui Portal Siswa atau berkoordinasi langsung dengan Admin Smart Education Parepare untuk penjadwalan kelas dan penerbitan tagihan baru.',
                ],
            ];
            ?>
            <?php foreach ($faqItems as $fIdx => $faq): ?>
                <?php
                $isFirstFaq = ($fIdx === 0);
                $faqBtnId = 'faqBtn' . ($fIdx + 1);
                $faqPanelId = 'faqPanel' . ($fIdx + 1);
                ?>
                <article class="faq-item <?= $isFirstFaq ? 'is-open' : ''; ?>">
                    <button
                        type="button"
                        class="faq-question"
                        id="<?= $faqBtnId; ?>"
                        aria-expanded="<?= $isFirstFaq ? 'true' : 'false'; ?>"
                        aria-controls="<?= $faqPanelId; ?>"
                    >
                        <span class="faq-question-text">
                            <span class="faq-tag"><?= landing_e($faq['kategori']); ?></span>
                            <span><?= landing_e($faq['tanya']); ?></span>
                        </span>
                        <span class="faq-icon" aria-hidden="true">
                            <i class="bi bi-chevron-down"></i>
                        </span>
                    </button>
                    <div
                        class="faq-answer-wrap"
                        id="<?= $faqPanelId; ?>"
                        role="region"
                        aria-labelledby="<?= $faqBtnId; ?>"
                    >
                        <div class="faq-answer-inner">
                            <p class="faq-answer"><?= landing_e($faq['jawab']); ?></p>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>

    </section>

</main>

<!-- FOOTER -->
<footer class="site-footer" id="kontak">

    <div class="footer-main">

        <div class="footer-brand">
            <a class="brand" href="#beranda">
                <span class="brand-mark brand-mark-sm">
                    <img src="assets/images/logo.png" alt="Logo Smart Education">
                </span>
                <span class="brand-copy">
                    <strong>SMART EDUCATION</strong>
                    <small>PAREPARE</small>
                </span>
            </a>

            <p>
                Bimbingan belajar terpadu di Kota Parepare untuk membantu siswa
                memahami pelajaran lebih mudah, percaya diri, dan berprestasi.
            </p>
        </div>

        <div class="footer-column">
            <h3>Navigasi</h3>
            <a href="#beranda">Beranda</a>
            <a href="#tentang">Tentang Kami</a>
            <a href="#program">Paket Belajar</a>
            <a href="#keunggulan">Keunggulan</a>
        </div>

        <div class="footer-column">
            <h3>Akses Portal</h3>
            <a href="modules/auth/login.php">Login Siswa &amp; Admin</a>
            <a href="modules/auth/register.php">Pendaftaran Siswa Baru</a>
            <a href="#program">Daftar Paket &amp; Biaya</a>
        </div>

        <div class="footer-column footer-contact">
            <h3>Hubungi Kami</h3>
            <p><i class="bi bi-geo-alt-fill"></i> Kota Parepare, Sulawesi Selatan</p>
            <p><i class="bi bi-telephone-fill"></i> 0812-3456-7890</p>
        </div>

    </div>

    <div class="footer-bottom">
        <p>
            © <?= date("Y"); ?> Smart Education Parepare. Seluruh hak cipta dilindungi.
        </p>
    </div>

</footer>


<script>
document.addEventListener("DOMContentLoaded", function () {
    const filterContainer = document.querySelector(".program-filters");
    const programGrid = document.getElementById("programGrid");

    if (!filterContainer || !programGrid) return;

    const filterButtons = filterContainer.querySelectorAll(".filter-chip");
    const programCards = programGrid.querySelectorAll(".program-card");

    function applyProgramFilter(selectedLevel) {
        let visibleCount = 0;

        programCards.forEach(function (card) {
            const cardLevel = (card.dataset.jenjang || "").trim().toUpperCase();
            const selected = (selectedLevel || "all").trim().toUpperCase();
            const shouldShow = selected === "ALL" || cardLevel === selected;

            card.hidden = !shouldShow;
            if (shouldShow) visibleCount++;
        });

        filterButtons.forEach(function (button) {
            const isActive = button.dataset.jenjang.toUpperCase() ===
                (selectedLevel || "all").toUpperCase();

            button.classList.toggle("active", isActive);
            button.setAttribute("aria-pressed", isActive ? "true" : "false");
        });

        // Pesan jika tidak ada paket pada jenjang yang dipilih.
        let emptyMessage = programGrid.querySelector(".filter-empty-message");
        if (visibleCount === 0) {
            if (!emptyMessage) {
                emptyMessage = document.createElement("p");
                emptyMessage.className = "filter-empty-message";
                emptyMessage.textContent = "Belum ada paket belajar untuk jenjang ini.";
                emptyMessage.style.gridColumn = "1 / -1";
                emptyMessage.style.textAlign = "center";
                emptyMessage.style.padding = "24px 12px";
                emptyMessage.style.color = "#526b67";
                programGrid.appendChild(emptyMessage);
            }
        } else if (emptyMessage) {
            emptyMessage.remove();
        }
    }

    filterContainer.addEventListener("click", function (event) {
        const button = event.target.closest(".filter-chip");
        if (!button || !filterContainer.contains(button)) return;

        applyProgramFilter(button.dataset.jenjang);
    });

    // Kondisi awal: tampilkan semua paket.
    applyProgramFilter("all");
});

document.addEventListener("DOMContentLoaded", function () {
    const faqAccordion = document.getElementById("faqAccordion");
    if (!faqAccordion) return;

    faqAccordion.addEventListener("click", function (event) {
        const button = event.target.closest(".faq-question");
        if (!button || !faqAccordion.contains(button)) return;

        const currentItem = button.closest(".faq-item");
        if (!currentItem) return;

        const willOpen = !currentItem.classList.contains("is-open");

        faqAccordion.querySelectorAll(".faq-item").forEach(function (item) {
            item.classList.remove("is-open");
            const btn = item.querySelector(".faq-question");
            if (btn) btn.setAttribute("aria-expanded", "false");
        });

        if (willOpen) {
            currentItem.classList.add("is-open");
            button.setAttribute("aria-expanded", "true");
        }
    });
});
</script>


<script>
// Sembunyikan navbar saat scroll ke bawah, tampilkan kembali saat scroll ke atas.
document.addEventListener("DOMContentLoaded", function () {
    const navbar = document.getElementById("siteHeader");
    if (!navbar) return;

    let lastScrollTop = window.scrollY;

    window.addEventListener("scroll", function () {
        const currentScroll = Math.max(window.scrollY, 0);

        if (currentScroll <= 100 || currentScroll < lastScrollTop) {
            navbar.classList.remove("navbar-hidden");
        } else if (currentScroll > lastScrollTop) {
            navbar.classList.add("navbar-hidden");
        }

        lastScrollTop = currentScroll;
    }, { passive: true });
});
</script>

</body>
</html>
