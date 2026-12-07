<?php

use PHPUnit\Framework\TestCase;

class LoginAssertionTest extends TestCase
{
    public function testTrue()
    {
        $password = "admin123";
        $hash = password_hash($password, PASSWORD_BCRYPT);

        $hasil = password_verify($password, $hash);

        $this->assertTrue($hasil);
    }

    public function testEquals()
{
    $roleDiharapkan = "Admin";
    $roleAktual = "Admin";

    $this->assertEquals($roleDiharapkan, $roleAktual);
}

public function testNotEquals()
{
    $roleDiharapkan = "Admin";
    $roleAktual = "Admin";

    $this->assertNotEquals($roleDiharapkan, $roleAktual);
}


public function testSame()
{
    $roleDiharapkan = "Admin";
    $roleAktual = "AdminS";

    $this->assertSame($roleDiharapkan, $roleAktual);
}


public function testNotSame()
{
    $roleDiharapkan = "Admin";
    $roleAktual = "Siswa";

    $this->assertNotSame($roleDiharapkan, $roleAktual);
}


public function testNull()
{
    $catatan = null;

    $this->assertNull($catatan);
}


public function testNotNull()
{
    $catatan = "Siswa sudah melakukan pembayaran";

    $this->assertNotNull($catatan);
}


public function testEmpty()
{
    $dataPembayaran = [];

    $this->assertEmpty($dataPembayaran);
}


public function testNotEmpty()
{
    $dataPembayaran = ["Pembayaran Siswa", "Pembayaran Tutor"];

    $this->assertNotEmpty($dataPembayaran);
}


public function testCount()
{
    $dataSiswa = ["Indah", "Meyrani", "Wulang"];

    $this->assertCount(3, $dataSiswa);
}


public function testContains()
{
    $dataRole = ["Admin", "Siswa", "Tutor"];

    $this->assertContains("Admin", $dataRole);
}


public function testNotContains()
{
    $dataRole = ["Admin", "Siswa", "Tutor"];

    $this->assertNotContains("Admin", $dataRole);
}


public function testGreaterThan()
{
    $jumlahPembayaran = 500000;
    $batasPembayaran = 300000;

    $this->assertGreaterThan($batasPembayaran, $jumlahPembayaran);
}


public function testLessThan()
{
    $jumlahPembayaran = 200000;
    $batasPembayaran = 300000;

    $this->assertLessThan($batasPembayaran, $jumlahPembayaran);
}


public function testGreaterThanOrEqual()
{
    $jumlahPembayaran = 300000;
    $batasPembayaran = 300000;

    $this->assertGreaterThanOrEqual($batasPembayaran, $jumlahPembayaran);
}


public function testLessThanOrEqual()
{
    $jumlahPembayaran = 300000;
    $batasPembayaran = 300000;

    $this->assertLessThanOrEqual($batasPembayaran, $jumlahPembayaran);
}


public function testArrayHasKey()
{
    $dataSiswa = [
        "nama" => "Indah",
        "kelas" => "Sistem Informasi",
        "status" => "Aktif"
    ];

    $this->assertArrayHasKey("nama", $dataSiswa);
}


public function testArrayNotHasKey()
{
    $dataSiswa = [
        "nama" => "Indah",
        "kelas" => "Sistem Informasi",
        "status" => "Aktif"
    ];

    $this->assertArrayNotHasKey("nama", $dataSiswa);
}


public function testIsString()
{
    $namaSiswa = "Indah Nur Idris";

    $this->assertIsString($namaSiswa);
}


public function testIsInt()
{
    $jumlahSiswa = 25;

    $this->assertIsInt($jumlahSiswa);
}


public function testIsBool()
{
    $statusPembayaran = true;

    $this->assertIsBool($statusPembayaran);
}


public function testIsArray()
{
    $dataSiswa = ["Indah", "Meyrani", "Wulang"];

    $this->assertIsArray($dataSiswa);
}


public function testIsNumeric()
{
    $jumlahPembayaran = 250000;

    $this->assertIsNumeric($jumlahPembayaran);
}

}


