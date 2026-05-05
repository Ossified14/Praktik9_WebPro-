<?php
defined('BASEPATH') OR exit('No direct script access allowed');

/**
 * JWT Library for CodeIgniter 3
 *
 * Pure PHP implementation — tidak butuh library eksternal.
 * Algoritma: HMAC-SHA256 (HS256)
 *
 * Cara pakai di controller:
 *   $this->load->library('jwt');
 *   $token  = $this->jwt->create(['id' => 1, 'email' => 'a@b.com']);
 *   $decoded = $this->jwt->verify($token);
 *   $token  = $this->jwt->get_token_from_request();
 */
class Jwt
{
    /** @var string Kunci rahasia untuk signing token */
    private $secret_key;

    /** @var int Masa berlaku token dalam detik (default 24 jam) */
    private $expire;

    /** @var string Algoritma yang dipakai */
    private $algorithm = 'HS256';

    // ---------------------------------------------------------------

    public function __construct()
    {
        $CI =& get_instance();

        // Coba load config jwt jika ada, pakai default jika tidak ada
        if (file_exists(APPPATH . 'config/jwt.php')) {
            $CI->config->load('jwt');
            $this->secret_key = $CI->config->item('jwt_secret_key');
            $this->expire     = (int) $CI->config->item('jwt_expire');
        }

        // Fallback ke nilai default jika config tidak ada / kosong
        if (empty($this->secret_key)) {
            $this->secret_key = 'ci3_jwt_secret_key_ganti_ini_dengan_string_acak_panjang_2024';
        }

        if (empty($this->expire) || $this->expire <= 0) {
            $this->expire = 86400; // 24 jam
        }
    }

    // ---------------------------------------------------------------

    /**
     * Buat JWT token baru.
     *
     * @param  array $payload  Data yang ingin disimpan di dalam token
     * @param  int   $expire   Override masa berlaku (detik). Null = pakai default.
     * @return string          JWT token string
     */
    public function create(array $payload, $expire = null)
    {
        $now    = time();
        $expire = ($expire !== null) ? (int) $expire : $this->expire;

        // Header
        $header = $this->base64url_encode(json_encode([
            'alg' => $this->algorithm,
            'typ' => 'JWT',
        ]));

        // Payload — tambahkan klaim standar
        $payload['iat'] = $now;           // issued at
        $payload['exp'] = $now + $expire; // expiration
        $payload['nbf'] = $now;           // not before

        $payload_encoded = $this->base64url_encode(json_encode($payload));

        // Signature
        $signature = $this->sign($header . '.' . $payload_encoded);

        return $header . '.' . $payload_encoded . '.' . $signature;
    }

    // ---------------------------------------------------------------

    /**
     * Verifikasi dan decode JWT token.
     *
     * @param  string $token  JWT token string
     * @return object|false   Payload sebagai object jika valid, false jika tidak valid
     */
    public function verify($token)
    {
        if (empty($token) || !is_string($token)) {
            return false;
        }

        $parts = explode('.', $token);

        // JWT harus punya tepat 3 bagian
        if (count($parts) !== 3) {
            return false;
        }

        list($header_encoded, $payload_encoded, $signature_received) = $parts;

        // Verifikasi signature
        $signature_expected = $this->sign($header_encoded . '.' . $payload_encoded);

        if (!$this->hash_equals_safe($signature_expected, $signature_received)) {
            return false;
        }

        // Decode payload
        $payload = json_decode($this->base64url_decode($payload_encoded));

        if (json_last_error() !== JSON_ERROR_NONE || !is_object($payload)) {
            return false;
        }

        // Cek expiration
        if (isset($payload->exp) && $payload->exp < time()) {
            return false; // token sudah expired
        }

        // Cek not before
        if (isset($payload->nbf) && $payload->nbf > time()) {
            return false; // token belum berlaku
        }

        return $payload;
    }

    // ---------------------------------------------------------------

    /**
     * Ambil token dari HTTP Authorization header.
     * Mendukung format: "Bearer <token>"
     *
     * @return string|null  Token string atau null jika tidak ada
     */
    public function get_token_from_request()
    {
        $auth_header = null;

        // Cara 1: via getallheaders() (Apache)
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (isset($headers['Authorization'])) {
                $auth_header = $headers['Authorization'];
            } elseif (isset($headers['authorization'])) {
                $auth_header = $headers['authorization'];
            }
        }

        // Cara 2: via $_SERVER (Apache & Nginx)
        if (empty($auth_header)) {
            if (!empty($_SERVER['HTTP_AUTHORIZATION'])) {
                $auth_header = $_SERVER['HTTP_AUTHORIZATION'];
            } elseif (!empty($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
                $auth_header = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
            }
        }

        if (empty($auth_header)) {
            return null;
        }

        // Parse "Bearer <token>"
        if (preg_match('/^Bearer\s+(.+)$/i', trim($auth_header), $matches)) {
            return $matches[1];
        }

        return null;
    }

    // ---------------------------------------------------------------

    /**
     * Decode token TANPA verifikasi (untuk keperluan debug/inspect saja).
     * JANGAN gunakan hasil ini sebagai data yang dipercaya.
     *
     * @param  string $token
     * @return object|false
     */
    public function decode_without_verify($token)
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return false;
        }

        $payload = json_decode($this->base64url_decode($parts[1]));

        return (json_last_error() === JSON_ERROR_NONE) ? $payload : false;
    }

    // ---------------------------------------------------------------

    /**
     * Cek apakah sebuah token sudah expired.
     *
     * @param  string $token
     * @return bool
     */
    public function is_expired($token)
    {
        $payload = $this->decode_without_verify($token);
        if (!$payload || !isset($payload->exp)) {
            return true;
        }
        return $payload->exp < time();
    }

    // ---------------------------------------------------------------
    // PRIVATE HELPERS
    // ---------------------------------------------------------------

    /**
     * Buat HMAC-SHA256 signature dan encode sebagai base64url
     */
    private function sign($data)
    {
        return $this->base64url_encode(
            hash_hmac('sha256', $data, $this->secret_key, true)
        );
    }

    /**
     * Base64Url encode (RFC 4648 §5)
     */
    private function base64url_encode($data)
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Base64Url decode
     */
    private function base64url_decode($data)
    {
        $remainder = strlen($data) % 4;
        if ($remainder) {
            $data .= str_repeat('=', 4 - $remainder);
        }
        return base64_decode(strtr($data, '-_', '+/'));
    }

    /**
     * Perbandingan string yang aman dari timing attack
     */
    private function hash_equals_safe($known, $user)
    {
        if (function_exists('hash_equals')) {
            return hash_equals($known, $user);
        }

        // Fallback untuk PHP < 5.6
        if (strlen($known) !== strlen($user)) {
            return false;
        }
        $result = 0;
        for ($i = 0; $i < strlen($known); $i++) {
            $result |= ord($known[$i]) ^ ord($user[$i]);
        }
        return $result === 0;
    }
}

/* End of file Jwt.php */
/* Location: ./application/libraries/Jwt.php */
