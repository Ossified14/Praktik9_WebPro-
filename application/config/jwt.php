<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/*
|--------------------------------------------------------------------------
| JWT Configuration
|--------------------------------------------------------------------------
|
| jwt_secret_key  : Kunci rahasia untuk signing token. WAJIB diganti
|                   dengan string acak yang panjang dan unik untuk produksi.
|
| jwt_expire      : Masa berlaku token dalam detik.
|                   3600   = 1 jam
|                   86400  = 24 jam  (default)
|                   604800 = 7 hari
|
*/

$config['jwt_secret_key'] = 'ci3_jwt_secret_key_GANTI_INI_string_acak_panjang_2024!@#$';
$config['jwt_expire']     = 86400; // 24 jam

/* End of file jwt.php */
/* Location: ./application/config/jwt.php */
