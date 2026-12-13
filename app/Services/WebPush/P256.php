<?php

namespace App\Services\WebPush;

use OpenSSLAsymmetricKey;
use RuntimeException;

/**
 * P-256 eğrisi için openssl yardımcıları.
 *
 * Web Push anahtarları ham bayt olarak taşınır (açık anahtar 65 bayt "04||x||y", gizli
 * anahtar 32 bayt). openssl ise DER/PEM ister; bu sınıf ikisi arasında çevirir.
 */
final class P256
{
    /** SubjectPublicKeyInfo başı: id-ecPublicKey + prime256v1, ardından 65 baytlık nokta. */
    private const SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

    /** @return array{private: string, public: string} ham 32 + 65 bayt */
    public static function generate(): array
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);

        if ($key === false) {
            throw new RuntimeException('P-256 anahtarı üretilemedi: '.openssl_error_string());
        }

        return self::rawPair($key);
    }

    /** @return array{private: string, public: string} */
    public static function rawPair(OpenSSLAsymmetricKey $key): array
    {
        $ec = openssl_pkey_get_details($key)['ec'];

        return [
            'private' => self::pad($ec['d']),
            'public' => "\x04".self::pad($ec['x']).self::pad($ec['y']),
        ];
    }

    public static function publicKey(string $rawPublic): OpenSSLAsymmetricKey
    {
        if (strlen($rawPublic) !== 65 || $rawPublic[0] !== "\x04") {
            throw new RuntimeException('Geçersiz P-256 açık anahtarı.');
        }

        $key = openssl_pkey_get_public(self::pem(hex2bin(self::SPKI_PREFIX).$rawPublic, 'PUBLIC KEY'));

        if ($key === false) {
            throw new RuntimeException('P-256 açık anahtarı okunamadı.');
        }

        return $key;
    }

    /** SEC1 ECPrivateKey: gizli anahtar, eğri ve açık anahtar birlikte. */
    public static function privateKey(string $rawPrivate, string $rawPublic): OpenSSLAsymmetricKey
    {
        $der = "\x30\x77\x02\x01\x01\x04\x20".$rawPrivate
            ."\xa0\x0a\x06\x08".hex2bin('2a8648ce3d030107')
            ."\xa1\x44\x03\x42\x00".$rawPublic;

        $key = openssl_pkey_get_private(self::pem($der, 'EC PRIVATE KEY'));

        if ($key === false) {
            throw new RuntimeException('P-256 gizli anahtarı okunamadı.');
        }

        return $key;
    }

    /** ECDH ortak sırrı (32 bayt). */
    public static function sharedSecret(OpenSSLAsymmetricKey $private, OpenSSLAsymmetricKey $peerPublic): string
    {
        $secret = openssl_pkey_derive($peerPublic, $private, 32);

        if ($secret === false) {
            throw new RuntimeException('ECDH hesaplanamadı.');
        }

        return self::pad($secret);
    }

    /** ES256 imzası: openssl DER döndürür, JWT ham r||s (64 bayt) ister. */
    public static function signEs256(string $data, OpenSSLAsymmetricKey $private): string
    {
        if (! openssl_sign($data, $der, $private, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('VAPID imzası atılamadı.');
        }

        $offset = 2;
        $parts = [];

        for ($i = 0; $i < 2; $i++) {
            $length = ord($der[$offset + 1]);
            $parts[] = self::pad(ltrim(substr($der, $offset + 2, $length), "\x00"));
            $offset += 2 + $length;
        }

        return $parts[0].$parts[1];
    }

    private static function pad(string $value): string
    {
        return str_pad($value, 32, "\x00", STR_PAD_LEFT);
    }

    private static function pem(string $der, string $label): string
    {
        return "-----BEGIN {$label}-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END {$label}-----\n";
    }
}
