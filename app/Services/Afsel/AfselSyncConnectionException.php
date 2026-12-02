<?php

namespace App\Services\Afsel;

/**
 * Koneksi ke database WRS After Sales gagal / terputus saat sync user.
 * Pesannya singkat dan aman ditampilkan ke user; detail error asli ada di getPrevious() (sudah di-report ke log).
 */
class AfselSyncConnectionException extends \RuntimeException
{
}
