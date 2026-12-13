<?php

/*
 * Anlık bildirim (Web Push).
 *
 * Paket kullanılmaz: sunucuda composer çalıştırılamıyor (proc_open kapalı) ve vendor git'te
 * değil. Şifreleme (RFC 8291, aes128gcm) ve VAPID (RFC 8292) yalnız PHP'nin openssl
 * eklentisiyle yapılır. Tablo, ortam değişkenleri ve anahtar biçimi
 * laravel-notification-channels/webpush ile aynıdır; ileride pakete geçmek gerekirse veri
 * ve abonelikler olduğu gibi kalır.
 */
return [
    'vapid' => [
        // Boş bırakılırsa ilk kullanımda üretilir ve storage/app/private/webpush-vapid.json
        // dosyasına yazılır. Anahtar değişirse tüm abonelikler geçersiz olur; cihazlar
        // bildirimleri yeniden açmalıdır.
        'public_key' => env('VAPID_PUBLIC_KEY'),
        'private_key' => env('VAPID_PRIVATE_KEY'),
        // Push servisinin sorun olduğunda ulaşacağı adres. Boşsa site adresi kullanılır.
        'subject' => env('VAPID_SUBJECT'),
    ],

    /*
     * Talep hatırlatmaları (quotes:remind, 5 dakikada bir).
     * Saatler İstanbul saatidir. Sessiz saatlerde hatırlatma gitmez; sabah gider.
     */
    'reminders' => [
        // "Yeni" durumunda bu kadar dakika bekleyen talep için temsilciye uyarı.
        'pending_after_minutes' => 30,
        // Bundan eski talepler için uyarı gönderilmez (ilk kurulumda eski talepler yağmasın).
        'pending_max_age_hours' => 12,
        // Montajcıya "bugün işin var" hatırlatmasının en erken saati.
        'appointment_hour' => 8,
        'quiet_from' => 21,
        'quiet_until' => 8,
    ],

    // Bildirim cihaza ulaşamazsa push servisi en fazla bu kadar saniye saklar.
    'ttl' => 6 * 3600,

    /*
     * Abonelik adresi YALNIZ bu servislerden kabul edilir. Aksi hâlde biri panelden
     * kendi adresini kaydedip sunucuya istediği yere istek attırabilir (SSRF).
     * "*." ile başlayan alt alan adlarının hepsini kapsar.
     */
    'allowed_hosts' => [
        'fcm.googleapis.com',
        '*.push.apple.com',
        'updates.push.services.mozilla.com',
        '*.notify.windows.com',
    ],
];
