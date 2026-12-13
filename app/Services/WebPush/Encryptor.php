<?php

namespace App\Services\WebPush;

use RuntimeException;

/**
 * Bildirim içeriğini alıcı cihaz için şifreler (RFC 8291, "aes128gcm").
 *
 * İçerik push servisinden (Google, Apple, Mozilla) şifreli geçer; servis ne yazdığını
 * göremez. Yalnız aboneliği oluşturan tarayıcı çözebilir.
 */
class Encryptor
{
    private const RECORD_SIZE = 4096;

    /**
     * @param  string  $userPublicKey  abonelikteki keys.p256dh (base64url)
     * @param  string  $authToken  abonelikteki keys.auth (base64url)
     * @param  array{private: string, public: string}|null  $localKeys  yalnız testler için sabit anahtar
     */
    public function encrypt(string $payload, string $userPublicKey, string $authToken, ?array $localKeys = null, ?string $salt = null): string
    {
        $uaPublic = Base64Url::decode($userPublicKey);
        $authSecret = Base64Url::decode($authToken);

        if (strlen($authSecret) !== 16) {
            throw new RuntimeException('Geçersiz abonelik: auth anahtarı 16 bayt olmalı.');
        }

        // RFC 8291 tek kayıt: 4096 - 16 (etiket) - 1 (ayraç) bayttan uzun içerik gönderilemez.
        if (strlen($payload) > self::RECORD_SIZE - 17 - 86) {
            throw new RuntimeException('Bildirim içeriği çok uzun.');
        }

        $local = $localKeys ?? P256::generate();
        $salt ??= random_bytes(16);

        $ecdhSecret = P256::sharedSecret(
            P256::privateKey($local['private'], $local['public']),
            P256::publicKey($uaPublic),
        );

        $ikm = hash_hkdf('sha256', $ecdhSecret, 32, "WebPush: info\x00".$uaPublic.$local['public'], $authSecret);
        $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\x00", $salt);
        $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\x00", $salt);

        // 0x02: son kaydın ayracı (dolgu yok).
        $cipher = openssl_encrypt($payload."\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);

        if ($cipher === false) {
            throw new RuntimeException('Bildirim şifrelenemedi.');
        }

        return $salt.pack('N', self::RECORD_SIZE).chr(65).$local['public'].$cipher.$tag;
    }
}
